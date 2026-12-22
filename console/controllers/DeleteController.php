<?php

namespace console\controllers;

use artsoft\models\User;
use common\models\user\UserCommon;
use Yii;
use yii\console\Controller;

/**
 * Deletes students who never had any study plans and never took part
 * in entrant exams (and have no preliminary registrations),
 * and parents ALL of whose children meet the same criteria.
 * Users who authored schoolplans are excluded from deletion entirely.
 *
 * Run: php yii delete --dryRun=1                  (show candidates only)
 *      php yii delete --dryRun=1 --onlyInactive=1 (show candidates only already deactivated)
 *      php yii delete --onlyInactive=1            (delete only already deactivated)
 *      php yii delete                             (actual deletion)
 *
 * Recommended sequence: php yii deactivate --dryRun=1 -> php yii deactivate
 *                       -> php yii delete --dryRun=1 -> php yii delete --onlyInactive=1
 *
 * @author markov-av
 */
class DeleteController extends Controller
{
    /**
     * @var bool show plan without writing to DB
     */
    public $dryRun = false;

    /**
     * @var bool delete only users already deactivated (status <> ACTIVE)
     */
    public $onlyInactive = false;

    public function options($actionID)
    {
        return array_merge(parent::options($actionID), ['dryRun', 'onlyInactive']);
    }

    public function actionIndex()
    {
        $notActive = $this->onlyInactive ? '<>' : '=';
        $params = ['active' => UserCommon::STATUS_ACTIVE];

        // Students: never had a study plan (any status), never took part in entrant exams,
        // no preliminary registrations, never authored a schoolplan
        $studentSql = "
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
            AND u.status {$notActive} :active
    ";

        // Parents: have at least one student_dependence record,
        // and NONE of their children has a study plan, entrant record or preregistration;
        // parents who authored a schoolplan are excluded
        $parentSql = "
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
            AND u.status {$notActive} :active
    ";

        $students = Yii::$app->db->createCommand($studentSql, $params)->queryAll();
        $parents = Yii::$app->db->createCommand($parentSql, $params)->queryAll();

        $total = count($students) + count($parents);
        if ($total === 0) {
            $this->stdout("Nothing to delete: all students and parents have study plans or entrant records.\n");
            return;
        }

        $this->stdout(($this->dryRun ? '[DRY-RUN] ' : '') . "Candidates to delete: {$total} (students: " . count($students) . ", parents: " . count($parents) . ")\n");

        $stats = [
            'processed' => 0,
            'dependencies' => 0,
            'students' => 0,
            'parents' => 0,
            'documents' => 0,
            'uc' => 0,
            'u' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];

        $this->deleteStudents($students, $stats);
        $this->deleteParents($parents, $stats);

        foreach (['students' => 'user_common_id', 'parents' => 'user_common_id'] as $table => $col) {
            $orphans = (int) Yii::$app->db->createCommand(
                "SELECT count(*) FROM public.{$table} t
         LEFT JOIN public.user_common u ON u.id = t.{$col}
         WHERE u.id IS NULL"
            )->queryScalar();
            if ($orphans > 0) {
                $this->stdout("WARNING: {$orphans} orphan rows in {$table} after run!\n");
                Yii::error("Orphan rows in {$table} after delete run: {$orphans}", __METHOD__);
            }
        }

        $this->stdout("Processed: {$stats['processed']}, dependences deleted: {$stats['dependencies']}, "
            . "students: {$stats['students']}, parents: {$stats['parents']}, documents: {$stats['documents']}, "
            . "UserCommon: {$stats['uc']}, User: {$stats['u']}, "
            . "skipped (FK): {$stats['skipped']}, errors: {$stats['errors']}\n");
    }

    private function deleteStudents(array $rows, array &$stats): void
    {
        foreach ($rows as $row) {
            $stats['processed']++;
            if ($this->dryRun) {
                continue;
            }

            $transaction = Yii::$app->db->beginTransaction();
            try {
                $userCommon = UserCommon::findOne($row['user_common_id']);
                // Re-check: state may have changed while the result set was being fetched
                if (!$userCommon || ($this->onlyInactive && $userCommon->status == UserCommon::STATUS_ACTIVE)) {
                    $transaction->commit();
                    continue;
                }

                Yii::$app->db->createCommand()
                    ->delete('student_dependence', ['student_id' => $row['student_id']])->execute();
                $stats['dependencies']++;

                Yii::$app->db->createCommand()
                    ->delete('students', ['id' => $row['student_id']])->execute();
                $stats['students']++;

                $this->deleteUserChain($userCommon, $stats);

                $transaction->commit();
            } catch (\Throwable $e) {
                $transaction->rollBack();
                if ($this->isFkViolation($e)) {
                    $stats['skipped']++;
                    $this->stdout("Skipped student #{$row['student_id']}: blocked by FK ({$e->getMessage()})\n");
                } else {
                    $stats['errors']++;
                    Yii::error("Delete student #{$row['student_id']}: {$e->getMessage()}", __METHOD__);
                }
            }
        }
    }

    private function deleteParents(array $rows, array &$stats): void
    {
        foreach ($rows as $row) {
            $stats['processed']++;
            if ($this->dryRun) {
                continue;
            }

            $transaction = Yii::$app->db->beginTransaction();
            try {
                $userCommon = UserCommon::findOne($row['user_common_id']);
                if (!$userCommon || ($this->onlyInactive && $userCommon->status == UserCommon::STATUS_ACTIVE)) {
                    $transaction->commit();
                    continue;
                }

                // Children's dependence rows may still exist here only if the children
                // themselves failed to delete (FK block) — then parent is also kept
                Yii::$app->db->createCommand()
                    ->delete('student_dependence', ['parent_id' => $row['parent_id']])->execute();
                $stats['dependencies']++;

                Yii::$app->db->createCommand()
                    ->delete('parents', ['id' => $row['parent_id']])->execute();
                $stats['parents']++;

                $this->deleteUserChain($userCommon, $stats);

                $transaction->commit();
            } catch (\Throwable $e) {
                $transaction->rollBack();
                if ($this->isFkViolation($e)) {
                    $stats['skipped']++;
                    $this->stdout("Skipped parent #{$row['parent_id']}: blocked by FK ({$e->getMessage()})\n");
                } else {
                    $stats['errors']++;
                    Yii::error("Delete parent #{$row['parent_id']}: {$e->getMessage()}", __METHOD__);
                }
            }
        }
    }

    /**
     * Deletes the auth tail and the user_common + user rows themselves.
     * Call order matters: user_common first (its user_id FK points to user),
     * then the user row.
     */
    private function deleteUserChain(UserCommon $userCommon, array &$stats): void
    {
        $userId = $userCommon->user_id;

        // RBAC
        if ($userId) {
            Yii::$app->db->createCommand()
                ->delete('auth_assignment', ['user_id' => (string)$userId])->execute();
            // If your schema has user_token / user_session tables — delete them here too
        }

        // Documents belonging to the deleted person
        Yii::$app->db->createCommand()
            ->delete('document', ['user_common_id' => $userCommon->id])->execute();
        $stats['documents']++;

        // Attend logs: candidates have no plans, so there should be none —
        // but if any appeared, clean them: they reference the deleted record
        Yii::$app->db->createCommand()
            ->delete('users_attendlog', ['user_common_id' => $userCommon->id])->execute();

        // Working time log — same safety cleanup
        Yii::$app->db->createCommand()
            ->delete('working_time_log', ['user_common_id' => $userCommon->id])->execute();

        Yii::$app->db->createCommand()
            ->delete('user_common', ['id' => $userCommon->id])->execute();
        $stats['uc']++;

        if ($userId) {
            Yii::$app->db->createCommand()
                ->delete('users', ['id' => $userId])->execute();
            $stats['u']++;
        }
    }

    private function isFkViolation(\Throwable $e): bool
    {
        if ($e instanceof \yii\db\Exception && ($e->errorInfo[0] ?? null) === '23503') {
            return true;
        }
        return str_contains($e->getMessage(), 'foreign key')
            || str_contains($e->getMessage(), 'violates');
    }
}
