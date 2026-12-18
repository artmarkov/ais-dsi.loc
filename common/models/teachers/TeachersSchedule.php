<?php

namespace common\models\teachers;

use artsoft\fileinput\models\FileManager;
use artsoft\helpers\ArtHelper;
use artsoft\helpers\DocTemplate;
use artsoft\helpers\RefBook;
use artsoft\helpers\Schedule;
use common\models\info\Document;
use common\models\schedule\SubjectScheduleConfirm;
use Yii;
use yii\db\Exception;
use yii\helpers\ArrayHelper;

class TeachersSchedule
{
    const template_timesheet = 'document/teachers_schedule.xlsx';

    protected $models;
    protected $plan_year;
    protected $plan_year_next;
    protected $teachers_id;
    protected $direction_flag;
    protected $direction_id;
    protected $direction_vid_id;
    protected $subject_type_id;
    protected $teachers_fio;
    protected $modelConfirm;
    protected $tmplName;
    protected $template;

    public function __construct($model_date)
    {
        $this->plan_year = $model_date->plan_year;
        $this->plan_year_next = $model_date->plan_year + 1;
        $this->teachers_id = $model_date->teachers_id;
        $this->direction_flag = $model_date->direction_flag ?? false;
        $this->direction_id = $this->direction_flag == true ? $model_date->direction_id : false;
        $this->direction_vid_id = $this->direction_flag == true ? $model_date->direction_vid_id : false;
        $this->subject_type_id = $this->direction_flag == true ? $model_date->subject_type_id : false;
        $this->teachers_fio = RefBook::find('teachers_fullname')->getValue($this->teachers_id);
        $this->modelTeachers = Teachers::findOne($this->teachers_id);
        $this->modelConfirm = $this->getConfirmData();
        $this->tmplName = ArtHelper::slug($this->teachers_fio) . '-' . Yii::$app->formatter->asDate(time(), 'php:YmdHis') . '.xlsx';
        $this->template = Yii::getAlias('@runtime/') . $this->tmplName;
       // echo '<pre>' . print_r($this->direction_id, true) . '</pre>'; die();
    }

    public function getData()
    {
        $data = $this->modelTeachers->getTeachersScheduleQuery($this->plan_year, $this->direction_id, $this->direction_vid_id, $this->subject_type_id);
        $this->models = ArrayHelper::index($data, null, ['week_day']);
        return $this->models;
    }

    protected function getConfirmData()
    {
        return SubjectScheduleConfirm::find()
            ->where(['=', 'teachers_id', $this->teachers_id])
            ->andWhere(['=', 'plan_year', $this->plan_year])
            ->one();
    }

    /**
     * формирование документов: Расписание преподавателя
     *
     * @param $template
     * @throws \yii\base\InvalidConfigException
     */
    public function saveXls()
    {
        $auditory_list = RefBook::find('auditory_memo_1')->getList();
        $direction_list = \common\models\guidejob\Direction::getDirectionShortList();
        $direction_list_full = \common\models\guidejob\Direction::getDirectionList();
        $direction_vid_list = \common\models\guidejob\DirectionVid::getDirectionVidShortList();
        $direction_vid_list_full = \common\models\guidejob\DirectionVid::getDirectionVidList();

        $data[] = [
            'rank' => 'doc',
            'direction' => $direction_list_full[$this->direction_id] ?? 'Все',
            'direction_vid' => $direction_vid_list_full[$this->direction_vid_id] ?? 'Все',
            'subject_type' => $this->subject_type_id ? RefBook::find('subject_type_name')->getValue($this->subject_type_id) : 'Все',
            'plan_year' => ArtHelper::getStudyYearsValue($this->plan_year),
            'teachers_fio' => RefBook::find('teachers_fio')->getValue($this->teachers_id),
            'signer_fio' => $this->modelConfirm ? RefBook::find('teachers_fio')->getValue($this->modelConfirm->teachers_sign) : '',
            'date_sign' => $this->modelConfirm ? Yii::$app->formatter->asDate($this->modelConfirm->updated_at) : '',
        ];

        $dataSchedule = [];
        foreach ($this->models ?? $this->getData() as $day => $value) {
            $dataSchedule[$day] = [
                'day' => $day,
                'day_string' => \artsoft\helpers\ArtHelper::getWeekdayValue('name', $day),
            ];
            foreach ($value as $index => $items) {
                $time = Schedule::encodeTime($items->time_out) - Schedule::encodeTime($items->time_in);
                $time = Schedule::astr2academ($time);
                $dataSchedule[$day]['items'][] = [
                    'index' => $index,
                    'time' => $items->time_in . ' - ' . $items->time_out,
                    'time_load' => $time,
                    'sect_name' => $items->sect_name,
                    'subject_type' => RefBook::find('subject_type_name_dev')->getValue($items->subject_type_id),
                    'subject' => $items->subject,
                    'direction' => $direction_list[$items->direction_id] ?? '',
                    'direction_vid' => $direction_vid_list[$items->direction_vid_id] ?? '',
                    'auditory' => $auditory_list[$items->auditory_id] ?? '',
                ];
            }

        }
//        echo '<pre>' . print_r($dataSchedule, true) . '</pre>'; die();
        $output_file_name = str_replace('.', '_' . ArtHelper::slug(RefBook::find('teachers_fio')->getValue($this->teachers_id)) . '.' . Yii::$app->formatter->asDate(time(), 'php:Y_m_d H_i') . '.', basename(self::template_timesheet));

        return DocTemplate::get(self::template_timesheet)->setHandler(function ($tbs) use ($data, $dataSchedule) {
            /* @var $tbs clsTinyButStrong */
            $tbs->MergeBlock('doc', $data);
            $tbs->MergeBlock('day', $dataSchedule);

        })->save($this->template);
    }

    /**
     * @param $this->tmplName
     * @throws \yii\base\InvalidConfigException
     */
    public function makeDocument()
    {
        $transaction = \Yii::$app->db->beginTransaction();
        try {
            $title = 'Выписки из расписания занятий за ' . $this->plan_year . '/' . $this->plan_year_next . ' учебный год';
            $modelTeachers = Teachers::findOne($this->teachers_id);
            $modelDoc = Document::find()
                    ->where(['user_common_id' => $modelTeachers->user_common_id])
                    ->andWhere(['title' => $title])
                    ->one() ?? new Document();
            $modelDoc->user_common_id = $modelTeachers->user_common_id;
            $modelDoc->doc_date = Yii::$app->formatter->asDate(time());
            $modelDoc->title = $title;
            $flag = $modelDoc->save(false);
            $file = new FileManager();
            $file->orig_name = $this->tmplName;
            $file->name = $this->tmplName;
            $file->size = filesize($this->template);
            $file->type = 'xlsx';
            $file->item_id = $modelDoc->id;
            $file->class = 'Document';
            $file->sort = 0;
            $filename_new = FileManager::getAbsoluteDir() . DIRECTORY_SEPARATOR . FileManager::getFolder('Document') . DIRECTORY_SEPARATOR . $file->name;
            copy($this->template, $filename_new);
            $flag = $flag && $file->save(false);

            if ($flag) {
                $transaction->commit();
            }
        } catch (Exception $e) {
            print_r($e->errorInfo);
            $transaction->rollBack();
        }
    }

    public function cliarTemp() {
        if (file_exists($this->template)) {
            unlink($this->template);
        }
    }

    public function uploadFile() {
        if (file_exists($this->template)) {
            Yii::$app->response->sendFile($this->template, $this->tmplName)->send();
        }
    }

}

