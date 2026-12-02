<?php

namespace common\models\education;

use artsoft\Art;
use artsoft\behaviors\DateFieldBehavior;
use artsoft\helpers\ArtHelper;
use artsoft\helpers\RefBook;
use artsoft\helpers\Schedule;
use artsoft\widgets\Notice;
use common\models\routine\Routine;
use common\models\schedule\SubjectScheduleView;
use common\models\studyplan\Studyplan;
use common\models\studyplan\StudyplanSubject;
use common\models\studyplan\StudyplanSubjectHist;
use common\models\subjectsect\SubjectSectStudyplan;
use Yii;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\Query;
use yii\helpers\ArrayHelper;
use yii\helpers\Url;
use yii\web\NotFoundHttpException;

/**
 * This is the model class for table "lesson_items".
 *
 * @property int $id
 * @property int|null $subject_sect_studyplan_id
 * @property int|null $studyplan_subject_id
 * @property int $lesson_test_id
 * @property int $lesson_date
 * @property string|null $lesson_topic
 * @property string|null $lesson_rem
 * @property int $created_at
 * @property int|null $created_by
 * @property int $updated_at
 * @property int|null $updated_by
 * @property int $version
 * @property int $teachers_id
 * @property int $datetime_in
 * @property int $datetime_out
 * @property int $auditory_id
 *
 * @property LessonTest $lessonTest
 * @property LessonProgress[] $lessonProgresses
 */
class LessonItems extends \artsoft\db\ActiveRecord
{
    const SCENARIO_COMMON = 'common';

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'lesson_items';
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
                'class' => DateFieldBehavior::class,
                'attributes' => ['lesson_date'],
            ],
        ];
    }

    public function beforeSave($insert)
    {
        if ($this->isNewRecord) {
            $model = SubjectScheduleView::find()->where(
                ['AND',
                    ['=', 'subject_sect_studyplan_id', $this->subject_sect_studyplan_id != null ? $this->subject_sect_studyplan_id : 0],
                    ['=', 'studyplan_subject_id', $this->studyplan_subject_id != null ? $this->studyplan_subject_id : 0],
                    ['=', 'week_day', Schedule::timestamp2WeekDay(strtotime($this->lesson_date))],
                ]);
            if ($this->teachers_id != null) {
                $model = $model->andWhere(['=', 'teachers_id', $this->teachers_id]);
            }
            $model = $model->one();

            if ($model) {
                $this->datetime_in = Yii::$app->formatter->asTimestamp($this->lesson_date . ' ' . $model->time_in);
                $this->datetime_out = Yii::$app->formatter->asTimestamp($this->lesson_date . ' ' . $model->time_out);
                $this->auditory_id = $model->auditory_id;
                if ($this->teachers_id == null) {
                    $this->teachers_id = $model->teachers_id;
                }
            }
//            echo '<pre>' . print_r($this, true) . '</pre>'; die();
        }
        return parent::beforeSave($insert);
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['subject_sect_studyplan_id', 'studyplan_subject_id', 'lesson_test_id', 'version', 'teachers_id', 'auditory_id'], 'integer'],
            [['subject_sect_studyplan_id', 'studyplan_subject_id', 'version'], 'default', 'value' => 0],
            [['lesson_test_id', 'lesson_date'], 'required'],
            [['lesson_date', 'datetime_in', 'datetime_out'], 'safe'],
//            [['lesson_test_id'], 'checkLessonTestExist', 'skipOnEmpty' => false, 'on' => self::SCENARIO_COMMON],
            [['lesson_date'], 'checkLessonExist', 'skipOnEmpty' => false, 'on' => self::SCENARIO_COMMON],
            [['lesson_date'], 'checkLessonDate', 'skipOnEmpty' => false, 'on' => self::SCENARIO_COMMON],
            [['lesson_date'], 'checkHolidays', 'skipOnEmpty' => false, 'on' => self::SCENARIO_COMMON],
            [['lesson_date'], 'checkDisorder', 'skipOnEmpty' => false, 'on' => self::SCENARIO_COMMON],
            [['lesson_test_id'], 'checkLessonTest', 'skipOnEmpty' => false, 'on' => self::SCENARIO_COMMON],
            [['lesson_topic'], 'string', 'max' => 512],
            [['lesson_rem'], 'string', 'max' => 1024],
            [['subject_sect_studyplan_id', 'studyplan_subject_id', 'lesson_test_id', 'lesson_date', 'teachers_id'], 'unique', 'on' => $this->isNewRecord],
            [['lesson_test_id'], 'exist', 'skipOnError' => true, 'targetClass' => LessonTest::className(), 'targetAttribute' => ['lesson_test_id' => 'id']],
        ];
    }

    public function checkHolidays($attribute, $params)
    {
        if ((Routine::isHolidays(strtotime($this->$attribute)) || Routine::isCelebrations(strtotime($this->$attribute))) && Art::isFrontend()) {
            $this->addError($attribute, 'Каникулярное время или праздники. Ввод ограничен.');
        }
    }

    public function checkDisorder($attribute, $params)
    {
        $user_id = Yii::$app->user->identity->getId();
        if (Routine::isDisorder(strtotime($this->$attribute), $user_id) && Art::isFrontend()) {
            $this->addError($attribute, 'Преподаватель на больничном. Ввод ограничен.');
        }
    }

//    public function checkLessonTestExist($attribute, $params)
//    {
//        if ($this->isNewRecord) {
//            $test = LessonTest::findOne($this->lesson_test_id);
//            if ($test->test_category != 1) {
//                $checkLesson = self::find()->where(
//                    ['AND',
//                        ['=', 'subject_sect_studyplan_id', $this->subject_sect_studyplan_id],
//                        ['=', 'studyplan_subject_id', $this->studyplan_subject_id],
//                        ['=', 'lesson_test_id', $this->lesson_test_id],
//                    ]);
//                if ($checkLesson->exists() === true) {
//                    $this->addError($attribute, 'Данный вид занятия уже существует для дисциплины!');
//                }
//            }
//        }
//    }

    public function checkLessonTest($attribute, $params)
    {
        $res = $studentsFio = [];
        $test = LessonTest::findOne($this->lesson_test_id);
        if ($test->test_category != 1) {
            $studyplanSubjectIds = array_column(array_filter($_POST['LessonProgress'], function ($item) {
                return $item['lesson_mark_id'] != null;
            }), 'studyplan_subject_id');
            foreach ($studyplanSubjectIds as $studyplan_subject_id) {
                if ($test->test_category == 2) {
                    $checkLesson = LessonProgress::find()
                        ->joinWith('studyplanSubject')
                        ->where(['studyplan_subject.med_cert' => true])
                        ->andWhere(['lesson_progress.studyplan_subject_id' => $studyplan_subject_id]);
                } elseif ($test->test_category == 3) {
                    $checkLesson = LessonProgress::find()
                        ->joinWith('studyplanSubject')
                        ->where(['studyplan_subject.fin_cert' => true])
                        ->andWhere(['lesson_progress.studyplan_subject_id' => $studyplan_subject_id]);
                }
                if ($checkLesson->exists() === false) {
                    $res[] = $studyplan_subject_id;
                }
            }
            if (!empty($res)) {
                $studentsFio = (new \yii\db\Query())->select('student_fio')->from('studyplan_subject_view')->distinct()
                    ->where(['studyplan_subject_id' => $res])
                    ->orderBy('student_fio')
                    ->column();
                $message = 'Данный вид занятия - "' . $test->test_name . '" недоступен в учебном плане ученика: ' . implode(',', $studentsFio);
                // Notice::registerDanger($message);
                $this->addError($attribute, $message);
            }
        }
    }

    public function checkLessonExist($attribute, $params)
    {
        if ($this->isNewRecord) {
            $test = LessonTest::findOne($this->lesson_test_id);
            if ($test->test_category == 1) {
                $checkLesson = self::find()->where(
                    ['AND',
                        ['=', 'subject_sect_studyplan_id', $this->subject_sect_studyplan_id],
                        ['=', 'studyplan_subject_id', $this->studyplan_subject_id],
                        ['=', 'lesson_date', strtotime($this->lesson_date)],
                        ['OR', ['teachers_id' => $this->teachers_id], ['teachers_id' => NULL]],

                    ]);
                if ($checkLesson->exists() === true) {
                    $this->addError($attribute, 'Занятие уже добавлено для выбранной даты, дисциплины и преподавателя!');
                }
            }
        }
    }

    /**
     * Проверка на существование занятия
     * @param $subject_sect_studyplan_id
     * @param $studyplan_subject_id
     * @param $lesson_timestamp
     * @return bool
     */

    public static function isLessonAllExist($subject_sect_studyplan_id, $studyplan_subject_id, $lesson_timestamp)
    {
        return self::find()->where(
            ['AND',
                ['subject_sect_studyplan_id' => $subject_sect_studyplan_id],
                ['studyplan_subject_id' => $studyplan_subject_id],
                ['lesson_date' => $lesson_timestamp],
            ])->asArray()->all();
    }

//    public static function isLessonExist($subject_sect_studyplan_id, $studyplan_subject_id, $lesson_timestamp)
//    {
//        return self::find()->joinWith('lessonTest')->where(
//            ['AND',
//                ['=', 'subject_sect_studyplan_id', $subject_sect_studyplan_id],
//                ['=', 'studyplan_subject_id', $studyplan_subject_id],
//                ['=', 'lesson_date', $lesson_timestamp],
//                ['=', 'test_category', 1],
//            ])->scalar();
//    }

    public static function isLessonExist($subject_sect_studyplan_id, $studyplan_subject_id, $lesson_timestamp, $teachers_id = null)
    {
        $query = self::find()->joinWith('lessonTest')->where(
            ['AND',
                ['=', 'subject_sect_studyplan_id', $subject_sect_studyplan_id],
                ['=', 'studyplan_subject_id', $studyplan_subject_id],
                ['=', 'lesson_date', $lesson_timestamp],
                ['=', 'test_category', 1],
            ])
            ->andWhere(['teachers_id' => $teachers_id])
            ->scalar();
        if ($query) {
            return $query;
        }

        return self::find()->joinWith('lessonTest')->where(
            ['AND',
                ['=', 'subject_sect_studyplan_id', $subject_sect_studyplan_id],
                ['=', 'studyplan_subject_id', $studyplan_subject_id],
                ['=', 'lesson_date', $lesson_timestamp],
                ['=', 'test_category', 1],
            ])
            ->andWhere(['teachers_id' => NULL])
            ->scalar();
    }

    public static function isLessonCertifExist($subject_sect_studyplan_id, $studyplan_subject_id, $lesson_test_id)
    {
        return self::find()->joinWith('lessonTest')->where(
            ['AND',
                ['=', 'subject_sect_studyplan_id', $subject_sect_studyplan_id],
                ['=', 'studyplan_subject_id', $studyplan_subject_id],
                ['=', 'lesson_test_id', $lesson_test_id],
                ['!=', 'test_category', 1],
            ])->scalar();
    }

    public function checkLessonDate($attribute, $params)
    {
            $checkLesson = SubjectScheduleView::find()->where(
                ['AND',
                    ['=', 'subject_sect_studyplan_id', $this->subject_sect_studyplan_id],
                    ['=', 'studyplan_subject_id', $this->studyplan_subject_id],
                    ['=', 'week_day', Schedule::timestamp2WeekDay(strtotime($this->lesson_date))],

                ]);
            if ($checkLesson->exists() !== true) {
                $this->addError($attribute, 'Дата занятия не соответствует расписанию!');
            }
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => Yii::t('art/guide', 'ID'),
            'subject_sect_studyplan_id' => Yii::t('art/guide', 'Subject Sect'),
            'studyplan_subject_id' => Yii::t('art/guide', 'Studyplan Subject'),
            'lesson_test_id' => Yii::t('art/guide', 'Lesson Test'),
            'lesson_date' => Yii::t('art/guide', 'Lesson Date'),
            'lesson_topic' => Yii::t('art/guide', 'Lesson Topic'),
            'lesson_rem' => Yii::t('art/guide', 'Lesson Rem'),
            'created_at' => Yii::t('art', 'Created'),
            'created_by' => Yii::t('art', 'Created By'),
            'updated_at' => Yii::t('art', 'Updated'),
            'updated_by' => Yii::t('art', 'Updated By'),
            'version' => Yii::t('art', 'Version'),
        ];
    }

    public function optimisticLock()
    {
        return 'version';
    }

    /**
     * Gets query for [[LessonTest]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getLessonTest()
    {
        return $this->hasOne(LessonTest::class, ['id' => 'lesson_test_id']);
    }

    /**
     * Gets query for [[LessonProgresses]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getLessonProgresses()
    {
        return $this->hasMany(LessonProgress::class, ['lesson_items_id' => 'id']);
    }

    /**
     * Инициация списка оценок для группы или оценки для предмета ученика
     * @return array
     * @throws NotFoundHttpException
     */
    public function getLessonProgressNew()
    {
        if (!$this->subject_sect_studyplan_id && !$this->studyplan_subject_id) {
            throw new NotFoundHttpException("Отсутствует обязательный параметр studyplan_subject_id или subject_sect_studyplan_id.");
        }
        $modelsItems = [];
        $i = 0;
        if ($this->subject_sect_studyplan_id != 0) {
            $studyplanSubjectList = (new Query())->from('studyplan_subject_teachers_view')
                ->select('studyplan_subject_id')
                ->distinct()
                ->where(['=', 'subject_sect_studyplan_id', $this->subject_sect_studyplan_id])
                ->andWhere(['OR',
                    ['status' => Studyplan::STATUS_ACTIVE],
                    ['AND',
                        ['status' => Studyplan::STATUS_INACTIVE],
                        ['status_reason' => [1, 2, 4]]
                    ]
                ])
                ->andWhere(['not in', 'studyplan_subject_id', StudyplanSubjectHist::getStudyplanSubjectPass()])
                ->column();
            foreach ($studyplanSubjectList as $item => $studyplan_subject_id) {
                $m = new LessonProgress();
                $m->studyplan_subject_id = $studyplan_subject_id;
                $modelsItems[$i] = $m;
                $i++;
            }
        } else {
            $m = new LessonProgress();
            $m->studyplan_subject_id = $this->studyplan_subject_id;
            $modelsItems[] = $m;
        }
        return $modelsItems;
    }

    /**
     * Формирует список оценок для группы или оценку для предмета ученика
     * @return array|LessonProgress[]|\yii\db\ActiveRecord[]
     */
    public function getLessonProgress()
    {
        // print_r($this->subject_sect_studyplan_id);
        $modelsItems = [];
        $i = 0;
        if ($this->subject_sect_studyplan_id != 0) {
            $studyplanSubjectsPass = StudyplanSubjectHist::getStudyplanSubjectPass();
            $studyplan = [];
            $models1 = LessonItemsProgressView::find()
                ->where(['=', 'lesson_items_id', $this->id])
                ->andWhere(['=', 'subject_sect_studyplan_id', $this->subject_sect_studyplan_id])
                // ->andWhere(['status' => Studyplan::STATUS_ACTIVE])
                ->andWhere(['OR',
                    ['status' => Studyplan::STATUS_ACTIVE],
                    ['AND',
                        ['status' => Studyplan::STATUS_INACTIVE],
                        ['status_reason' => [1, 2, 4]]
                    ]
                ])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->all();
            $lessonProgressIds = ArrayHelper::getColumn($models1,'lesson_progress_id');
            $models = LessonProgress::find()->where(['id' => $lessonProgressIds])->all();
           // echo '<pre>' . print_r($m, true) . '</pre>'; die();
            foreach ($models as $item => $modelItems) {
                    $studyplan[] = $modelItems->studyplan_subject_id;
                    $modelsItems[$i] = $modelItems;
                    $i++;
            }
            $models2 = (new Query())->from('studyplan_subject_teachers_view')
                ->select('studyplan_subject_id')
                ->where(['=', 'subject_sect_studyplan_id', $this->subject_sect_studyplan_id])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                // ->andWhere(['status' => Studyplan::STATUS_ACTIVE])
                ->andWhere(['OR',
                    ['status' => Studyplan::STATUS_ACTIVE],
                    ['AND',
                        ['status' => Studyplan::STATUS_INACTIVE],
                        ['status_reason' => [1, 2, 4]]
                    ]
                ])
                ->column();
//            echo '<pre>' . print_r($models2, true) . '</pre>';die();
            foreach ($models2 as $item => $studyplan_subject_id) {
                if (!in_array($studyplan_subject_id, $studyplan)) {
                    $m_new = new LessonProgress();
                    $m_new->studyplan_subject_id = $studyplan_subject_id;
                    $m_new->lesson_items_id = $this->id;
                    $m_new->save(false);
                    $modelsItems[$i] = $m_new;
                    $i++;
                }
            }
        } else {
            $modelsItems = $this->lessonProgresses;
        }
        return $modelsItems;
    }

    /**
     * Инициация оценок для инд. занятий create/update
     * @param $teachers_id
     * @param $subject_key
     * @return array
     */
    public function getLessonProgressForTeachers($teachers_id, $subject_key)
    {
        $modelsItems = [];
        $timestamp_in = strtotime($this->lesson_date);
        $timestamp_out = $timestamp_in + 86399;
//        $plan_year = ArtHelper::getStudyYearDefault(null, $timestamp_in);
        $active = (new Query())->from('activities_schedule_studyplan_view')
            ->select('studyplan_subject_id, subject_sect_studyplan_id')
            ->distinct()
            ->where(['between', 'datetime_in', $timestamp_in, $timestamp_out])
            ->andWhere(['subject_key' => $subject_key])
            ->andWhere(['teachers_id' => $teachers_id])
            ->andWhere(['direction_id' => 1000])
            ->andWhere(['status' => 1])
            ->orderBy('subject_sect_studyplan_id')
            ->all();

        $models = (new Query())->from('lesson_items_progress_studyplan_view')
            ->where(['teachers_id' => $teachers_id])
            ->andWhere(['subject_key' => $subject_key])
            ->andWhere(['=', 'lesson_date', $timestamp_in])
            ->all();
        $models = ArrayHelper::index($models, 'studyplan_subject_id');
//        echo '<pre>' . print_r($models, true) . '</pre>';die();
        $active = ArrayHelper::index($active, null, ['subject_sect_studyplan_id']);
        foreach ($active as $subject_sect_studyplan_id => $data) {
            if ($subject_sect_studyplan_id == 0) {
                foreach ($data as $item => $dataItem) {
                    if (isset($models[$dataItem['studyplan_subject_id']])) {
                        $m = LessonProgress::find()
                                ->where(['=', 'lesson_items_id', $models[$dataItem['studyplan_subject_id']]['lesson_items_id']])
                                ->one() ?? new LessonProgress();
                        $m->lesson_items_id = $models[$dataItem['studyplan_subject_id']]['lesson_items_id'];
                        $m->studyplan_subject_id = $dataItem['studyplan_subject_id'];
                        $modelsItems[] = $m;
                    } else {
                        $m = new LessonProgress();
                        $m->studyplan_subject_id = $dataItem['studyplan_subject_id'];
                        $m->lesson_test_id = $this->lesson_test_id;
                        $modelsItems[] = $m;
                    }
//                    echo '<pre>' . print_r($modelLesson, true) . '</pre>';
                }
            }
        }
        return $modelsItems;

    }

    /**
     * Проверка всех уроков индивидуальных занятий и удаление существующих уроков
     * Остаются незаполненные для добавления оценок новым ученикам
     *
     * @param $modelsProgress
     * @param $lesson_date
     * @return mixed
     */
    public static function checkLessonsIndiv($modelsProgress, $model, $teachers_id)
    {
        $studyplanSubjectIds = ArrayHelper::getColumn($modelsProgress, 'studyplan_subject_id');
        $modelsSubjectSchedule = (new Query())->from('lesson_items_progress_studyplan_view')
            ->where(['teachers_id' => $teachers_id])
            ->andWhere(['studyplan_subject_id' => $studyplanSubjectIds])
            ->andWhere(['=', 'subject_sect_studyplan_id', 0])
            ->all();
//        $modelsSubjectSchedule = LessonItemsProgressView::find()->where(
//            ['AND',
//                ['subject_sect_studyplan_id' => 0],
//                //['NOT IN', 'test_category', [2,3]],
//                ['studyplan_subject_id' => $studyplanSubjectIds],
//                ['=', 'lesson_date', strtotime($model->lesson_date)],
//                ['=', 'teachers_id', $teachers_id],
//            ])->all();
        $modelsSubjectSchedule = ArrayHelper::index($modelsSubjectSchedule, null, ['subject_sect_studyplan_id', 'studyplan_subject_id']);
        foreach ($modelsProgress as $item => $modelProgress) {
            if (isset($modelsSubjectSchedule[0][$modelProgress->studyplan_subject_id])) {
                unset($modelsProgress[$item]);
            }
        }
        return array_values($modelsProgress);
    }

    public function beforeDelete()
    {
        $this->updated_at = time();
        $this->updated_by = Yii::$app->user->identity->getId();
        $this->save();
        return parent::beforeDelete();
    }

}
