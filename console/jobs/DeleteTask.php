<?php

namespace console\jobs;

use artsoft\models\User;
use common\models\user\UserCommon;
use Yii;
use yii\db\Exception as DbException;

/**
 * Class DeleteTask.
 *
 * Удаление «пустых» учеников и родителей:
 *   1) учеников без учебных планов, entrant-истории и preregistrations;
 *   2) родителей, у которых ни один ребёнок не имеет планов/entrant-истории.
 *
 * Удаляются только учётки в статусе INACTIVE (onlyInactive = true по умолчанию) —
 * активных пользователей джоба не трогает никогда.
 *
 * Репетиция без удаления: свойство $dryRun = true (по умолчанию).
 * Деактивация кандидатов — отдельная операция (DeactivateController).
 */
class DeleteTask extends \yii\base\BaseObject implements \yii\queue\JobInterface
{
    /**
     * Сколько секунд держать деактивированную учётку перед удалением.
     * По умолчанию 30 дней — карантин: деактивированный ученик может вернуться,
     * родители — ожить вместе с ребёнком.
     * Учитывается только если в user_common есть колонка updated_at.
     * @var int
     */
    public $gracePeriod = 2592000;

    /**
     * Только логировать кандидатов, ничего не удалять.
     * @var bool
     */
    public $dryRun = true;

    /**
     * Удалять только деактивированных (защита для расписания).
     * @var bool
     */
    public $onlyInactive = true;

    const LOG_CATEGORY = 'user-cleanup';

    public function execute($queue)
    {
        $this->deleteStudents();
        $this->deleteParents();
        $this->checkOrphans();
    }

    /**
     * Шаг 1: ученики без планов, entrant и preregistrations.
     * Удаление через deleteUserChain подчищает и всю аутентификацию.
     */
    private function deleteStudents()
    {
        $op = $this->onlyInactive ? '<>' : '=';
        $sql = "
            SELECT u.id AS user_common_id, s.id AS student_id
            FROM public.students s
            INNER JOIN public.user_common u ON u.id = s.user_common_id
            WHERE
                NOT EXISTS (SELECT 1 FROM public.studyplan sp WHERE sp.student_id = s.id)
                AND NOT EXISTS (SELECT 1 FROM public.entrant e WHERE e.student_id = s.id)
                AND NOT EXISTS (SELECT 1 FROM public.entrant_preregistrations ep WHERE ep.student_id = s.id)
                AND NOT EXISTS (SELECT 1 FROM public.schoolplan sch WHERE sch.author_id = u.id)
                AND NOT EXISTS (SELECT 1 FROM public.students s2
                    WHERE s2.user_common_id = u.id AND s2.id <> s.id)
                AND NOT EXISTS (SELECT 1 FROM public.parents p2
                    WHERE p2.user_common_id = u.id)
                AND u.status {$op} :active
                {$this->graceCondition('u')}
        ";

        $rows = Yii::$app->db->createCommand($sql, ['active' => UserCommon::STATUS_ACTIVE])->queryAll();

        $mode = $this->dryRun ? '[dry-run]' : '[live]';
        Yii::info("{$mode} Students to delete: " . count($rows), self::LOG_CATEGORY);

        $stats = ['processed' => 0, 'deleted' => 0, 'skipped' => 0, 'errors' => 0];
        foreach ($rows as $row) {
            $this->process(
                fn() => $this->deleteStudent((int)$row['user_common_id'], (int)$row['student_id']),
                $stats,
                $mode . " student #{$row['student_id']} (user_common #{$row['user_common_id']})"
            );
        }
        $this->logStats('students', $stats, $mode);
    }

    /**
     * Шаг 2: родители, у которых ни один ребёнок не имеет планов/entrant-истории.
     * Важно: выполняется ПОСЛЕ шага 1 — у только что удалённых учеников
     * dependences уже сняты, и их родители станут кандидатами шага 2 честно.
     */
    private function deleteParents()
    {
        $op = $this->onlyInactive ? '<>' : '=';
        $sql = "
            SELECT u.id AS user_common_id, p.id AS parent_id
            FROM public.parents p
            INNER JOIN public.user_common u ON u.id = p.user_common_id
            WHERE
                EXISTS (SELECT 1 FROM public.student_dependence sd WHERE sd.parent_id = p.id)
                AND NOT EXISTS (
                    SELECT 1
                    FROM public.student_dependence sd
                    LEFT JOIN public.studyplan sp ON sp.student_id = sd.student_id
                    LEFT JOIN public.entrant e ON e.student_id = sd.student_id
                    LEFT JOIN public.entrant_preregistrations ep ON ep.student_id = sd.student_id
                    WHERE sd.parent_id = p.id
                      AND (sp.id IS NOT NULL OR e.id IS NOT NULL OR ep.id IS NOT NULL)
                )
                AND NOT EXISTS (SELECT 1 FROM public.schoolplan sch WHERE sch.author_id = u.id)
                AND NOT EXISTS (SELECT 1 FROM public.parents p2
                    WHERE p2.user_common_id = u.id AND p2.id <> p.id)
                AND NOT EXISTS (SELECT 1 FROM public.students s2
                    WHERE s2.user_common_id = u.id)
                AND u.status {$op} :active
                {$this->graceCondition('u')}
        ";

        $rows = Yii::$app->db->createCommand($sql, ['active' => UserCommon::STATUS_ACTIVE])->queryAll();

        $mode = $this->dryRun ? '[dry-run]' : '[live]';
        Yii::info("{$mode} Parents to delete: " . count($rows), self::LOG_CATEGORY);

        $stats = ['processed' => 0, 'deleted' => 0, 'skipped' => 0, 'errors' => 0];
        foreach ($rows as $row) {
            $this->process(
                fn() => $this->deleteParent((int)$row['user_common_id'], (int)$row['parent_id']),
                $stats,
                $mode . " parent #{$row['parent_id']} (user_common #{$row['user_common_id']})"
            );
        }
        $this->logStats('parents', $stats, $mode);
    }

    /**
     * Шаг 3: послепрогонный контроль сирот.
     * В здоровой системе все счётчики нулевые — FK-сетка не даёт создать их.
     */
    private function checkOrphans()
    {
        $checks = [
            'students' => 'user_common_id',
            'parents' => 'user_common_id',
            'document' => 'user_common_id',
            'users_attendlog' => 'user_common_id',
        ];
        foreach ($checks as $table => $column) {
            $count = (int) Yii::$app->db->createCommand(
                "SELECT COUNT(*) FROM public.{$table} t
                 LEFT JOIN public.user_common u ON u.id = t.{$column}
                 WHERE u.id IS NULL"
            )->queryScalar();
            Yii::info('Orphans after run: ' . $table . ' = ' . $count, self::LOG_CATEGORY);
            if ($count > 0 && !$this->dryRun) {
                Yii::warning("Orphan rows detected: {$table} = {$count}", self::LOG_CATEGORY);
            }
        }

        $count = (int) Yii::$app->db->createCommand(
            "SELECT COUNT(*) FROM public.user_common uc
             LEFT JOIN public.users u ON u.id = uc.user_id
             WHERE uc.user_id IS NOT NULL AND u.id IS NULL"
        )->queryScalar();
        Yii::info('Orphans after run: user_common->users = ' . $count, self::LOG_CATEGORY);
        if ($count > 0 && !$this->dryRun) {
            Yii::warning("Orphan rows detected: user_common->users = {$count}", self::LOG_CATEGORY);
        }
    }

    /**
     * Удаление ученика со всей цепочкой аутентификации, в одной транзакции.
     * Повторная проверка статуса: состояние могло измениться, пока формировался список.
     */
    private function deleteStudent(int $userCommonId, int $studentId): bool
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $userCommon = UserCommon::findOne($userCommonId);
            if (!$userCommon || $userCommon->status == UserCommon::STATUS_ACTIVE) {
                $transaction->commit();
                return false; // исчезла или ожила с момента выборки — трогать нельзя
            }

            Yii::$app->db->createCommand()
                ->delete('student_dependence', ['student_id' => $studentId])->execute();
            Yii::$app->db->createCommand()
                ->delete('students', ['id' => $studentId])->execute();

            $this->deleteUserChain($userCommon);
            $transaction->commit();
            return true;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Удаление родителя со всей цепочкой аутентификации, в одной транзакции.
     */
    private function deleteParent(int $userCommonId, int $parentId): bool
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $userCommon = UserCommon::findOne($userCommonId);
            if (!$userCommon || $userCommon->status == UserCommon::STATUS_ACTIVE) {
                $transaction->commit();
                return false;
            }

            Yii::$app->db->createCommand()
                ->delete('student_dependence', ['parent_id' => $parentId])->execute();
            Yii::$app->db->createCommand()
                ->delete('parents', ['id' => $parentId])->execute();

            $this->deleteUserChain($userCommon);
            $transaction->commit();
            return true;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /**
     * Подчищает хвост аутентификации и сами user_common + users.
     * Порядок важен: user_common первым (его user_id FK смотрит на users), затем users.
     * Если в схеме есть user_token / user_session — добавить их сюда же.
     */
    private function deleteUserChain(UserCommon $userCommon): void
    {
        $userId = $userCommon->user_id;

        if ($userId) {
            Yii::$app->db->createCommand()
                ->delete('auth_assignment', ['user_id' => (string)$userId])->execute();
        }

        Yii::$app->db->createCommand()
            ->delete('document', ['user_common_id' => $userCommon->id])->execute();
        Yii::$app->db->createCommand()
            ->delete('users_attendlog', ['user_common_id' => $userCommon->id])->execute();
        Yii::$app->db->createCommand()
            ->delete('working_time_log', ['user_common_id' => $userCommon->id])->execute();

        Yii::$app->db->createCommand()
            ->delete('user_common', ['id' => $userCommon->id])->execute();

        if ($userId) {
            Yii::$app->db->createCommand()
                ->delete('users', ['id' => $userId])->execute();
        }
    }

    /**
     * Карантин по времени: удаляем только учётки, деактивированные
     * не позже gracePeriod назад. Безопасная заглушка, если колонки нет.
     */
    private function graceCondition(string $alias): string
    {
        if (!UserCommon::getTableSchema()->getColumn('updated_at')) {
            return '';
        }
        return " AND {$alias}.updated_at <= " . (time() - $this->gracePeriod);
    }

    private function process(callable $fn, array &$stats, string $label): void
    {
        $stats['processed']++;
        if ($this->dryRun) {
            Yii::info($label, self::LOG_CATEGORY);
            return;
        }
        try {
            if ($fn()) {
                $stats['deleted']++;
                Yii::info($label . ' — deleted', self::LOG_CATEGORY);
            }
        } catch (DbException $e) {
            if (($e->errorInfo[0] ?? null) === '23503') {
                // FK-блок: запись снова «ожила» с момента выборки — штатная ситуация
                $stats['skipped']++;
                Yii::info($label . ' — skipped: FK violation', self::LOG_CATEGORY);
                return;
            }
            $stats['errors']++;
            Yii::warning($label . ' — error: ' . $e->getMessage(), self::LOG_CATEGORY);
        } catch (\Throwable $e) {
            $stats['errors']++;
            Yii::warning($label . ' — error: ' . $e->getMessage(), self::LOG_CATEGORY);
        }
    }

    private function logStats(string $step, array $stats, string $mode): void
    {
        $level = ($stats['errors'] > 0 || $stats['skipped'] > 0) ? 'warning' : 'info';
        Yii::$level(
            "{$mode} {$step}: processed {$stats['processed']}, deleted {$stats['deleted']}, "
            . "skipped (FK): {$stats['skipped']}, errors: {$stats['errors']}",
            self::LOG_CATEGORY
        );
    }
}
