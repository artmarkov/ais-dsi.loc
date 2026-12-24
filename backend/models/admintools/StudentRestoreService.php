<?php

namespace backend\models\admintools;

use artsoft\helpers\RefBook;
use artsoft\models\User;
use common\models\students\Student;
use common\models\user\UserCommon;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\db\Query;

class StudentRestoreService
{

    /**
     * История каждой таблицы и её связь с учеником.
     * ВАЖНО: связь parents / parents_dependencies проверьте по своей схеме —
     * если они связаны не через user_common_id (например, через students_id),
     * поменяйте 'where' на '[[students_id]] = :id'.
     */
    private const TABLES = [
        'students'                   => ['hist' => 'students_hist',                   'where' => '[[id]] = :id'],
        'user_common'                => ['hist' => 'user_common_hist',                'where' => '[[id]] = :user_common_id'],
        'entrant'                    => ['hist' => 'entrant_hist',                    'where' => '[[student_id]] = :student_id'],
        'student_dependence'         => ['hist' => 'student_dependence_hist',         'where' => '[[student_id]] = :student_id'],
        'parents'                    => ['hist' => 'parents_hist',                    'where' => '[[id]] IN (SELECT [[parent_id]] FROM [[student_dependence_hist]] WHERE [[student_id]] = :student_id)'],
    ];


    private const RESTORE_ORDER = [
        'user_common',                  // корень
        'students',                     // ссылается на user_common
        'entrant',                      // ссылается на student_id
        'parents',                      // собираются по связям из истории
        'student_dependence',           // ссылки на student_id и parent_id — последней
    ];

    /**
     * Ученики, удалённые за последний месяц, у которых удаление —
     * последняя операция в истории и которых нет в живой таблице.
     */
    public static function deletedDataProvider(): ActiveDataProvider
    {
        $sql = "
        SELECT DISTINCT ON (sh.id)
               sh.id                   AS student_id,
               sh.user_common_id,
               sh.updated_at           AS deleted_at_ts,
               sh.updated_by           AS deleted_by_user_id,
               to_timestamp(sh.updated_at) AS deleted_at,
               uc.last_name,
               uc.first_name,
               uc.middle_name
        FROM students_hist sh
        LEFT JOIN LATERAL (
            SELECT h.last_name, h.first_name, h.middle_name
            FROM user_common_hist h
            WHERE h.id = sh.user_common_id
              AND h.op <> 'D'
            ORDER BY h.hist_id DESC
            LIMIT 1
        ) uc ON true
        WHERE sh.op = 'D'
          AND NOT EXISTS (
              SELECT 1 FROM students s WHERE s.id = sh.id
          )
        ORDER BY sh.id, sh.hist_id DESC
";

        $query = (new \yii\db\Query())
            ->from(['d' => new \yii\db\Expression("({$sql})")])  // ← скобки вокруг подзапроса
            ->where(['>=', 'd.deleted_at_ts', new \yii\db\Expression('EXTRACT(EPOCH FROM now() - interval \'1 month\')')]);


        $provider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => Yii::$app->request->cookies->getValue('_grid_page_size', 20)
            ],
            'sort'  => [
                'defaultOrder' => ['deleted_at' => SORT_DESC],
                'attributes'   => [
                    'student_id'  => ['asc' => ['d.student_id' => SORT_ASC],  'desc' => ['d.student_id' => SORT_DESC]],
                    'deleted_at'  => ['asc' => ['d.deleted_at' => SORT_ASC],  'desc' => ['d.deleted_at' => SORT_DESC]],
                ],
            ],
        ]);


        return $provider;
    }

    /**
     * Собирает последнее состояние ученика и всех зависимостей из _hist.
     * Возвращает null, если записи нет в истории.
     * Структура: ['user_common_id' => int, 'rows' => [таблица => [pk => payload]], 'meta' => [...]]
     */
    public static function getRestoreData(int $studentId): ?array
    {
        $rows = [];
        $rows['students'] = self::fetchPayloads('students', $studentId, null);
        if (empty($rows['students'])) {
            return null;
        }

        $userCommonId = $rows['students'][$studentId]['user_common_id'] ?? null;

        foreach (self::TABLES as $table => $cfg) {
            if ($table === 'students') {
                continue;
            }
            $rows[$table] = self::fetchPayloads($table, $studentId, $userCommonId === null ? null : (int)$userCommonId);
        }

        // === ФИЛЬТР РАННИХ ОТВЯЗОК ===
        // Связь, удалённая задолго до ученика, — намеренная отвязка родителя,
        // а не часть каскадного удаления. Восстанавливать её нельзя.
        $studentDeletedAt = $rows['students'][$studentId]['updated_at'] ?? null;

        if ($studentDeletedAt) {
            foreach ($rows['student_dependence'] as $pk => $payload) {
                $depDeletedAt = $payload['updated_at'] ?? null;

                if ($depDeletedAt && abs($depDeletedAt - $studentDeletedAt) > 300) {
                    // отвязка была раньше — убираем и связь, и родителя
                    unset($rows['student_dependence'][$pk]);
                    unset($rows['parents'][$payload['parent_id'] ?? null]);
                }
            }
        }
        // === конец фильтра ===

        // user_common родителей: id берём из payload'ов оставшихся родителей
        $parentUcIds = [];
        foreach ($rows['parents'] as $payload) {
            if (!empty($payload['user_common_id'])) {
                $parentUcIds[] = (int)$payload['user_common_id'];
            }
        }
        $parentUcIds = array_unique($parentUcIds);

        if ($parentUcIds) {
            $parentRows = self::fetchPayloadsIn(
                'user_common_hist',
                '[[id]] IN (' . implode(', ', $parentUcIds) . ')'
            );
            // слияние с user_common ученика: ключи — id, дубликаты исключены
            $rows['user_common'] = ($rows['user_common'] ?? []) + $parentRows;
        }

        // Мета информации об удалении — из последней D-строки students_hist
        $meta = (new Query())
            ->select([
                'deleted_at' => new Expression('to_timestamp(h.updated_at)'),
                'deleted_by' => 'h.updated_by',
            ])
            ->from(['h' => 'students_hist'])
            ->where(['h.op' => 'D', 'h.id' => $studentId])
            ->orderBy(['h.hist_id' => SORT_DESC])
            ->one();

        return ['user_common_id' => $userCommonId, 'rows' => $rows, 'meta' => $meta];
    }


    /**
     * Склейка последнего состояния по каждой записи: для каждой колонки
     * берём значение из строки с максимальным hist_id. Работает и с дельтами,
     * и с полными снапшотами — независимо от того, как пишет триггер.
     */
    private static function fetchPayloads(string $table, ?int $studentId, ?int $userCommonId): array
    {
        $cfg = self::TABLES[$table];

        // Все плейсхолдеры из условия связываем с известными значениями
        preg_match_all('/:[a-z_]+/', $cfg['where'], $m);
        $bind = [];
        foreach (array_unique($m[0]) as $ph) {
            $bind[$ph] = match ($ph) {
            ':id', ':student_id' => $studentId,
            ':user_common_id'    => $userCommonId,
            default => throw new \InvalidArgumentException(
                "Неизвестный плейсхолдер {$ph} в TABLES['{$table}'] — добавьте маппинг в fetchPayloads()"
            ),
        };
    }

        $sql = "WITH payload AS (
                SELECT hist_id, id, to_jsonb(h) - 'hist_id' - 'op' AS j
                FROM {$cfg['hist']} h
                WHERE {$cfg['where']}
            ),
            lastvals AS (
                SELECT DISTINCT ON (id, e.key) id, e.key, e.value AS val
                FROM payload p
                CROSS JOIN LATERAL jsonb_each(p.j) e
                ORDER BY id, e.key, p.hist_id DESC
            )
            SELECT id, jsonb_object_agg(e.key, e.val) AS payload
            FROM lastvals e
            GROUP BY id";

        $out = [];
        foreach (Yii::$app->db->createCommand($sql, $bind)->queryAll() as $row) {
            $out[(int)$row['id']] = json_decode($row['payload'], true) ?: [];
        }
        return $out;
    }

    private static function fetchPayloadsIn(string $hist, string $inClause): array
    {
        $sql = "WITH payload AS (
                SELECT hist_id, id, to_jsonb(h) - 'hist_id' - 'op' AS j
                FROM {$hist} h
                WHERE {$inClause}
            ),
            lastvals AS (
                SELECT DISTINCT ON (id, e.key) id, e.key, e.value AS val
                FROM payload p
                CROSS JOIN LATERAL jsonb_each(p.j) e
                ORDER BY id, e.key, p.hist_id DESC
            )
            SELECT id, jsonb_object_agg(e.key, e.val) AS payload
            FROM lastvals e
            GROUP BY id";

        $out = [];
        foreach (Yii::$app->db->createCommand($sql)->queryAll() as $row) {
            $out[(int)$row['id']] = json_decode($row['payload'], true) ?: [];
        }
        return $out;
    }

    /** Что из собранного уже существует в живых таблицах — такие записи пропустим */
    public static function findExisting(array $rows): array
    {
        $existing = [];
        foreach (self::RESTORE_ORDER as $table) {
            foreach ($rows[$table] ?? [] as $pk => $payload) {
                if (self::rowExists($table, $pk)) {
                    $existing[] = "$table#$pk";
                }
            }
        }
        return $existing;
    }

    /**
     * Восстановление в одной транзакции, с сохранением исходных id.
     * Существующие записи пропускаются (зависимость могла не удаляться).
     * Триггер истории сработает на вставки — в _hist появятся новые I-строки.
     */
    public static function restore(array $rows): int
    {
        $db = Yii::$app->db;
        $transaction = $db->beginTransaction();
        try {
            $restored = 0;

            foreach (self::RESTORE_ORDER as $table) {
                $inserted = [];

                foreach ($rows[$table] ?? [] as $pk => $payload) {
                    // ПРОВЕРКА: живая запись с таким id — пропускаем, ничего не вставляем
                    if (self::rowExists($table, (int)$pk)) {
                        continue;
                    }
                    if ($table === 'user_common') {
                        $payload = self::unbindBusyAccount($payload, (int)$pk);
                    }
                    self::insertFromPayload($table, $payload);
                    $restored++;
                    $inserted[$pk] = $payload;
                }

                if ($table === 'user_common') {
                    foreach ($inserted as $ucId => $payload) {
                        self::createUserAccount($ucId, $payload);
                    }
                }
            }

            // сдвигаем последовательности ВСЕХ таблиц, куда вставляли с явными id
            foreach (array_merge(self::RESTORE_ORDER, ['users']) as $table) {
                $seq = Yii::$app->db->getTableSchema($table)->getColumn('id')->sequenceName;
                if ($seq) {
                    $db->createCommand(sprintf(
                        "SELECT setval('%s', GREATEST((SELECT MAX(id) FROM %s), 1))",
                        $seq, $db->quoteTableName($table)
                    ))->execute();
                }
            }

            $transaction->commit();
            return $restored;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Если user_id из истории уже занят другим живым профилем —
     * снимаем привязку: восстановленный профиль возвращается «без учётки».
     */
    private static function unbindBusyAccount(array $payload, int $ucId): array
    {
        $userId = (int)($payload['user_id'] ?? 0);
        if (!$userId) {
            return $payload;
        }
        $usedBy = (new Query())
            ->select('id')
            ->from('user_common')
            ->where(['user_id' => $userId])
            ->andWhere(['<>', 'id', $ucId])
            ->scalar();

        if ($usedBy) {
            Yii::warning("Восстановление user_common #{$ucId}: user_id {$userId} уже привязан к профилю #{$usedBy} — восстановлен без учётки.");
            unset($payload['user_id']);
        }
        return $payload;
    }

    private static function rowExists(string $table, int $pk): bool
    {
        return (new Query())->from($table)->where(['id' => $pk])->exists();
    }

    /**
     * Вставка по состоянию из истории: берём только колонки, реально
     * существующие в живой таблице (hist_id/op вырезаны ещё на этапе склейки).
     * Значения идут строками из jsonb — PostgreSQL сам приводит их к типам колонок.
     */
    private static function insertFromPayload(string $table, array $payload): void
    {
        $liveCols = Yii::$app->db->getTableSchema($table)->columnNames;
        $cols = array_values(array_intersect($liveCols, array_keys($payload)));
        Yii::$app->db->createCommand()
            ->insert($table, array_intersect_key($payload, array_flip($cols)))
            ->execute();
    }


    /**
     * Учётка не восстанавливается из истории, а создаётся заново
     * штатной логикой модели. Старый user_id берём из payload user_common —
     * он уже вписан в восстановленную запись user_common (поле user_id).
     */
    private static function createUserAccount(int $userCommonId, array $payload): void
    {
        if (empty($payload['user_id'])) {
            return; // старого id нет — нечего привязывать
        }

        $oldUserId = (int)$payload['user_id'];

        // учётка на этом id уже существует — пропускаем
        if ((new Query())->from('users')->where(['id' => $oldUserId])->exists()) {
            return;
        }

        /** @var \common\models\UserCommon $userCommon */
        $userCommon = UserCommon::findOne($userCommonId);
        if ($userCommon === null) {
            throw new \RuntimeException("user_common #{$userCommonId} не найден после вставки");
        }

        $user = new User();
        $user->id       = $oldUserId;                       // старый id — явно
        $user->username = $userCommon->generateUsername();
        $user->email    = $userCommon->email;
        $user->status   = User::STATUS_INACTIVE;
        $user->generateConfirmationToken();

        if (!$user->save(false)) {
            throw new \RuntimeException("Не удалось создать учётную запись (user_id {$oldUserId})");
        }
    }
    /**
     * Универсальный вывод значения в человекочитаемом виде.
     */
    public static function displayValue($col, $value)
    {
        switch ($col) {
            case 'birth_date':
            case 'sert_date':
                return $value ? Yii::$app->formatter->asDate($value, 'php:d.m.Y') : '';
            case 'created_at':
            case 'updated_at':
                return $value ? Yii::$app->formatter->asDate($value, 'php:d.m.Y H:i:s') : '';
            case 'created_by':
            case 'updated_by':
                return $value ? User::findOne($value)->username : '';
            case 'gender':
                return $value ? UserCommon::getGenderValue($value) : '';
            case 'sert_name':
                return $value ? Student::getDocumentValue($value) : '';
            case 'user_category':
                return $value ? UserCommon::getUserCategoryValue($value) : '';
            case 'status':
                return $value ? Student::getStatusValue($value) : '';
            default:
                return $value;
        }
    }
}