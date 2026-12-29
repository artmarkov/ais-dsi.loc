<?php

namespace common\models\execution;

use artsoft\Art;
use artsoft\helpers\ArtHelper;
use artsoft\helpers\RefBook;
use artsoft\models\User;
use common\models\education\ProgressConfirm;
use common\models\education\ProgressConfirmIndiv;
use common\models\education\StudyplanSubjectTeachersView;
use common\models\routine\Routine;
use common\models\studyplan\StudyplanSubjectHist;
use common\models\teachers\Teachers;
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
    protected $view_flag; // показать журналы (все, заполненные, проблеммные)
    protected $disorder_flag; // преподаватели на больничном (скрыть/показать)

    public static function getData($model_date)
    {
        return new self($model_date);
    }

    public function __construct($model_date)
    {
        $this->teachers_id = $model_date->teachers_id ?? null;
        $this->view_flag = $model_date->view_flag;
        $this->disorder_flag = $model_date->disorder_flag;
        $this->date_in = $model_date->date_in;
        $this->getDateParams();
        $this->routine = $this->getRoutine();
        $this->plan_year = ArtHelper::getStudyYearDefault(null, $this->timestamp_in);
        $this->teachersIds = $model_date->teachersIds ?? (!$this->teachers_id ? $this->getTeachersIds() : [$this->teachers_id]);
        $this->teachersSubject = $this->getDataSubject();
//        echo '<pre>' . print_r($this->teachersSubject, true) . '</pre>';
//        die();
        $this->teachersActivities = $this->getTeachersActivities();
        $this->teachersProgress = $this->getProgressData();
        $this->teachersProgressConfirm = $this->getProgressDataConfirm();
        $this->teachersProgressIndivConfirm = $this->getProgressDataIndivConfirm();
    }

    public static function isOwnTeacher()
    {
        $userId = Yii::$app->user->identity->getId();
        $teachers_id = RefBook::find('users_teachers')->getValue($userId) ?? null;
        return $teachers_id;
    }

    public static function isSignerAvailable()
    {
        return array_keys(Teachers::getTeachersByIds(User::getUsersByRole('signerProgress')));
    }

    public static function isSigner()
    {
        return in_array(self::isOwnTeacher(), self::isSignerAvailable()) || Yii::$app->user->isSuperadmin;
    }

    protected function getRoutine()
    {
        $routine = [];
        $teachersDisorderIds = [];
        $mon = date('n', $this->timestamp_in);
        $year = date('Y', $this->timestamp_in);
        $day_in = date('j', $this->timestamp_in);
        $day_out = date('j', $this->timestamp_out);

        for ($day = $day_in; $day <= $day_out; $day++) {
            $timestamp = mktime(12, 0, 0, $mon, $day, $year); // середина суток
            $date = Yii::$app->formatter->asDate($timestamp, 'php:Y-m-d');
            $isDayOff = Routine::isDayOff($timestamp);
            $isHolidays = Routine::isHolidays($timestamp);
            if ($this->disorder_flag) {
                $usersDisorderIds = Routine::isDisorderUsers($timestamp);
                $teachersDisorderIds = (new Query())->from('teachers_view')
                    ->select('teachers_id')
                    ->where(['user_id' => $usersDisorderIds])
                    ->column();
            }
            $routine[$date] = [
                'isDayOff' => $isDayOff,
                'isHolidays' => $isHolidays,
                'isDisorders' => $teachersDisorderIds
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
        $models = StudyplanSubjectTeachersView::find()
            ->select(new \yii\db\Expression('teachers_id, subject_sect_studyplan_id, subject, sect_name,
            CASE WHEN subject_key IS NOT NULL THEN subject_key::text
                        ELSE 0::text END as subject_key'))
            ->distinct()
            ->where(['plan_year' => $this->plan_year])
            ->andWhere(['teachers_id' => $this->teachersIds])
            ->andWhere(['direction_id' => 1000])
            ->andWhere(['<=', 'load_created_at', $this->timestamp_out]) // отсекаем учеников пришедших поэже отчетного месяца
            ->orderBy('subject, sect_name')
            ->asArray()
            ->all();
        $models = ArrayHelper::index($models, null, ['teachers_id']);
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
            ->select(new \yii\db\Expression('teachers_id, subject_sect_studyplan_id, studyplan_subject_id, title, datetime_in, datetime_out, date_trunc(\'day\',to_timestamp(datetime_in+10800))::date AS date,
            CASE WHEN subject_key IS NOT NULL THEN subject_key::text
                        ELSE 0::text END as subject_key'))
            ->where(['teachers_id' => $this->teachersIds])
            ->andWhere(['direction_id' => 1000])
            ->andWhere(['between', 'datetime_in', $this->timestamp_in, $this->timestamp_out])
            ->andWhere(['status' => 1])
            ->andWhere(['not in', 'studyplan_subject_id', StudyplanSubjectHist::getStudyplanSubjectPass($this->timestamp_in)])
            ->orderBy('datetime_in')
            ->all();
        $data = ArrayHelper::index($models, null, ['teachers_id', 'subject_sect_studyplan_id', 'subject_key', 'date']);
//         echo '<pre>' . print_r($data, true) . '</pre>';        die();
        return $data;
    }

    protected function getProgressData()
    {
        $models = (new Query())->from('lesson_items_progress_studyplan_view')
            ->select(new \yii\db\Expression('teachers_id, subject_sect_studyplan_id, studyplan_subject_id, lesson_date, lesson_mark_id, date_trunc(\'day\',to_timestamp(lesson_date+10800))::date AS date'))
            ->where(['teachers_id' => $this->teachersIds])
            ->andWhere(['between', 'lesson_date', $this->timestamp_in, $this->timestamp_out])
            ->andWhere(['status' => 1])
            ->orderBy('lesson_date')
            ->all();
        //  $data = ArrayHelper::index($models, null, ['teachers_id', 'date', 'subject_sect_studyplan_id', 'studyplan_subject_id']);
//        echo '<pre>' . print_r($data, true) . '</pre>';
//        die();
        return $models;
    }

    protected function getProgressDataConfirm()
    {
        $models = ProgressConfirm::find()
            ->select('subject_sect_studyplan_id,teachers_id,teachers_sign,confirm_status')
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
            ->select('subject_key,teachers_id,teachers_sign,confirm_status')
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
        $data_indiv = ArrayHelper::index($this->teachersProgress, 'studyplan_subject_id', ['teachers_id', 'date', 'subject_sect_studyplan_id']);
        $data = ArrayHelper::index($this->teachersProgress, null, ['teachers_id', 'date', 'subject_sect_studyplan_id']);
        $attributes = ['teachers_id' => 'Преподаватель'];
        $attributes += ['subject' => 'Дисциплина'];
        $attributes += ['sect_name' => 'Группа/ученик'];
        $attributes += ['confirm_status' => 'Статус проверки'];
        $attributes += ['teachers_sign' => 'Подписант'];
        $attributes += ['scale' => 'Монитор заполнения журнала за выбранный месяц'];

        foreach ($this->teachersIds as  $teachers_id) {
            $teachersSubject = $this->teachersSubject[(int)$teachers_id] ?? [];
//                            echo '<pre>' . print_r($this->teachersProgressIndivConfirm[$teachers_id], true) . '</pre>';
            foreach ($teachersSubject as $item => $model) {
                $model['confirm_status'] = $model['subject_key'] != 0 ? $this->getConfirmValue($this->teachersProgressIndivConfirm[$teachers_id] ?? [], $model, 'subject_key', 'confirm_status')
                    : $this->getConfirmValue($this->teachersProgressConfirm[$teachers_id] ?? [], $model, 'subject_sect_studyplan_id', 'confirm_status');
                $model['teachers_sign'] = $model['subject_key'] != 0 ? $this->getConfirmValue($this->teachersProgressIndivConfirm[$teachers_id] ?? [], $model, 'subject_key', 'teachers_sign')
                    : $this->getConfirmValue($this->teachersProgressConfirm[$teachers_id] ?? [], $model, 'subject_sect_studyplan_id', 'teachers_sign');
                $model['timestamp_in'] = $this->timestamp_in;
                $model['scale'] = '';
                $dataTeachers = $this->teachersActivities[$teachers_id][$model['subject_sect_studyplan_id']][$model['subject_key']] ?? [];
                $itemStatus = [];
                foreach ($dataTeachers as $date => $dataSect) {
//                    echo '<pre>' . print_r($this->routine, true) . '</pre>'; die();
                    if ($this->routine[$date]['isDayOff'] || $this->routine[$date]['isHolidays'] || ($this->disorder_flag && in_array($teachers_id, $this->routine[$date]['isDisorders']))) continue;
                    foreach ($dataSect as $item => $dataSubject) {
                        if ($dataSubject['subject_sect_studyplan_id'] == 0) {
                            if (!isset($data_indiv[$teachers_id][$date][$dataSubject['subject_sect_studyplan_id']][$dataSubject['studyplan_subject_id']])) {
                                $check = '<i class="fa fa-square-o" aria-hidden="true" style="color: red"></i>';
                                $itemStatus[] = 2;
                            } elseif ($data_indiv[$teachers_id][$date][$dataSubject['subject_sect_studyplan_id']][$dataSubject['studyplan_subject_id']]['lesson_mark_id'] == null) {
                                $check = '<i class="fa fa-square-o" aria-hidden="true" style="color: orange"></i>';
                                $itemStatus[] = 2;
                            } else {
                                $check = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: green"></i>';
                                $itemStatus[] = 1;
                            };
                            $check = Html::a($check, [Art::isBackend() ? '/teachers/default/studyplan-progress-indiv' : '/execution/teachers/studyplan-progress-indiv', 'id' => $teachers_id, 'subject_key' => base64_encode($dataSubject['subject_key'] . '||' . $dataSubject['datetime_in'])], ['target' => '_blank', 'title' => $dataSubject['title'] . ': ' . Yii::$app->formatter->asDatetime($dataSubject['datetime_in']) . ' - ' . Yii::$app->formatter->asDatetime($dataSubject['datetime_out'])]);
                            $model['scale'] .= $check;
                        } else {
                            if (isset($data[$teachers_id][$date][$dataSubject['subject_sect_studyplan_id']])) {
                                if ($this->getStatusMarkGroup($data[$teachers_id][$date][$dataSubject['subject_sect_studyplan_id']]) > 0) {
                                    $check = '<i class="fa fa-square-o" aria-hidden="true" style="color: orange"></i>';
                                    $itemStatus[] = 2;
                                } else {
                                    $check = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: green"></i>';
                                    $itemStatus[] = 1;
                                }
                            } else {
                                $check = '<i class="fa fa-square-o" aria-hidden="true" style="color: red"></i>';
                                $itemStatus[] = 2;
                            }
                            $check = Html::a($check, [Art::isBackend() ? '/teachers/default/studyplan-progress' : '/execution/teachers/studyplan-progress', 'id' => $teachers_id, 'subject_sect_studyplan_id' => base64_encode($dataSubject['subject_sect_studyplan_id'] . '||' . $dataSubject['datetime_in'])], ['target' => '_blank', 'title' => $dataSubject['title'] . ': ' . Yii::$app->formatter->asDatetime($dataSubject['datetime_in']) . ' - ' . Yii::$app->formatter->asDatetime($dataSubject['datetime_out'])]);
                            $model['scale'] .= $check;
                        }
                    }
                }
                $st = (array_product($itemStatus) != 1 || empty($itemStatus)) ? 2 : 1;
                if ($this->view_flag == $st || $this->view_flag == 0) $load_data[] = $model;
            }
        }
        return ['data' => $load_data, 'attributes' => $attributes];
    }

    protected function getStatusMarkGroup($array)
    {
        return isset($array) ? count(array_keys(array_column($array, 'lesson_mark_id'), null)) : [];
    }

    protected function getConfirmValue($data, $value, $key, $field)
    {
        $confirmValue = null;
        if (isset($data[$value[$key]])) {
            $confirmValue = $data[$value[$key]][$field];
        }
        return $confirmValue;
    }

    public static function getCheckLabelHints()
    {
        $check[] = '<i class="fa fa-check-square-o" aria-hidden="true" style="color: green"></i> - Журнал заполнен';
        $check[] = '<i class="fa fa-square-o" aria-hidden="true" style="color: red"></i> - Не заполнена дата';
        $check[] = '<i class="fa fa-square-o" aria-hidden="true" style="color: orange"></i> - Не проставлена оценка или посещение *';

        return implode('<br/>', $check);

    }

}