<?php

namespace backend\models\admintools;

use artsoft\models\User;
use common\models\parents\Parents;
use common\models\user\UserCommon;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\db\Query;

class ParentRestoreService
{
    private const TABLES = [
        'parents'            => ['hist' => 'parents_hist',            'where' => '[[id]] = :id'],
        'user_common'        => ['hist' => 'user_common_hist',        'where' => '[[id]] = :user_common_id'],
        'student_dependence' => ['hist' => 'student_dependence_hist', 'where' => '[[parent_id]] = :parent_id'],
    ];

    private const RESTORE_ORDER = [
        'user_common',        // корень
        'parents',            // ссылается на user_common
        'student_dependence', // ссылки на student_id и parent_id — последней
    ];

    /**
     * Родители, удалённые за последний месяц, у которых удаление —
     * последняя операция в истории и которых нет в живой таблице.
     */
    public static function deletedDataProvider(): ActiveDataProvider
    {
        $sql = "
        SELECT DISTINCT ON (ph.id)
               ph.id                   AS parent_id,
               ph.user_common_id,
               ph.updated_at           AS deleted_at_ts,
               ph.updated_by           AS deleted_by_user_id,
               to_timestamp(ph.updated_at) AS deleted_at,
               uc.last_name,
               uc.first_name,
               uc.middle_name
        FROM parents_hist ph
        LEFT JOIN LATERAL (
            SELECT h.last_name, h.first_name, h.middle_name
            FROM user_common_hist h
            WHERE h.id = ph.user_common_id
              AND h.op <> 'D'
            ORDER BY h.hist_id DESC
            LIMIT 1
        ) uc ON true
        WHERE ph.op = 'D'
          AND NOT EXISTS (
              SELECT 1 FROM parents p WHERE p.id = ph.id
          )
        ORDER BY ph.id, ph.hist_id DESC
";

        $query = (new Query())
            ->from(['d' => new Expression("({$sql})")])
            ->where(['>=', 'd.deleted_at_ts',
                new Expression('EXTRACT(EPOCH FROM now() - interval \'1 month\')')]);

        return new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => Yii::$app->request->cookies->getValue('_grid_page_size', 20),
            ],
            'sort' => [
                'defaultOrder' => ['deleted_at' => SORT_DESC],
                'attributes' => [
                    'parent_id'  => ['asc' => ['d.parent_id' => SORT_ASC], 'desc' => ['d.parent_id' => SORT_DESC]],
                    'deleted_at' => ['asc' => ['d.deleted_at' => SORT_ASC], 'desc' => ['d.deleted_at' => SORT_DESC]],
                ],
            ],
        ]);
    }

    /**
     * Последнее состояние родителя и всех зависимостей из _hist.
     * Структура: ['user_common_id' => int, 'rows' => [таблица => [pk => payload]], 'meta' => [...]]
     */
    public static function getRestoreData(int $parentId): ?array
    {
        $rows = [];
        $rows['parents'] = self::fetchPayloads('parents', $parentId, null);
        if (empty($rows['parents'])) {
            return null;
        }

        $userCommonId = $rows['parents'][$parentId]['user_common_id'] ?? null;

        foreach (self::TABLES as $table => $cfg) {
            if ($table === 'parents') {
                continue;
            }
            $rows[$table] = self::fetchPayloads($table, null, $userCommonId === null ? null : (int)$userCommonId);
        }

        // === ФИЛЬТР РАННИХ ОТВЯЗОК ===
        // Связь, удалённая задолго до родителя, — намеренная отвязка, а не
        // часть каскадного удаления. Восстанавливать её нельзя.
        $parentDeletedAt = $rows['parents'][$parentId]['updated_at'] ?? null;

        if ($parentDeletedAt) {
            foreach ($rows['student_dependence'] as $pk => $payload) {
                $depDeletedAt = $payload['updated_at'] ?? null;

                if ($depDeletedAt && abs($depDeletedAt - $parentDeletedAt) > 300) {
                    unset($rows['student_dependence'][$pk]);
                }
            }
        }
        // === конец фильтра ===

        // === ФИЛЬТР СВЯЗЕЙ НА НЕСУЩЕСТВУЮЩИХ УЧЕНИКОВ ===
        // Учеников не восстанавливаем: связь с удалённым учеником восстановить
        // нельзя — FK на students уронит вставку. Оставляем только живых.
        $deps = $rows['student_dependence'];
        if ($deps) {
            $studentIds = array_values(array_unique(array_filter(
                array_map(fn($p) => (int)($p['student_id'] ?? 0), $deps)
            )));

            // имена живых учеников — для подписи в карточке
            $names = [];
            if ($studentIds) {
                foreach ((new Query())
                             ->select(['s.id AS student_id', 'uc.last_name', 'uc.first_name', 'uc.middle_name'])
                             ->from(['s' => 'students'])
                             ->innerJoin(['uc' => 'user_common'], 'uc.id = s.user_common_id')
                             ->where(['s.id' => $studentIds])
                             ->all() as $r) {
                    $names[(int)$r['student_id']] = $r;
                }
            }

            foreach ($deps as $pk => $payload) {
                $sid = (int)($payload['student_id'] ?? 0);
                if (!isset($names[$sid])) {
                    unset($deps[$pk]);
                    continue;
                }
                // подпись: ФИО живого ученика
                $deps[$pk]['s_last_name']  = $names[$sid]['last_name'];
                $deps[$pk]['s_first_name'] = $names[$sid]['first_name'];
                $deps[$pk]['s_middle_name'] = $names[$sid]['middle_name'];
            }
        }
        $rows['student_dependence'] = $deps;
        // === конец фильтра ===

        $meta = (new Query())
            ->select([
                'deleted_at' => new Expression('to_timestamp(h.updated_at)'),
                'deleted_by' => 'h.updated_by',
            ])
            ->from(['h' => 'parents_hist'])
            ->where(['h.op' => 'D', 'h.id' => $parentId])
            ->orderBy(['h.hist_id' => SORT_DESC])
            ->one();

        return ['user_common_id' => $userCommonId, 'rows' => $rows, 'meta' => $meta];
    }

    /** Склейка последнего состояния по каждой записи (работает и с дельтами, и со снапшотами) */
    private static function fetchPayloads(string $table, ?int $parentId, ?int $userCommonId): array
    {
        $cfg = self::TABLES[$table];

        preg_match_all('/:[a-z_]+/', $cfg['where'], $m);
        $bind = [];
        foreach (array_unique($m[0]) as $ph) {
            $bind[$ph] = match ($ph) {
            ':id'             => $parentId,
                ':parent_id'      => $parentId,
                ':user_common_id' => $userCommonId,
                default => throw new \InvalidArgumentException(
                "Неизвестный плейсхолдер {$ph} в TABLES['{$table}'] — добавьте маппинг в fetchPayloads()"
            ),
            };
        }

        return self::runPayloadQuery($cfg['hist'], $cfg['where'], $bind);
    }

    private static function fetchPayloadsIn(string $hist, string $inClause): array
    {
        return self::runPayloadQuery($hist, $inClause, []);
    }

    private static function runPayloadQuery(string $hist, string $where, array $bind): array
    {
        $sql = "WITH payload AS (
                SELECT hist_id, id, to_jsonb(h) - 'hist_id' - 'op' AS j
                FROM {$hist} h
                WHERE {$where}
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

    /** Что из собранного уже существует в живых таблицах — такие записи пропустим */
    public static function findExisting(array $rows): array
    {
        $existing = [];
        foreach (self::RESTORE_ORDER as $table) {
            foreach ($rows[$table] ?? [] as $pk => $payload) {
                if (self::rowExists($table, (int)$pk)) {
                    $existing[] = "$table#$pk";
                }
            }
        }
        return $existing;
    }

    /** Восстановление в одной транзакции, с сохранением исходных id */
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
     * штатной логикой модели. Старый user_id берём из payload user_common.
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

        /** @var \common\models\user\UserCommon $userCommon */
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

    /** Универсальный вывод значения в человекочитаемом виде */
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
                return $value ? (User::findOne($value)->username ?? $value) : '';
            case 'gender':
                return $value ? UserCommon::getGenderValue($value) : '';
            case 'sert_name':
                return $value ? Parents::getDocumentValue($value) : '';
            case 'user_category':
                return $value ? UserCommon::getUserCategoryValue($value) : '';
            default:
                return $value;
        }
    }

    /** Подпись связи в карточке восстановления */
    public static function depLabel(array $row): string
    {
        $fio = trim(implode(' ', array_filter([
            $row['s_last_name'] ?? '',
            $row['s_first_name'] ?? '',
            $row['s_middle_name'] ?? '',
        ])));
        if ($fio === '') {
            $fio = 'ученик #' . ($row['student_id'] ?? '?');
        }
        return "Ученик: {$fio}";
    }
}
