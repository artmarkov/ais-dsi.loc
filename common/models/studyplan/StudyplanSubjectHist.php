<?php

namespace common\models\studyplan;

use artsoft\helpers\ArtHelper;
use common\models\schedule\SubjectScheduleView;
use Yii;
use yii\helpers\ArrayHelper;

class StudyplanSubjectHist extends StudyplanSubject
{
    /** Получаем статус дисциплины за указанный месяц для конкретной дисциплины
     * @param $studyplan_subject_id
     * @param bool $timestamp
     * @return array
     * @throws \yii\db\Exception
     */
    /* public static function getStatusHist($studyplan_subject_id, $timestamp = false)
     {
         $timestamp = $timestamp ? $timestamp : time();
         $timestamp = ArtHelper::getMonYearParamsForTimestamp($timestamp);

         $query = \Yii::$app->getDb()->createCommand('
             select status
             from studyplan_subject_hist
             where (updated_at BETWEEN :timestamp_in AND :timestamp_out)
             and studyplan_subject_id = :studyplan_subject_id
             and op != \'D\'
             order by hist_id desc limit 1',
             [
                 'timestamp_in' => $timestamp[0],
                 'timestamp_out' => $timestamp[1],
                 'studyplan_subject_id' => $studyplan_subject_id
             ])
             ->queryColumn();
         return $query;
     }*/

    /**
     * Получаем список дисциплин со статусом 0 за заданный месяц
     * Статус == 0 при условии, что и в последней версии редактирования статус равен 0 (в подзапросе отражаются и статус 0 и 1)
     * @param bool $timestamp_in
     * @param bool $timestamp_out
     * @return array
     * @throws \yii\db\Exception
     */
    public static function getStudyplanSubjectPass($timestamp = false)
    {
        $timestamp = $timestamp ? $timestamp : time();
        $timestamp = ArtHelper::getMonYearParamsForTimestamp($timestamp);
//        $date_in = $timestamp[0];
        $date_out = $timestamp[1];

        return Yii::$app->cache->getOrSet('studyplan_subject_pass', function ($date_out) {
            try {
                return \Yii::$app->getDb()->createCommand('
            SELECT id
                    FROM (
                        SELECT DISTINCT ON (id) id, status, op
                        FROM studyplan_subject_hist
                        WHERE updated_at <= :date_out
                        ORDER BY id, version DESC, updated_at DESC
                    ) t
                    WHERE status = 0 AND op <> \'D\'
            ',
                    [
                        'date_out' => $date_out,
                    ])
                    ->queryColumn();
            } catch (\yii\db\Exception $e) {
                return [];
            }
        }, 3600);

    }

    public static function getScheduleItemsPass($timestamp = false)
    {
        $query = SubjectScheduleView::find()->select('subject_schedule_id')
            ->where(['studyplan_subject_id' => self::getStudyplanSubjectPass($timestamp)])
            ->column();

        return $query;
    }
}
