<?php

namespace common\models\execution;

use artsoft\helpers\ArtHelper;
use common\models\education\LessonProgressView;
use common\models\education\ProgressConfirm;
use common\models\education\ProgressConfirmIndiv;
use common\models\routine\Routine;
use common\models\studyplan\StudyplanSubjectHist;
use common\models\teachers\TeachersLoadView;
use common\models\user\UserCommon;
use yii\db\Query;
use yii\helpers\ArrayHelper;
use Yii;
use yii\helpers\Html;

/**
 * Class ProgressAvailable
 * @package common\models\execution
 *
 */
class ProgressAvailable
{
    protected $date_in;
    protected $plan_year;
    protected $timestamp_in;
    protected $timestamp_out;
    protected $teachers_id;
    protected $teachersIds;
    protected $routine;
    protected $teachersSubject;
    protected $teachersActivities;
    protected $teachersProgress;
    protected $teachersProgressConfirm;
    protected $teachersProgressIndivConfirm;

    public static function getData($model_date)
    {
        return new self($model_date);
    }

    public function __construct($model_date)
    {
        $this->teachers_id = $model_date->teachers_id ?? null;
        $this->date_in = $model_date->date_in;
        $this->getDateParams();
        $this->routine = $this->getRoutine();
        $this->plan_year = ArtHelper::getStudyYearDefault(null, $this->timestamp_in);
        $this->teachersIds = $model_date->teachersIds ?? (!$this->teachers_id ? $this->getTeachersIds() : [$this->teachers_id]);
        $this->teachersSubject = $this->getDataSubject();
        $this->teachersActivities = $this->getTeachersActivities();
        $this->teachersProgress = $this->getProgressData();
        $this->teachersProgressConfirm = $this->getProgressDataConfirm();
        $this->teachersProgressIndivConfirm = $this->getProgressDataIndivConfirm();
//        echo '<pre>' . print_r($this->teachersSubject, true) . '</pre>';
//        die();
    }

    protected function getRoutine()
    {
        $routine = [];
        $mon = date('n', $this->timestamp_in);
        $year = date('Y', $this->timestamp_in);
        $day_in = date('j', $this->timestamp_in);
        $day_out = date('j', $this->timestamp_out);

        for ($day = $day_in; $day <= $day_out; $day++) {
            $timestamp = mktime(12, 0, 0, $mon, $day, $year); // середина суток
            $date = Yii::$app->formatter->asDate($timestamp, 'php:Y-m-d');
            $isDayOff = Routine::isDayOff($timestamp);
            $isHolidays = Routine::isHolidays($timestamp);
            $routine[$date] = [
                'isDayOff' => $isDayOff,
                'isHolidays' => $isHolidays
            ];
        }
        return $routine;
    }

    protected function getDateParams()
    {
        $timestamp = ArtHelper::getMonYearParams($this->date_in);
        $this->timestamp_in = $timestamp[0];
        $this->timestamp_out = $timestamp[1];
    }

    protected function getDataSubject()
    {
        $teachers_list = implode(',', $this->teachersIds);
        $models = LessonProgressView::find()
            ->select(['subject_sect_studyplan_id', 'subject_key', 'subject', 'sect_name', 'teachers_list'])
            ->distinct()
            ->where(['plan_year' => $this->plan_year])
            ->andWhere(new  \yii\db\Expression("string_to_array(teachers_list, ','::text)::text[] && string_to_array('{$teachers_list}', ','::text)::text[]")) // сравнение массивов
            ->orderBy('subject, sect_name')
            ->asArray()
            ->all();

        return $models;
    }

    protected function getTeachersIds()
    {
        return (new Query())->from('teachers_activity_view')
            ->select('teachers_id')
            ->distinct()
            ->where(['user_common_status' => UserCommon::STATUS_ACTIVE])
            ->andWhere(['direction_id' => 1000])
            ->column();
    }

    protected function getTeachersActivities()
    {
        $models = (new Query())->from('activities_schedule_view')
            ->select(new \yii\db\Expression('teachers_id, subject_sect_studyplan_id, title, datetime_in, datetime_out, date_trunc(\'day\',to_timestamp(datetime_in+10800))::date AS date, subject_key'))
            ->where(['teachers_id' => $this->teachersIds])
            ->andWhere(['direction_id' => 1000])
            ->andWhere(['between', 'datetime_in', $this->timestamp_in, $this->timestamp_out])
            // ->andWhere(['status' => 1])
           // ->andWhere(['not in', 'studyplan_subject_id', StudyplanSubjectHist::getStudyplanSubjectPass($this->timestamp_in)])
            ->orderBy('datetime_in')
            ->all();
        $data = ArrayHelper::index($models, null, ['teachers_id', 'date', 'subject_sect_studyplan_id', 'subject_key']);
       // echo '<pre>' . print_r($data, true) . '</pre>';        die();
        return $data;
    }

    protected function getProgressData()
    {
        $models = (new Query())->from('lesson_items_progress_studyplan_view')
            ->select(new \yii\db\Expression('teachers_id, subject_sect_studyplan_id, studyplan_subject_id, lesson_date, lesson_mark_id, date_trunc(\'day\',to_timestamp(lesson_date+10800))::date AS date'))
            ->where(['teachers_id' => $this->teachersIds])
            ->andWhere(['between', 'lesson_date', $this->timestamp_in, $this->timestamp_out])
            // ->andWhere(['status' => 1])
            ->orderBy('lesson_date')
            ->all();
        $data = ArrayHelper::index($models, null, ['teachers_id', 'date', 'subject_sect_studyplan_id', 'studyplan_subject_id']);
//        echo '<pre>' . print_r($data, true) . '</pre>';
//        die();
        return $data;
    }

    protected function getProgressDataConfirm()
    {
        $models = ProgressConfirm::find()
            ->select(new \yii\db\Expression('subject_sect_studyplan_id,teachers_id,confirm_status'))
            ->where(['teachers_id' => $this->teachersIds])
            ->andWhere(['timestamp_month' => $this->timestamp_in])
            ->asArray()
            ->all();
        $data = ArrayHelper::index($models, 'subject_sect_studyplan_id', 'teachers_id');
        return $data;
    }

    protected function getProgressDataIndivConfirm()
    {
        $models = ProgressConfirmIndiv::find()
            ->select(new \yii\db\Expression('subject_key,teachers_id,confirm_status'))
            ->where(['teachers_id' => $this->teachersIds])
            ->andWhere(['timestamp_month' => $this->timestamp_in])
            ->asArray()
            ->all();
        $data = ArrayHelper::index($models, 'subject_key', 'teachers_id');
        return $data;
    }

    public function getDataTeachers()
    {
        $load_data = [];

        $attributes = ['teachers_id' => 'Преподаватели'];
        $attributes += ['sect_name' => 'Журнал успеваемости'];
        $attributes += ['subject' => 'Дисциплина'];
        $attributes += ['confirm_status' => 'Статус проверки'];
        $attributes += ['scale' => 'Монитор заполнения журнала за выбранный месяц'];

        foreach ($this->teachersIds as $teachers_id) {
            foreach ($this->teachersSubject as $item => $model) {
                if (in_array($teachers_id, explode(',', $model['teachers_list']))) {
                    $model['teachers_id'] = $teachers_id;
                    $model['confirm_status'] = $model['subject_key'] != null ? $this->getConfirmStatus($this->teachersProgressIndivConfirm[$teachers_id] ?? [], $model, 'subject_key') : $this->getConfirmStatus($this->teachersProgressConfirm[$teachers_id] ?? [], $model, 'subject_sect_studyplan_id');
                    // $check = Html::a($check, ['/teachers/default/studyplan-progress-indiv', 'id' => $teachers_id, 'subject_key' => base64_encode($value['subject_key'] . '||' . $this->timestamp_in)], ['target' => '_blank', 'title' => $value['subject']]);
                      $model['scale'] = '';
                    $load_data[] = $model;
                }

            }
        }
        array_walk($load_data, function(&$row)  {
            unset($row['teachers_list']);
        });
        $load_data = array_map('unserialize', array_unique(array_map('serialize', $load_data)));
//        echo '<pre>' . print_r($load_data, true) . '</pre>';
//        die();
        return ['data' => $load_data, 'attributes' => $attributes];
    }

    protected function getConfirmStatus($data, $value, $key)
    {
        $status = 0;
        if (isset($data[$value[$key]])) {
            $status = $data[$value[$key]]['confirm_status'];
        }
        return $status;
    }

    protected function getCheckLabel($data, $value, $key)
    {
        if (isset($data[$value[$key]])) {
            if ($data[$value[$key]]['confirm_status'] == 1) {
                $check = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: green"></i>';
            } elseif ($data[$value[$key]]['confirm_status'] == 2) {
                $check = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: orange"></i>';
            } elseif ($data[$value[$key]]['confirm_status'] == 3) {
                $check = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: blue"></i>';
            } else {
                $check = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: grey"></i>';
            }
        } else {
            $check = '<i class="fa fa-square-o" aria-hidden="true" style="color: red"></i>';
        }
        return $check;
    }

    public
    static function getCheckLabelHints()
    {
        $check[] = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: green"></i> - Утверждено';
        $check[] = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: orange"></i> - На согласовании';
        $check[] = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: blue"></i> - На доработке';
        $check[] = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: grey"></i> - Черновик';
        $check[] = '<i class="fa fa-square-o" aria-hidden="true" style="color: red"></i> - Не заполнено';

        return implode('<br/>', $check);

    }

}