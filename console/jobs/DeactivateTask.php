<?php

namespace console\jobs;

use artsoft\models\User;
use common\models\user\UserCommon;
use Yii;

/**
 * Class DeactivateTask.
 * Деактивация учеников без активных учебных планов и родителей,
 * у которых ни один ребёнок не имеет активных учебных планов.
 */
class DeactivateTask extends \yii\base\BaseObject implements \yii\queue\JobInterface
{
    public function execute($queue)
    {
        $params = ['active' => UserCommon::STATUS_ACTIVE];

        // Ученики без активных учебных планов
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

        // Родители, у которых ни один ребёнок не имеет активных учебных планов
        $parentSql = "
        SELECT u.id
        FROM public.user_common u
        INNER JOIN public.parents p ON p.user_common_id = u.id
        INNER JOIN (
            SELECT sd.parent_id,
                   SUM(CASE WHEN sp.student_id IS NOT NULL THEN 1 ELSE 0 END) AS active
            FROM public.student_dependence sd
            LEFT JOIN public.studyplan_view sp
                   ON sp.student_id = sd.student_id AND sp.status = 1
            GROUP BY sd.parent_id
        ) deps ON deps.parent_id = p.id
        WHERE u.status = :active
          AND COALESCE(deps.active, 0) = 0
    ";

        $rows = array_merge(
            Yii::$app->db->createCommand($studentSql, $params)->queryAll(),
            Yii::$app->db->createCommand($parentSql, $params)->queryAll()
        );

        $ucDeactivated = 0;
        $uDeactivated = 0;
        $errors = 0;

        foreach ($rows as $row) {
            $transaction = Yii::$app->db->beginTransaction();
            try {
                // повторная проверка статуса — состояние могло измениться,
                // пока формировался список
                $userCommon = UserCommon::findOne($row['id']);
                if ($userCommon && $userCommon->status == UserCommon::STATUS_ACTIVE) {
                    $userCommon->status = UserCommon::STATUS_INACTIVE;
                    if (!$userCommon->save(false, ['status'])) {
                        throw new \RuntimeException("UserCommon #{$row['id']} failed to save");
                    }
                    $ucDeactivated++;

                    $user = User::findOne($userCommon->user_id);
                    if ($user && $user->status == User::STATUS_ACTIVE) {
                        $user->status = User::STATUS_INACTIVE;
                        if (!$user->save(false, ['status'])) {
                            throw new \RuntimeException("User #{$userCommon->user_id} failed to save");
                        }
                        $uDeactivated++;
                    }
                }
                $transaction->commit();
            } catch (\Throwable $e) {
                $transaction->rollBack();
                $errors++;
                Yii::error("Deactivate user_common #{$row['id']}: {$e->getMessage()}", __METHOD__);
            }
        }

        Yii::warning("DeactivateTask: processed " . count($rows) . ", UserCommon deactivated: {$ucDeactivated}, User deactivated: {$uDeactivated}, errors: {$errors}", __METHOD__);
    }
}
