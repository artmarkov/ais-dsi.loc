<?php

namespace backend\models\admintools;

use artsoft\models\User;
use common\models\guidesys\UserRelation;
use common\models\parents\Parents;
use common\models\user\UserCommon;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\db\Query;

class ParentMergeService
{
    /** Режимы поиска дублей */
    public const MODE_FIO  = 1;
    public const MODE_SERT = 2;

    public const MODE_NAMES = [
        self::MODE_FIO  => 'ФИО + дата рождения',
        self::MODE_SERT => 'Номер сертификата',
    ];

    /** Зависимости родителей: только связь с учениками */
    private const DEP_TABLES = ['student_dependence'];

    /** Две связи на одного ученика = одна сущность */
    public const DEP_DEDUP_KEYS = [
        'student_dependence' => ['student_id'],
    ];

    /** Поля, которые не выносим в радио-лист: PK, связи и аудиторские метки */
    public const EXCLUDE_FIELDS = [
        'parents' => [
            'id', 'user_common_id',
            'created_at', 'created_by', 'updated_at', 'updated_by', 'version',
        ],
        'user_common' => [
            'id', 'user_id',
            'created_at', 'created_by', 'updated_at', 'updated_by', 'version',
        ],
    ];

    /* ==================== Поиск дублей ==================== */

    public static function searchDataProvider(): ActiveDataProvider
    {
        $fio = "
    SELECT translate(lower(btrim(uc.last_name)), 'ё', 'е')  AS key1,
           uc.birth_date::text                              AS key2,
           translate(lower(btrim(uc.first_name)), 'ё', 'е') AS key3,
           1 AS mode,
           count(*) AS cnt,
           string_agg(p.id::text, ', ' ORDER BY p.id) AS ids,
           string_agg(DISTINCT btrim(uc.last_name || ' ' || coalesce(uc.first_name, '')), ' / ') AS fios,
           count(DISTINCT translate(lower(btrim(uc.first_name)), 'ё', 'е')) AS name_variants
    FROM parents p
    JOIN user_common uc ON uc.id = p.user_common_id
    WHERE coalesce(btrim(uc.last_name), '') <> ''
    AND uc.birth_date IS NOT NULL
    AND uc.birth_date > 0
    GROUP BY 1, 2, 3
    HAVING count(*) > 1
";

        $sert = "
    SELECT p.sert_series::text AS key1,
           p.sert_num::text    AS key2,
           NULL::text          AS key3,
           2 AS mode,
           count(*) AS cnt,
           string_agg(p.id::text, ', ' ORDER BY p.id) AS ids,
           string_agg(DISTINCT btrim(uc.last_name || ' ' || coalesce(uc.first_name, '')), ' / ') AS fios,
           count(DISTINCT translate(lower(btrim(uc.first_name)), 'ё', 'е')) AS name_variants
    FROM parents p
    JOIN user_common uc ON uc.id = p.user_common_id
    WHERE coalesce(btrim(p.sert_series), '') <> ''
      AND coalesce(btrim(p.sert_num), '') <> ''
    GROUP BY 1, 2
    HAVING count(*) > 1
";

        $sql = "({$fio}) UNION ALL ({$sert})";
        $query = (new Query())->from(new Expression("({$sql}) AS d"));
        return new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => Yii::$app->request->cookies->getValue('_grid_page_size', 20)
            ],
            'sort' => [
                'defaultOrder' => ['cnt' => SORT_DESC],
                'attributes' => [
                    'cnt'  => ['asc' => ['d.cnt' => SORT_ASC], 'desc' => ['d.cnt' => SORT_DESC]],
                    'fios' => ['asc' => ['d.fios' => SORT_ASC], 'desc' => ['d.fios' => SORT_DESC]],
                ],
            ],
        ]);
    }

    /**
     * Группа дублей по одному из родителей (когда открыли карточку из списка).
     * Возвращает null, если родитель вообще не входит в дубли.
     */
    public static function findGroupIds(int $parentId, int $mode): ?array
    {
        if ($mode === self::MODE_FIO) {
            $row = Yii::$app->db->createCommand("
            SELECT translate(lower(btrim(uc.last_name)), 'ё', 'е') AS key1,
                   uc.birth_date AS key2
            FROM parents p
            JOIN user_common uc ON uc.id = p.user_common_id
            WHERE p.id = :id
        ", [':id' => $parentId])->queryOne();

            if (!$row || !trim((string)$row['key1']) || empty($row['key2'])) {
                return null; // нет фамилии или даты (NULL или 0) — по такому ключу не ищем
            }
            $ids = (new Query())
                ->select('p.id')->from(['p' => 'parents'])
                ->innerJoin(['uc' => 'user_common'], 'uc.id = p.user_common_id')
                ->where(new Expression(
                    "translate(lower(btrim(uc.last_name)), 'ё', 'е') = :k1 AND uc.birth_date = :k2",
                    [':k1' => $row['key1'], ':k2' => $row['key2']]
                ))
                ->column();
            $ids = array_values(array_filter(array_map('intval', $ids)));
            return count($ids) > 1 ? $ids : null;
        } else {
            $sql = "
            SELECT array_agg(p2.id) AS ids
            FROM parents p
            JOIN parents p2
              ON p2.sert_series = p.sert_series AND p2.sert_num = p.sert_num
            WHERE p.id = :id
              AND coalesce(btrim(p.sert_series), '') <> ''
              AND coalesce(btrim(p.sert_num), '') <> ''
        ";
        }

        $row = Yii::$app->db->createCommand($sql, [':id' => $parentId])->queryOne();
        if (!$row || !$row['ids']) {
            return null;
        }

        // array_agg из Postgres приходит либо массивом (зависит от драйвера),
        // либо строкой-литералом "{1,2,3}" — нормализуем оба случая
        $raw = is_array($row['ids'])
            ? implode(',', $row['ids'])
            : trim((string)$row['ids'], '{}');

        $ids = array_values(array_filter(array_map('intval', explode(',', $raw))));

        return $ids ?: null;
    }

    /* ==================== Данные карточки ==================== */

    /**
     * Всё для формы склейки: поля каждого дубля, все зависимости.
     * Структура:
     *  parents / user_common: [id => payload]
     *  deps: [таблица => [id => ['row' => ..., 'parent_id' => ...]]]
     */
    public static function getMergeData(array $ids): array
    {
        $data = ['parents' => [], 'user_common' => [], 'deps' => []];

        foreach (['parents', 'user_common'] as $table) {
            $idsForTable = $ids;
            if ($table === 'user_common') {
                $idsForTable = array_filter((new Query())
                    ->select('user_common_id')->from('parents')
                    ->where(['id' => $ids])->column());
                if (!$idsForTable) {
                    continue;
                }
            }
            $data[$table] = [];
            foreach ((new Query())->from($table)->where(['id' => $idsForTable])->all() as $row) {
                $data[$table][(int)$row['id']] = $row;
            }
        }

        // подтягиваем ФИО ученика для подписи
        $query = (new Query())
            ->select(['sd.*',
                'uc.last_name AS s_last_name',
                'uc.first_name AS s_first_name',
                'uc.middle_name AS s_middle_name',
            ])
            ->from(['sd' => 'student_dependence'])
            ->innerJoin(['s' => 'students'], 's.id = sd.student_id')
            ->innerJoin(['uc' => 'user_common'], 'uc.id = s.user_common_id')
            ->where(['sd.parent_id' => $ids]);

        $data['deps']['student_dependence'] = [];
        foreach ($query->all() as $row) {
            $data['deps']['student_dependence'][(int)$row['id']] = [
                'row' => $row,
                'parent_id' => (int)$row['parent_id'],
            ];
        }

        return $data;
    }


    /* ==================== Склейка ==================== */

    /**
     * @param int   $masterId  какой дубль выживает
     * @param array $ids       вся группа (включая masterId)
     * @param array $fields    ['parents' => [поле => значение], 'user_common' => [...]]
     * @param array $keepDeps  ['student_dependence' => [id...]] — что переносим на мастера;
     *                         зависимости мастера сохраняются всегда, не отмеченные — удаляются
     */

    public static function merge(int $masterId, array $ids, array $fields, array $keepDeps): array
    {
        $ids = array_map('intval', $ids);
        if (!in_array($masterId, $ids, true)) {
            throw new \InvalidArgumentException('Мастер не входит в группу дублей.');
        }
        $live = (new Query())->select('id')->from('parents')->where(['id' => $ids])->column();
        if (count($live) !== count($ids)) {
            throw new \RuntimeException('Часть дублей уже не существует — обновите список.');
        }

        $db = Yii::$app->db;
        $transaction = $db->beginTransaction();
        try {
            $stats = ['moved' => 0, 'deleted_deps' => 0, 'deduped_deps' => 0, 'deleted_parents' => count($ids) - 1];

            // 1. Значения полей мастера: пришли готовыми значениями из радио-листов
            foreach (['parents', 'user_common'] as $table) {
                $vals = $fields[$table] ?? [];
                if (!$vals) {
                    continue;
                }
                $liveCols = array_flip($db->getTableSchema($table)->columnNames);
                foreach (self::EXCLUDE_FIELDS[$table] as $ex) {
                    unset($vals[$ex]);
                }
                $vals = array_intersect_key($vals, $liveCols);
                if ($vals) {
                    $target = $table === 'parents' ? $masterId
                        : (new Query())->select('user_common_id')->from('parents')
                            ->where(['id' => $masterId])->scalar();
                    $db->createCommand()->update($table, $vals, ['id' => $target])->execute();
                }
            }

            // 2. Зависимости: отмеченные — на мастера, дубликаты и неотмеченные — удалить
            foreach (self::DEP_TABLES as $table) {
                $keyCols = self::DEP_DEDUP_KEYS[$table] ?? [];

                $found = (new Query())
                    ->select(array_merge(['id'], $keyCols, ['parent_id']))
                    ->from($table)
                    ->where(['parent_id' => $ids])
                    ->all();

                $keepIds = array_fill_keys(array_map('intval', $keepDeps[$table] ?? []), true);

                // ключи, уже существующие у мастера
                $masterKeys = [];
                if ($keyCols) {
                    foreach ($found as $row) {
                        if ((int)$row['parent_id'] === $masterId) {
                            $masterKeys[self::depKey($row, $keyCols)] = true;
                        }
                    }
                }

                $move = [];
                $drop = [];
                foreach ($found as $row) {
                    $id = (int)$row['id'];
                    if ((int)$row['parent_id'] === $masterId) {
                        continue; // собственные зависимости мастера не трогаем
                    }
                    $key = $keyCols ? self::depKey($row, $keyCols) : null;
                    if (isset($keepIds[$id])) {
                        if ($key !== null && isset($masterKeys[$key])) {
                            $drop[] = $id; // дубликат уже есть у мастера
                            $stats['deduped_deps']++;
                        } else {
                            $move[] = $id;
                            if ($key !== null) {
                                $masterKeys[$key] = true; // и второй такой же от другого дубля не пройдёт
                            }
                        }
                    } else {
                        $drop[] = $id;
                    }
                }

                if ($move) {
                    $db->createCommand()->update($table, ['parent_id' => $masterId], ['id' => $move])->execute();
                    $stats['moved'] += count($move);
                }
                if ($drop) {
                    $db->createCommand()->delete($table, ['id' => $drop])->execute();
                    $stats['deleted_deps'] += count($drop);
                }
            }

            // 3. Удаляем проигравших: parents, затем их user_common и users
            $losers = array_values(array_diff($ids, [$masterId]));
            $masterUc = (int)(new Query())->select('user_common_id')->from('parents')
                ->where(['id' => $masterId])->scalar();
            if ($masterUc === 0) {
                throw new \RuntimeException('У мастера не заполнен профиль user_common — слияние профилей невозможно.');
            }
            $ucIds = array_map('intval', (new Query())
                ->select('user_common_id')->from('parents')
                ->where(['id' => $losers])->column());
            $ucIds = array_values(array_unique(array_diff($ucIds, [$masterUc, 0])));

            // страховка: профиль, на который ссылается ученик, не трогаем
            if ($ucIds) {
                $busyUc = (new Query())->select('user_common_id')->from('students')
                    ->where(['user_common_id' => $ucIds])->column();
                $ucIds = array_values(array_diff($ucIds, $busyUc));
            }

            // свежее время/автор: триггер истории при DELETE скопирует OLD.updated_at/OLD.updated_by
            $db->createCommand()->update('parents', [
                'updated_at' => time(),
                'updated_by' => Yii::$app->user->id,
            ], ['id' => $losers])->execute();

            $db->createCommand()->delete('parents', ['id' => $losers])->execute();

            if ($ucIds) {
                // карта «профиль => учётка» по всем участникам слияния
                $userIds = [];
                foreach ((new Query())
                             ->select(['id', 'user_id'])->from('user_common')
                             ->where(['id' => array_merge([$masterUc], $ucIds)])
                             ->andWhere(['not', ['user_id' => null]])
                             ->all() as $row) {
                    $userIds[(int)$row['id']] = (int)$row['user_id'];
                }

                // выбор учётки на выживание:
                // 1) активная учётка мастера
                // 2) лучшая учётка среди всех участников (по статусу, затем по id)
                // 3) неактивная учётка мастера
                $keepUser = null;
                if (isset($userIds[$masterUc])) {
                    $status = (new Query())->select('status')->from('users')
                        ->where(['id' => $userIds[$masterUc]])->scalar();
                    if ((int)$status === User::STATUS_ACTIVE) {
                        $keepUser = $userIds[$masterUc];
                    }
                }
                if ($keepUser === null) {
                    $keepUser = (int)(new Query())
                        ->select('u.id')
                        ->from(['u' => 'users'])
                        ->innerJoin(['uc' => 'user_common'], 'uc.user_id = u.id')
                        ->where(['uc.id' => array_merge([$masterUc], $ucIds)])
                        ->orderBy(['u.status' => SORT_DESC, 'u.id' => SORT_DESC])
                        ->scalar() ?: null;
                }
                if ($keepUser === null && isset($userIds[$masterUc])) {
                    $keepUser = $userIds[$masterUc];
                }

                // перепривязка ДО удаления строк в users (FK смотрит из user_common в users)
                if ($keepUser !== null && ($userIds[$masterUc] ?? null) !== $keepUser) {
                    $db->createCommand()->update('user_common', ['user_id' => $keepUser], ['id' => $masterUc])->execute();
                }

                $db->createCommand()->delete('user_common', ['id' => $ucIds])->execute();

                $dropUsers = array_values(array_diff(array_unique(array_values($userIds)), [$keepUser]));

                // учётку, на которую смотрит живой профиль вне участников слияния, не трогаем
                // сюда же попадают учётки профилей, отфильтрованных busyUc-страховкой выше
                if ($dropUsers) {
                    $busyUsers = array_map('intval', (new Query())
                        ->select('user_id')
                        ->from('user_common')
                        ->where(['user_id' => $dropUsers])
                        ->andWhere(['not', ['id' => array_merge([$masterUc], $ucIds)]])
                        ->column());
                    $dropUsers = array_values(array_diff($dropUsers, $busyUsers));
                }

                if ($dropUsers) {
                    // сначала назначения ролей (FK из auth_assignment в users)
                    Yii::$app->db->createCommand()
                        ->delete('auth_assignment', ['user_id' => array_map('strval', $dropUsers)])
                        ->execute();
                    $db->createCommand()->delete('users', ['id' => $dropUsers])->execute();
                }
            }

            $transaction->commit();
            return $stats;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /** Строковый ключ записи по колонкам дедупликации */
    protected static function depKey(array $row, array $keyCols): string
    {
        return implode('|', array_map(fn($k) => (string)($row[$k] ?? ''), $keyCols));
    }


    /**
     * Человекочитаемая подпись зависимости.
     */
    public static function depLabel(string $table, array $row): string
    {
        $id = (int)($row['id'] ?? 0);

        switch ($table) {
            case 'student_dependence':
                $fio = trim(implode(' ', array_filter([
                    trim((string)($row['s_last_name'] ?? '')),
                    trim((string)($row['s_first_name'] ?? '')),
                    trim((string)($row['s_middle_name'] ?? '')),
                ])));
                if ($fio === '') {
                    $fio = 'ученик #' . ($row['student_id'] ?? '?');
                }
                $role = $row['relation_type'] ?? null;
                if ($role !== null && $role !== '') {
                    $list = UserRelation::getRelationList();
                    $roleName = $list[(int)$role] ?? null;
                    if ($roleName) {
                        $fio .= ' (' . mb_strtolower($roleName) . ')';
                    }
                }
                return "Ученик: {$fio}, " . self::depDate($row);
        }

        return "Запись №{$id}, " . self::depDate($row);
    }


    /** Дата создания записи в человекочитаемом виде; без даты — пустая строка */
    protected static function depDate(array $row): string
    {
        $ts = $row['created_at'] ?? null;
        if (!$ts) {
            return 'без даты';
        }
        return 'создано ' . Yii::$app->formatter->asDate($ts, 'php:d.m.Y');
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

    /** Нормализация имени для сравнения: регистр, ё/е, пробелы */
    public static function normName(?string $s): string
    {
        $s = (string)$s;
        $s = mb_strtolower(trim($s));
        $s = str_replace('ё', 'е', $s);
        $s = preg_replace('/\s+/u', ' ', $s);
        return $s;
    }

    /**
     * Предупреждения для группы дублей перед слиянием.
     * Сравнение нормализовано (регистр, ё/е, пробелы): ирина/Ирина не триггерит.
     * @return string[]
     */
    public static function mergeWarnings(array $ids): array
    {
        $ids = array_map('intval', $ids);
        if (count($ids) < 2) {
            return [];
        }

        $rows = (new Query())
            ->select(['uc.last_name', 'uc.first_name'])
            ->from(['p' => 'parents'])
            ->innerJoin(['uc' => 'user_common'], 'uc.id = p.user_common_id')
            ->where(['p.id' => $ids])
            ->all();

        $names = [];
        foreach ($rows as $r) {
            $names[] = self::normName($r['last_name']) . ' ' . self::normName($r['first_name']);
        }
        $unique = array_values(array_unique($names));
        if (count($unique) < 2) {
            return [];
        }

        $warnings = ['Внимание: у дублей разные имена (' . implode(' / ', $unique)
            . '). Возможно, это родственники или ошибочно введённое свидетельство, а не один родитель. '
            . 'Перед объединением сверьте данные вручную.'];

        // одинаковый сертификат у всех при разных именах — скорее всего, номер скопирован по ошибке
        $serts = (new Query())
            ->select(["distinct btrim(sert_series || ' ' || sert_num)"])
            ->from('parents')
            ->where(['id' => $ids])
            ->andWhere(['<>', 'sert_num', ''])
            ->andWhere(['<>', 'sert_series', ''])
            ->column();
        if (count($serts) === 1) {
            $warnings[] = 'При этом серия и номер свидетельства совпадают у всех записей группы. '
                . 'Вероятно, номер ошибочно перенесён из другой записи — проверьте документы, прежде чем объединять.';
        }

        return $warnings;
    }

}
