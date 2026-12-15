<?php

namespace console\controllers;

use artsoft\models\User;
use common\models\user\UserCommon;
use Yii;
use yii\console\Controller;

/**
 * Deactivates students without active study plans and
 * parents whose children (all of them) have no active study plans.
 *
 * Run: php yii deactivate --dryRun=1   (show candidates only)
 *      php yii deactivate              (actual deactivation)
 *
 * @author markov-av
 */
class DeactivateController extends Controller
{
    /**
     * @var bool show plan without writing to DB
     */
    public $dryRun = false;

    public function options($actionID)
    {
        return array_merge(parent::options($actionID), ['dryRun']);
    }

    public function actionIndex()
    {
        // Students: no active study plan
        $studentSql = "
        SELECT u.id
        FROM public.user_common u
        INNER JOIN public.students s ON s.user_common_id = u.id
        LEFT JOIN (
            SELECT student_id, COUNT(*) AS active
            FROM public.studyplan_view
            WHERE status = 1
            GROUP BY student_id
        ) sp ON sp.student_id = s.id
        WHERE u.status = :active
          AND COALESCE(sp.active, 0) = 0
    ";

        // Parents: have at least one student_dependence record,
        // and none of their children has an active study plan
        $parentSql = "
        SELECT u.id
        FROM public.user_common u
        INNER JOIN public.parents p ON p.user_common_id = u.id
        INNER JOIN (
            SELECT sd.parent_id,
                   COUNT(*) AS children,
                   SUM(CASE WHEN sp.student_id IS NOT NULL THEN 1 ELSE 0 END) AS active
            FROM public.student_dependence sd
            LEFT JOIN public.studyplan_view sp
                   ON sp.student_id = sd.student_id AND sp.status = 1
            GROUP BY sd.parent_id
        ) deps ON deps.parent_id = p.id
        WHERE u.status = :active
          AND COALESCE(deps.active, 0) = 0
    ";

        $params = ['active' => UserCommon::STATUS_ACTIVE];
        $students = Yii::$app->db->createCommand($studentSql, $params)->queryAll();
        $parents = Yii::$app->db->createCommand($parentSql, $params)->queryAll();

        $total = count($students) + count($parents);
        if ($total === 0) {
            $this->stdout("Nothing to deactivate: all active students and parents have active study plans.\n");
            return;
        }

        $this->stdout(($this->dryRun ? '[DRY-RUN] ' : '') . "Candidates to deactivate: {$total} (students: " . count($students) . ", parents: " . count($parents) . ")\n");

        $stats = ['processed' => 0, 'uc' => 0, 'u' => 0, 'errors' => 0];

        $this->deactivate($students, 'student', $stats);
        $this->deactivate($parents, 'parent', $stats);

        $this->stdout("Processed: {$stats['processed']}, UserCommon deactivated: {$stats['uc']}, User deactivated: {$stats['u']}, errors: {$stats['errors']}\n");
    }

    /**
     * @param array $rows list of ['id' => user_common_id]
     * @param string $label entity name for logs
     * @param array $stats passed by reference: processed, uc, u, errors
     */
    private function deactivate(array $rows, string $label, array &$stats): void
    {
        foreach ($rows as $row) {
            $stats['processed']++;

            if ($this->dryRun) {
                continue;
            }

            $transaction = Yii::$app->db->beginTransaction();
            try {
                // UserCommon is ACTIVE by the query condition, but re-check anyway —
                // state may have changed while the result set was being fetched
                $userCommon = UserCommon::findOne($row['id']);
                if ($userCommon && $userCommon->status == UserCommon::STATUS_ACTIVE) {
                    $userCommon->status = UserCommon::STATUS_INACTIVE;
                    if (!$userCommon->save(false, ['status'])) {
                        throw new \RuntimeException("UserCommon #{$row['id']} failed to save");
                    }
                    $stats['uc']++;

                    $user = User::findOne($userCommon->user_id);
                    if ($user && $user->status == User::STATUS_ACTIVE) {
                        $user->status = User::STATUS_INACTIVE;
                        if (!$user->save(false, ['status'])) {
                            throw new \RuntimeException("User #{$userCommon->user_id} failed to save");
                        }
                        $stats['u']++;
                    }
                }
                $transaction->commit();
            } catch (\Throwable $e) {
                $transaction->rollBack();
                $stats['errors']++;
                Yii::error("Deactivate {$label} #{$row['id']}: {$e->getMessage()}", __METHOD__);
            }
        }
    }
}
