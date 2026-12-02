<?php

namespace common\models\history;

use artsoft\helpers\ArtHelper;
use artsoft\helpers\RefBook;
use common\models\schedule\ConsultScheduleConfirm;
use common\models\schedule\SubjectScheduleConfirm;
use common\widgets\history\BaseHistory;

class ConsultScheduleConfirmHistory extends BaseHistory
{

    public static function getTableName()
    {
        return 'consult_schedule_confirm_hist';
    }

    public static function getModelName()
    {
        return ConsultScheduleConfirm::class;
    }

    protected function getFields()
    {
        return [
            'teachers_id',
            'plan_year',
            'confirm_status',
            'teachers_sign',
            'sign_message',
        ];
    }

    /**
     * @param $model
     * @param $name
     * @param $value
     * @return string|null
     * @throws \yii\base\InvalidConfigException
     */
    protected static function getDisplayValue($model, $name, $value)
    {

        switch ($name) {
            case 'teachers_id':
                return isset($model->teachers_id) ? RefBook::find('teachers_fio')->getValue($model->teachers_id) : $value;
            case 'teachers_sign':
                return isset($model->teachers_sign) ? RefBook::find('teachers_fio')->getValue($model->teachers_sign) : $value;
            case 'plan_year':
                return isset($model->plan_year) ? ArtHelper::getStudyYearsList()[$value] : $value;
            case 'confirm_status':
                return isset($model->confirm_status) ? ConsultScheduleConfirm::getDocStatusValue($value) : $value;
        }
        return parent::getDisplayValue($model, $name, $value);
    }

}