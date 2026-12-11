<?php

namespace common\models\reports;

use artsoft\widgets\Tooltip;
use common\models\education\EducationProgramm;
use common\models\education\SummaryProgress;
use common\models\studyplan\Studyplan;
use common\models\studyplan\StudyplanSubjectHist;
use common\models\teachers\Teachers;
use common\models\teachers\TeachersLoadStudyplanView;
use yii\helpers\ArrayHelper;

class ProgrammStat
{
    protected $plan_year;
    protected $education_cat_id;
    protected $programm_list;
    protected $courseList;
    protected $programmIds;
    protected $teachersIds;
    protected $loadData;
    protected $teachers_list;

    public function __construct($model_date)
    {
        $this->programmIds = $model_date->programm_id;
        $this->teachersIds = $model_date->teachers_id ?? [];
        $this->education_cat_id = $model_date->education_cat_id ?? null;
        $this->courseList = $model_date->course;
        $this->plan_year = $model_date->plan_year;
        $this->programm_list = $this->getProgrammList($this->programmIds);
        $this->teachers_list = $this->getTeachersList();
        $this->loadData = $this->getTeachersLoadData();
//        echo '<pre>' . print_r($this->loadData, true) . '</pre>';
//        die();
    }

    /**
     * @param bool $programmIds
     * @return array
     */
    protected function getTeachersList()
{
    $models = Teachers::getTeachersAll(1);

    return $models;
}
    protected function getProgrammList($programmIds = false)
    {
        $models = EducationProgramm::find()
            ->select('id, short_name as name')
            ->where(['status' => EducationProgramm::STATUS_ACTIVE]);
        if ($programmIds) $models = $models->andWhere(['id' => $programmIds]);
        $models = $models->orderBy('short_name')
            ->asArray()->all();

        return ArrayHelper::map($models, 'id', 'name');
    }
    /**
     * @return mixed
     * @throws \yii\base\InvalidConfigException
     */
    protected function getTeachersLoadData()
    {
        $models = TeachersLoadStudyplanView::find()
            ->select(new \yii\db\Expression('plan_year, teachers_id, subject, course, programm_id, COUNT(programm_id) AS count_programm'))
            ->where(['plan_year' => $this->plan_year])
            ->andWhere(['status' => Studyplan::STATUS_ACTIVE])
            ->andWhere(['not in', 'studyplan_subject_id', StudyplanSubjectHist::getStudyplanSubjectPass()])
            ->andWhere(['IS NOT', 'teachers_id', NULL]);
        if ($this->education_cat_id) $models = $models->andWhere(['education_cat_id' => $this->education_cat_id]);
        if ($this->teachersIds) $models = $models->andWhere(['teachers_id' => $this->teachersIds]);
        if ($this->programmIds) $models = $models->andWhere(['programm_id' => $this->programmIds]);
        if ($this->courseList) $models = $models->andWhere(['course' => $this->courseList]);
        $models = $models->groupBy(['plan_year', 'teachers_id', 'subject', 'course', 'programm_id'])
            ->orderBy('plan_year, teachers_id, subject, course, programm_id')->asArray()->all();
        return $models;
    }

    /**
     * @return array
     * @throws \Throwable
     */
    public function getData()
    {
        $data = [];

        $attributes = [
            'teachers_fio' => 'Преподаватель',
            'subject' => 'Дисциплина',
            'course' => 'Класс',
            'programm_name' => 'Программа',
            'count_programm' => 'Кол-во',
        ];
        foreach ($this->loadData as $item => $model) {
            $data[$item]['teachers_id'] = $model['teachers_id'];
            $data[$item]['teachers_fio'] = $this->teachers_list[$model['teachers_id']] ?? $model['teachers_id'];
            $data[$item]['subject'] = $model['subject'];
            $data[$item]['course'] = $model['course'];
            $data[$item]['programm_id'] = $model['programm_id'];
            $data[$item]['programm_name'] = $this->programm_list[$model['programm_id']] ?? $model['programm_id'];
            $data[$item]['count_programm'] = $model['count_programm'];

        }

        return ['data' => $data, 'attributes' => $attributes];
    }
}
