<?php

namespace common\models\schedule;

use artsoft\behaviors\TimeFieldBehavior;
use artsoft\helpers\ArtHelper;
use artsoft\helpers\Schedule;
use artsoft\widgets\Notice;
use common\models\auditory\Auditory;
use common\models\guidejob\Direction;
use common\models\studyplan\StudyplanSubject;
use common\models\subjectsect\SubjectSectStudyplan;
use common\models\teachers\TeachersLoad;
use common\models\teachers\TeachersLoadTrait;
use common\models\teachers\TeachersPlan;
use Yii;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\helpers\ArrayHelper;

/**
 * This is the model class for table "subject_schedule".
 *
 * @property int $id
 * @property int $teachers_load_id
 * @property int|null $week_num
 * @property int|null $week_day
 * @property int|null $time_in
 * @property int|null $time_out
 * @property int|null $auditory_id
 * @property string $description
 * @property int $created_at
 * @property int|null $created_by
 * @property int $updated_at
 * @property int|null $updated_by
 * @property int $version
 * @property int $time_duration
 *
 * @property TeachersLoad $teachersLoad
 * @property Direction $direction
 */
class SubjectSchedule extends \artsoft\db\ActiveRecord
{
    use TeachersLoadTrait;

    public $time_duration;

   /* const DURATION = [
        '20' => '20 мин',
        '25' => '25 мин',
        '30' => '30 мин',
        '35' => '35 мин',
        '40' => '40 мин',
        '45' => '45 мин',
        '50' => '50 мин',
        '55' => '55 мин',
        '60' => '60 мин',
        '65' => '65 мин',
        '70' => '70 мин',
        '75' => '75 мин',
        '80' => '80 мин',
        '85' => '85 мин',
        '90' => '90 мин',
        '95' => '95 мин',
        '100' => '100 мин',
        '105' => '105 мин',
        '110' => '110 мин',
        '115' => '115 мин',
        '120' => '120 мин',
        '125' => '125 мин',
        '135' => '135 мин',
        '160' => '160 мин',
        '180' => '180 мин',
        '240' => '240 мин',
    ];*/
    const DURATION = [
        '750' => '0.25 ак.ч - 12 мин',
        '1320' => '0.5 ак.ч - 22 мин',
        '2100' => '0.75 ак.ч - 35 мин',
        '2700' => '1 ак.ч - 45 мин',
        '3300' => '1.25 ак.ч - 55 мин',
        '3900' => '1.5 ак.ч - 1ч.05 мин',
        '4200' => '1.5+ ак.ч - 1ч.10 мин',
        '4800' => '1.75 ак.ч - 1ч.20 мин',
        '5400' => '2 ак.ч - 1ч.30 мин',
        '6000' => '2.25 ак.ч - 1ч.40 мин',
        '6300' => '2.3 ак.ч - 1ч.45 мин',
        '6600' => '2.45 ак.ч - 1ч.50 мин',
        '6900' => '2.5 ак.ч - 1ч.55 мин',
        '7500' => '2.75 ак.ч - 2ч.05 мин',
        '8100' => '3 ак.ч - 2ч.15 мин',
        '9000' => '3.25 ак.ч - 2ч.30 мин',
        '9600' => '3.5 ак.ч - 2ч.40 мин',
        '10200' => '3.75 ак.ч - 2ч.50 мин',
        '10800' => '4 ак.ч - 3ч.00 мин',
    ];

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'subject_schedule';
    }

    /**
     * @return array
     */
    public function behaviors()
    {
        return [
            BlameableBehavior::class,
            TimestampBehavior::class,
            [
                'class' => TimeFieldBehavior::class,
                'attributes' => ['time_in', 'time_out'],
            ]
        ];
    }

    public function beforeValidate()
    {
        if (preg_match('/^([01]?[0-9]|2[0-3])(:|\.)[0-5][0-9]$/', $this->time_in)) {
            $this->time_out = Schedule::decodeTime(Schedule::encodeTime($this->time_in) + $this->time_duration);
        }
        return parent::beforeValidate();
    }

    public function afterFind()
    {
        $this->time_duration = ($this->time_out - $this->time_in);
        parent::afterFind();
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['teachers_load_id', 'week_num', 'week_day', 'auditory_id', 'time_duration'], 'integer'],
            [['teachers_load_id', 'week_day', 'auditory_id', 'time_in', 'time_out', 'time_duration'], 'required'],
            [['time_in', 'time_out', 'teachersLoadId'], 'safe'],
            [['week_num'], 'default', 'value' => 0],
            [['description'], 'string', 'max' => 512],
            [['teachers_load_id'], 'exist', 'skipOnError' => true, 'targetClass' => TeachersLoad::class, 'targetAttribute' => ['teachers_load_id' => 'id']],
            [['time_in', 'time_out'], 'checkFormatTime', 'skipOnEmpty' => false, 'skipOnError' => false],
            [['time_out'], 'compare', 'compareAttribute' => 'time_in', 'operator' => '>', 'message' => 'Время окончания не может быть меньше или равно времени начала.'],
            //  [['auditory_id', 'time_in'], 'unique', 'targetAttribute' => ['auditory_id', 'time_in'], 'message' => 'time and place is busy place select new one.'],
            [['auditory_id'], 'checkScheduleOverLapping', 'skipOnEmpty' => false],
            //  [['auditory_id'], 'checkScheduleAccompLimit', 'skipOnEmpty' => false],
        ];
    }


    public function checkFormatTime($attribute, $params)
    {
        if (!preg_match('/^([01]?[0-9]|2[0-3])(:|\.)[0-5][0-9]$/', $this->$attribute)) {
            $this->addError($attribute, 'Формат ввода времени не верен.');
        }
    }

    public function checkScheduleOverLapping($attribute, $params)
    {
        if ($this->teachersLoad->subject_sect_studyplan_id == 0 && $this->teachersLoad->direction_id == 1000 && $this->getTeachersPlanScheduleOverLapping() === false) {
            $message = 'Заданное расписание не соответствует планированию индивидуальных занятий!';
            $this->addError($attribute, $message);
            Notice::registerDanger($message);
            //print_r(RefBook::find('subject_schedule_plan_year')->getValue($this->id));
        }
    }

    /**
     * Заданное расписание не соответствует планированию индивидуальных занятий!
     * @return bool
     */
    public function getTeachersPlanScheduleOverLapping()
    {
        $thereIsAnOverlapping = TeachersPlan::find()
            ->where(
                ['AND',
                    ['=', 'teachers_id', $this->teachersLoad->teachers_id],
                    ['auditory_id' => $this->auditory_id],
                    ['plan_year' => $this->teachersLoad->studyplanSubject->studyplan->plan_year ?? ArtHelper::getStudyYearDefault()],
                    ['AND',
                        ['<=', 'time_plan_in', Schedule::encodeTime($this->time_in)],
                        ['>=', 'time_plan_out', Schedule::encodeTime($this->time_out)],
                    ],
                    ['=', 'week_day', $this->week_day]
                ])->andWhere(new \yii\db\Expression('CASE WHEN week_num != 0 THEN week_num = :week_num ELSE TRUE END', [':week_num' => $this->week_num]))
            ->exists();

        return $thereIsAnOverlapping;
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => Yii::t('art', 'ID'),
            'teachers_load_id' => Yii::t('art/teachers', 'Teachers Load'),
            'week_num' => Yii::t('art/guide', 'Week Num'),
            'week_day' => Yii::t('art/guide', 'Week Day'),
            'time_in' => Yii::t('art/guide', 'Time In'),
            'time_out' => Yii::t('art/guide', 'Time Out'),
            'auditory_id' => Yii::t('art/guide', 'Auditory'),
            'description' => Yii::t('art', 'Description'),
            'created_at' => Yii::t('art', 'Created'),
            'created_by' => Yii::t('art', 'Created By'),
            'updated_at' => Yii::t('art', 'Updated'),
            'updated_by' => Yii::t('art', 'Updated By'),
            'version' => Yii::t('art', 'Version'),
            'time_duration' => 'Продолжительность занятия',
        ];
    }

    public function optimisticLock()
    {
        return 'version';
    }

    /**
     * Gets query for [[Direction]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getTeachersLoad()
    {
        return $this->hasOne(TeachersLoad::class, ['id' => 'teachers_load_id']);
    }

    public function getDirectionId()
    {
        return $this->teachersLoad->direction_id;
    }

    public function getTeachersId()
    {
        return $this->teachersLoad->teachers_id;
    }

    public function getDirection()
    {
        return Direction::findOne($this->getDirectionId());
    }

    /**
     * Gets query for [[SubjectSectStudyplan]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getSubjectSectStudyplan()
    {
        return $this->teachersLoad->subject_sect_studyplan_id != 0 ? SubjectSectStudyplan::findOne($this->teachersLoad->subject_sect_studyplan_id) : null;
    }

    /**
     * @return \yii\db\ActiveQuery|null
     */
    public function getStudyplanSubject()
    {
        return $this->teachersLoad->studyplan_subject_id != 0 ? StudyplanSubject::findOne($this->teachersLoad->studyplan_subject_id) : null;
    }

    /**
     * @return bool|\yii\db\ActiveQuery
     */
    public function isSubjectMontly()
    {
        if ($this->teachersLoad->subject_sect_studyplan_id != 0) {
            return $this->subjectSectStudyplan->subjectSect->subjectCat->isMonthly();
        } elseif ($this->teachersLoad->studyplan_subject_id != 0) {
            return $this->studyplanSubject->subjectCat->isMonthly();
        }
        return false;
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getAuditory()
    {
        return $this->hasOne(Auditory::class, ['id' => 'teachers_id']);
    }


    /**
     * Получаем расписание группы или дисциплины ученика
     * @param $subject_sect_studyplan_id
     * @param $studyplan_subject_id
     * @return array
     */
    public static function getSchedule($subject_sect_studyplan_id, $studyplan_subject_id)
    {
        return SubjectSchedule::find()
            ->innerJoin('teachers_load', 'teachers_load.id = subject_schedule.teachers_load_id')
            ->innerJoin('guide_teachers_direction', 'guide_teachers_direction.id = teachers_load.direction_id')
            ->where(
                ['AND',
                    ['=', 'subject_sect_studyplan_id', $subject_sect_studyplan_id],
                    ['=', 'studyplan_subject_id', $studyplan_subject_id],
                ])
            ->andWhere(['is', 'guide_teachers_direction.parent', null])
            ->all();
    }

    public static function getScheduleSectAll($modelsSubjectSectStudyplan)
    {
        $string = [];
        $ids = \yii\helpers\ArrayHelper::getColumn($modelsSubjectSectStudyplan, 'id');
        $ids = array_filter($ids);
        $models = SubjectSchedule::find()
            ->select(['subject_sect_studyplan_id','week_num','week_day','time_in','time_out','concat(user_common.last_name, \' \', "left"(user_common.first_name::text, 1), \'.\', "left"(user_common.middle_name::text, 1), \'.\') AS teachers_fio'])
            ->innerJoin('teachers_load', 'teachers_load.id = subject_schedule.teachers_load_id')
            ->innerJoin('guide_teachers_direction', 'guide_teachers_direction.id = teachers_load.direction_id')
            ->leftJoin('teachers', 'teachers.id = teachers_load.teachers_id')
            ->leftJoin('user_common', 'user_common.id = teachers.user_common_id')
            ->where(
                ['AND',
                    ['subject_sect_studyplan_id' => $ids],
                    ['studyplan_subject_id' => 0],
                ])
            ->andWhere(['is', 'guide_teachers_direction.parent', null])
            ->asArray()
            ->all();
//        echo '<pre>' . print_r($models, true) . '</pre>'; die();
        $models = ArrayHelper::index($models, null, 'subject_sect_studyplan_id');
        foreach ($models as $subject_sect_studyplan_id => $model) {
            $string[$subject_sect_studyplan_id] = '';
            foreach ($model as $itm => $m) {
                $s = ' ' . \artsoft\helpers\ArtHelper::getWeekValue('short', $m['week_num']) . ' ' . \artsoft\helpers\ArtHelper::getWeekdayValue('short', $m['week_day']) . ' ' . Schedule::decodeTime($m['time_in']) . '-' . Schedule::decodeTime($m['time_out']) . ' ';
                $s .= '[' . $m['teachers_fio'] . ']' ?? '';
                $string[$subject_sect_studyplan_id] .= $s;
            }
        }

        return $string;
    }
    /* public function afterSave($insert, $changedAttributes)
     {
         parent::afterSave($insert, $changedAttributes);

         $model = TeachersLoad::find()
             ->where(['=', 'id', $this->teachers_load_id])
             ->andWhere(['=', 'direction_id', 1000])
             ->one();
         if ($model) {
             $modelFind = TeachersLoad::find()
                 ->where(['=', 'studyplan_subject_id', $model->studyplan_subject_id])
                 ->andWhere(['=', 'load_time', $model->load_time])
                 ->andWhere(['=', 'direction_id', 1001])
                 ->one();
             if ($modelFind) {
                 $m = new SubjectSchedule();
                 $m->teachers_load_id = $modelFind->id;
                 $m->week_num = $this->week_num;
                 $m->week_day = $this->week_day;
                 $m->time_in = $this->time_in;
                 $m->time_out = $this->time_out;
                 $m->auditory_id = $this->auditory_id;
                 $m->save(false);
             }
         }
     }*/
    // Автоматическое добавление расписания для концертмейтера
    public function beforeSave($insert)
    {
        // Получаем старые значения
        $oldValues = $this->getOldAttributes();

        if (parent::beforeSave($insert)) {
            $model = TeachersLoad::find()
                ->where(['=', 'id', $this->teachers_load_id])
                ->andWhere(['=', 'direction_id', 1000])
                ->one();
            if ($model) {
                $modelFind = TeachersLoad::find()
                    ->where(['=', 'studyplan_subject_id', $model->studyplan_subject_id])
                    ->andWhere(['=', 'subject_sect_studyplan_id', $model->subject_sect_studyplan_id])
                    ->andWhere(['=', 'load_time', $model->load_time])
                    ->andWhere(['=', 'direction_id', 1001])
                    ->one();
                if ($modelFind) {
                    $m = $insert ? new SubjectSchedule() : (SubjectSchedule::find()
                            ->where(['=', 'teachers_load_id', $modelFind->id])
                            ->andWhere(['=', 'week_num', $oldValues['week_num']])
                            ->andWhere(['=', 'time_in', Schedule::encodeTime($oldValues['time_in'])])
                            ->andWhere(['=', 'time_out', Schedule::encodeTime($oldValues['time_out'])])
                            ->andWhere(['=', 'auditory_id', $oldValues['auditory_id']])
                            ->one() ?? new SubjectSchedule());
                    $m->teachers_load_id = $modelFind->id;
                    $m->week_num = $this->week_num;
                    $m->week_day = $this->week_day;
                    $m->time_in = Schedule::decodeTime($this->time_in);
                    $m->time_out = Schedule::decodeTime($this->time_out);
                    $m->auditory_id = $this->auditory_id;
                    $m->save(false);
                }
            }
            return true;
        } else {
            return false;
        }
    }

    /**
     * @return array
     */
    public static function getDurationList()
    {
        return self::DURATION;
    }

    /**
     * @return bool
     */
    public function beforeDelete()
    {
        $this->updated_at = time();
        $this->updated_by = Yii::$app->user->identity->getId();
        $this->save();
        return parent::beforeDelete();
    }
}
