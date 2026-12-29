<?php
namespace common\models\education;

use artsoft\Art;
use artsoft\helpers\ArtHelper;
use artsoft\helpers\RefBook;
use artsoft\helpers\Schedule;
use common\models\routine\Routine;
use common\models\studyplan\Studyplan;
use common\models\studyplan\StudyplanSubjectHist;
use common\models\teachers\Teachers;
use common\models\teachers\TeachersLoadStudyplanView;
use common\widgets\editable\Editable;
use Yii;
use yii\base\NotSupportedException;
use yii\db\Query;
use yii\helpers\ArrayHelper;
use yii\helpers\Url;

/**
 * Модель над представлением studyplan_subject_teachers_view (read-only).
 * Ветка A: строка на каждую пару (предмет, преподаватель).
 *
 * @property int $studyplan_subject_id
 * @property int $subject_sect_studyplan_id
 * @property int $subject_sect_id
 * @property int $plan_year
 * @property int $studyplan_id
 * @property int $student_id
 * @property string $student_fullname
 * @property string $student_fio
 * @property int|null $teachers_id
 * @property string $sect_name
 * @property string $subject
 * @property string|null $subject_key
 * @property int $status
 * @property int $status_reason
 * @property int $education_cat_id
 * @property bool $med_cert
 * @property bool $fin_cert
 */
class StudyplanSubjectTeachersView extends \artsoft\db\ActiveRecord
{
    public static function tableName()
    {
        return 'studyplan_subject_teachers_view';
    }

    /**
     * Ветки вьюхи маркируются нулями: (0,0) — индивидуально, реальные ID — секция.
     * teachers_id может быть NULL (LEFT JOIN) — findOne() по такой строке не сработает.
     */
    public static function primaryKey()
    {
        return ['studyplan_subject_id', 'subject_sect_studyplan_id', 'subject_sect_id', 'teachers_id'];
    }

    public function rules()
    {
        return [
            [['studyplan_subject_id', 'subject_sect_studyplan_id', 'subject_sect_id', 'plan_year', 'studyplan_id', 'student_id', 'teachers_id', 'status', 'status_reason', 'education_cat_id'], 'integer'],
            [['student_fullname', 'student_fio', 'sect_name', 'subject', 'subject_key'], 'safe'],
            [['med_cert', 'fin_cert'], 'boolean'],
        ];
    }

    public function attributeLabels()
    {
        return [
            'studyplan_subject_id' => Yii::t('art/guide', 'Subject Name'),
            'subject_sect_studyplan_id' => Yii::t('art/guide', 'Sect Name'),
            'subject_sect_id' => Yii::t('art/guide', 'Subject Sect ID'),
            'plan_year' => Yii::t('art/studyplan', 'Plan Year'),
            'studyplan_id' => Yii::t('art/guide', 'Studyplan'),
            'student_id' => Yii::t('art/student', 'Student'),
            'teachers_id' => Yii::t('art/teachers', 'Teachers'),
            'sect_name' => Yii::t('art/guide', 'Sect Name'),
            'subject' => Yii::t('art/guide', 'Subject'),
        ];
    }

    public function beforeSave($insert)
    {
        throw new NotSupportedException('Модель над представлением доступна только для чтения.');
    }

    public function beforeDelete()
    {
        throw new NotSupportedException('Удаление через представление невозможно.');
    }

    public function getStudyplan()
    {
        return $this->hasOne(Studyplan::class, ['id' => 'studyplan_id']);
    }

    public function getTeachers()
    {
        return $this->hasOne(Teachers::class, ['id' => 'teachers_id']);
    }

    public static function getDataSect($model_date, $subject_sect_id, $editTable = true, $readonly = false)
    {
        $mark_list = LessonMark::getMarkLabelForStudent([LessonMark::PRESENCE, LessonMark::MARK, LessonMark::OFFSET_NONOFFSET, LessonMark::REASON_ABSENCE]);
        $mark_list_sertif = LessonMark::getMarkLabelForStudent([LessonMark::MARK, LessonMark::OFFSET_NONOFFSET, LessonMark::REASON_ABSENCE]);
        $studyplanSubjectsPass = StudyplanSubjectHist::getStudyplanSubjectPass();

        $data = $dates = [];
        $timestamp = ArtHelper::getMonYearParams($model_date->date_in);
        $timestamp_in = $timestamp[0];
        $timestamp_out = $timestamp[1];

        $plan_year = ArtHelper::getStudyYearDefault(null, $timestamp_in);

        $attributes = ['subject_sect_studyplan_id' => Yii::t('art/guide', 'Sect Name')];
        $attributes += ['student_id' => Yii::t('art/student', 'Student')];
        $attributes += ['pa' => 'ПА'];
        $attributes += ['ia' => 'ИА'];

        if ($model_date->subject_sect_studyplan_id == '') {
            $lessonDates = [];
            $modelsProgress = [];
            $modelsMarksProtocol = [];
            $modelsMarksProtocol_2 = [];
            $modelsMarksCertif = [];
            $modelsMarks = [];
        } else {
            $lessonDates = LessonItemsProgressView::find()->select('lesson_date, test_name_short')
                ->distinct()
                ->where(['between', 'lesson_date', $timestamp_in, $timestamp_out])
                ->andWhere(['=', 'subject_sect_id', $subject_sect_id])
                ->andWhere(['=', 'subject_sect_studyplan_id', $model_date->subject_sect_studyplan_id])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->orderBy('lesson_date')
                ->asArray()->all();

            $modelsProgress = self::find()
                ->select(['subject_sect_id', 'subject_sect_studyplan_id', 'sect_name', 'studyplan_subject_id', 'studyplan_id', 'student_id', 'student_fullname', 'teachers_id'])
                ->distinct()
                ->where(['subject_sect_studyplan_id' => $model_date->subject_sect_studyplan_id])
                ->andWhere(['OR',
                    ['status' => Studyplan::STATUS_ACTIVE],
                    ['AND',
                        ['status' => Studyplan::STATUS_INACTIVE],
                        ['status_reason' => [1, 2, 4]]
                    ]
                ])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->orderBy('sect_name')->all();

            $studyplanSubjectIds = ArrayHelper::getColumn($modelsProgress, 'studyplan_subject_id');

            $modelsMarks = ArrayHelper::index(LessonItemsProgressView::find()
                ->where(['between', 'lesson_date', $timestamp_in, $timestamp_out])
                ->andWhere(['subject_sect_id' => $subject_sect_id])
                ->andWhere(['=', 'subject_sect_studyplan_id', $model_date->subject_sect_studyplan_id])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->andWhere(['=', 'test_category', 1])
                ->all(), null, 'studyplan_subject_id');

            $modelsMarksProtocol = ArrayHelper::index((new Query())->from('schoolplan_protocol_items_view')
                ->select(['mark_label', 'studyplan_subject_id'])
                ->where(['studyplan_subject_id' => $studyplanSubjectIds])
                ->andWhere(['plan_year' => $plan_year])
                ->andWhere(['med_cert' => true])
                ->andWhere(['IS NOT', 'lesson_mark_id', NULL])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->all(), 'studyplan_subject_id');

            $modelsMarksCertif = ArrayHelper::index(AttestationItems::find()
                ->joinWith('lessonMark')
                ->select('attestation_items.id, attestation_items.plan_year, attestation_items.lesson_mark_id, attestation_items.studyplan_subject_id, guide_lesson_mark.mark_label')
                ->where(['plan_year' => $plan_year])
                ->andWhere(['studyplan_subject_id' => $studyplanSubjectIds])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->all(), 'studyplan_subject_id');

            $modelsMarksProtocol_2 = ArrayHelper::index((new Query())->from('schoolplan_protocol_items_view')
                ->select(['mark_label', 'studyplan_subject_id'])
                ->where(['studyplan_subject_id' => $studyplanSubjectIds])
                ->andWhere(['plan_year' => $plan_year])
                ->andWhere(['fin_cert' => true])
                ->andWhere(['IS NOT', 'lesson_mark_id', NULL])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->all(), 'studyplan_subject_id');
        }

        // echo '<pre>' . print_r($modelsMarks, true) . '</pre>'; die();
        foreach ($lessonDates as $id => $lessonDate) {
            $date = Yii::$app->formatter->asDate($lessonDate['lesson_date'], 'php:d.m.Y');
            $label = Yii::$app->formatter->asDate($lessonDate['lesson_date'], 'php:d') . ' ' . $lessonDate['test_name_short'];
            $attributes += [$date => $label];
            $dates[] = $date;
        }

        foreach ($modelsProgress as $item => $modelProgress) {
            $data[$item]['lesson_timestamp'] = $lessonDates;
            $data[$item]['subject_sect_id'] = $modelProgress->subject_sect_id;
            $data[$item]['subject_sect_studyplan_id'] = $modelProgress->subject_sect_studyplan_id;
            $data[$item]['sect_name'] = $modelProgress->sect_name;
            $data[$item]['studyplan_subject_id'] = $modelProgress->studyplan_subject_id;
            $data[$item]['studyplan_id'] = $modelProgress->studyplan_id;
            $data[$item]['student_id'] = $modelProgress->student_id;
            $data[$item]['student_fio'] = $modelProgress->student_fullname;
            $data[$item]['teachers_id'] = $modelProgress->teachers_id;

            $user_id = RefBook::find('teachers_users')->getValue($modelProgress->teachers_id);

            if (isset($modelsMarks[$modelProgress->studyplan_subject_id])) {
                foreach ($modelsMarks[$modelProgress->studyplan_subject_id] as $id => $mark) {
                    $isDisorder = Routine::isDisorder($mark->lesson_date, $user_id);
                    $date_label = Yii::$app->formatter->asDate($mark->lesson_date, 'php:d.m.Y');
                    if($readonly) {
                        $data[$item][$date_label] = self::getEditableForm($mark_list, $mark);
                    } else {
                        $data[$item][$date_label] = $mark['mark_label'] . ($mark['mark_label'] ? '<span style="font-size: 6pt;">' . $mark['test_name_short'] . '</span>' : '');
                    }
                    if ($isDisorder) {
                        $data[$item][$date_label] = 'б/л';
                    }
                }
            }
            if (isset($modelsMarksProtocol[$modelProgress->studyplan_subject_id])) {
                $mark_label = $modelsMarksProtocol[$modelProgress->studyplan_subject_id]['mark_label'];
                $data[$item]['pa'] = '<span title="Оценка выставлена через протокол" style="color: #F23600;">' . $mark_label . '</span>';
            } elseif (isset($modelsMarksCertif[$modelProgress->studyplan_subject_id])) {
                $mark = $modelsMarksCertif[$modelProgress->studyplan_subject_id];
                $data[$item]['pa'] = $editTable ? self::getEditableFormAttestation($mark_list_sertif, $mark) : $mark->mark_label;
            }

            if (isset($modelsMarksProtocol_2[$modelProgress->studyplan_subject_id])) {
                $mark_label = $modelsMarksProtocol_2[$modelProgress->studyplan_subject_id]['mark_label'];
                $data[$item]['ia'] = '<span title="Оценка выставлена через протокол" style="color: #468847;">' . $mark_label . '</span>';
            }
        }

        // echo '<pre>' . print_r($data, true) . '</pre>';
        return ['data' => $data, 'lessonDates' => $dates, 'attributes' => $attributes];
    }

    public static function getDataStudyplan($model_date, $studyplan_id, $readonly = false)
    {
        $mark_list = LessonMark::getMarkLabelForStudent([LessonMark::PRESENCE, LessonMark::MARK, LessonMark::OFFSET_NONOFFSET, LessonMark::REASON_ABSENCE]);
        $mark_list_sertif = LessonMark::getMarkLabelForStudent([LessonMark::MARK, LessonMark::OFFSET_NONOFFSET, LessonMark::REASON_ABSENCE]);

        $timestamp = ArtHelper::getMonYearParamsFromArray([$model_date->date_in, $model_date->date_out]);
        $timestamp_in = $timestamp[0];
        $timestamp_out = $timestamp[1];
        $plan_year = ArtHelper::getStudyYearDefault(null, $timestamp_in);

        $lessonDates = LessonItemsProgressView::find()->select('lesson_date')->distinct()
            ->where(['between', 'lesson_date', $timestamp_in, $timestamp_out])
            ->andWhere(['=', 'studyplan_id', $studyplan_id])
            ->andWhere(['=', 'test_category', 1])
            ->orderBy('lesson_date')
            ->asArray()->all();

        $modelsProgress = TeachersLoadStudyplanView::find()
            ->select(['studyplan_id','plan_year','studyplan_subject_id','subject_sect_studyplan_id','sect_name','subject','teachers_id'])
            ->where(['direction_id' => 1000])
            ->andWhere(['=', 'plan_year', $plan_year])
            ->andWhere(['studyplan_id' => $studyplan_id]);
        $lessonItems = LessonItemsProgressView::find() // Берем дисциплины из оценок, если был заменен преподаватель и прочее
        ->select(['studyplan_id','plan_year','studyplan_subject_id','subject_sect_studyplan_id','sect_name','subject','teachers_id'])
            ->where(['between', 'lesson_date', $timestamp_in, $timestamp_out])
            ->andWhere(['studyplan_id' => $studyplan_id]);

        $modelsProgress = $modelsProgress->union($lessonItems)
            ->distinct()
            ->asArray()
            ->all();
        // echo '<pre>' . print_r($modelsProgress, true) . '</pre>'; die();
        $studyplanSubjectIds = ArrayHelper::getColumn($modelsProgress, 'studyplan_subject_id');

        $modelsMarks = (new Query())->from('lesson_items_progress_view')
            ->where(['between', 'lesson_date', $timestamp_in, $timestamp_out])
            ->andWhere(['studyplan_id' => $studyplan_id])
            ->andWhere(['=', 'test_category', 1])
            ->orderBy('lesson_date')->all();

        // echo '<pre>' . print_r($modelsProgress, true) . '</pre>';
//         echo '<pre>' . print_r($lessonItems, true) . '</pre>'; die();
        $modelsMarks = ArrayHelper::index($modelsMarks, null, ['teachers_id', 'studyplan_subject_id']);

        $modelsMarksCertif = ArrayHelper::index(AttestationItems::find()
            ->joinWith('lessonMark')
            ->select('attestation_items.id, attestation_items.plan_year, attestation_items.teachers_id, attestation_items.lesson_mark_id, attestation_items.studyplan_subject_id, guide_lesson_mark.mark_label as mark_label')
            ->where(['plan_year' => $plan_year])
            ->andWhere(['vid_cert' => 2])
            ->andWhere(['studyplan_subject_id' => $studyplanSubjectIds])
            ->all(), 'studyplan_subject_id', ['teachers_id']);

        $modelsMarksProtocol = ArrayHelper::index((new Query())->from('schoolplan_protocol_items_view')
            ->select(['teachers_id', 'mark_label', 'studyplan_subject_id'])
            ->where(['studyplan_subject_id' => $studyplanSubjectIds])
            ->andWhere(['plan_year' => $plan_year])
            ->andWhere(['med_cert' => true])
            ->andWhere(['IS NOT', 'lesson_mark_id', NULL])
            ->all(), 'studyplan_subject_id', ['teachers_id']);

        $modelsMarksProtocol_2 = ArrayHelper::index((new Query())->from('schoolplan_protocol_items_view')
            ->select(['teachers_id', 'mark_label', 'studyplan_subject_id'])
            ->where(['studyplan_subject_id' => $studyplanSubjectIds])
            ->andWhere(['plan_year' => $plan_year])
            ->andWhere(['fin_cert' => true])
            ->andWhere(['IS NOT', 'lesson_mark_id', NULL])
            ->all(), 'studyplan_subject_id', ['teachers_id']);

        $modelsMarksCertif_2 = ArrayHelper::index(AttestationItems::find()
            ->joinWith('lessonMark')
            ->select('attestation_items.id, attestation_items.plan_year, attestation_items.teachers_id, attestation_items.lesson_mark_id, attestation_items.studyplan_subject_id, guide_lesson_mark.mark_label as mark_label')
            ->where(['plan_year' => $plan_year])
            ->andWhere(['vid_cert' => 1])
            ->andWhere(['studyplan_subject_id' => $studyplanSubjectIds])
            ->all(), 'studyplan_subject_id', ['teachers_id']);

//        echo '<pre>' . print_r($modelsMarksCertif, true) . '</pre>';        die();
        $attributes = ['studyplan_subject_id' => Yii::t('art/guide', 'Subject Name')];
        $attributes += ['subject_vid_id' => Yii::t('art/guide', 'Subject Vid')];
        $attributes += ['subject_sect_studyplan_id' => Yii::t('art/guide', 'Sect Name')];
        $attributes += ['teachers_id' => Yii::t('art/teachers', 'Teachers')];
        $attributes += ['pa' => 'ПА'];
        $attributes += ['ia' => 'ИА'];

        $dates = $columns = [];
        foreach ($lessonDates as $id => $lessonDate) {
            $date = Yii::$app->formatter->asDate($lessonDate['lesson_date'], 'php:d.m.Y');
            $label = Yii::$app->formatter->asDate($lessonDate['lesson_date'], 'php:d');
            $my = ArtHelper::getMonthsNominativeList()[date('n', $lessonDate['lesson_date'])] . ' ' . date('Y', $lessonDate['lesson_date']);
            $columns[$my] = isset($columns[$my]) ? $columns[$my] + 1 : 1;
            $attributes += [$date => $label];
            $dates[] = $date;
        }


        $data = [];
        foreach ($modelsProgress as $item => $modelProgress) {
            $data[$item]['lesson_timestamp'] = $lessonDates;
            $data[$item]['studyplan_id'] = $modelProgress['studyplan_id'];
            $data[$item]['plan_year'] = $modelProgress['plan_year'];
            $data[$item]['studyplan_subject_id'] = $modelProgress['studyplan_subject_id'];
            $data[$item]['subject_sect_studyplan_id'] = $modelProgress['subject_sect_studyplan_id'];
            $data[$item]['sect_name'] = $modelProgress['sect_name'];
            $data[$item]['subject'] = $modelProgress['subject'];
            $data[$item]['teachers_id'] = $modelProgress['teachers_id'];

            $user_id = RefBook::find('teachers_users')->getValue($modelProgress['teachers_id']);

            if (isset($modelsMarks[$modelProgress['teachers_id']][$modelProgress['studyplan_subject_id']])) {
                foreach ($modelsMarks[$modelProgress['teachers_id']][$modelProgress['studyplan_subject_id']] as $id => $mark) {
                    $isDisorder = Routine::isDisorder($mark['lesson_date'], $user_id);
//                    echo '<pre>' . print_r($mark, true) . '</pre>';
                    $date_label = Yii::$app->formatter->asDate($mark['lesson_date'], 'php:d.m.Y');
                    if (\artsoft\Art::isFrontend()) {
                        $helpIcon = \artsoft\helpers\Html::beginTag('span', [
                            'title' => $mark['lesson_topic'] ? $mark['lesson_topic'] . ' ' . $mark['lesson_rem'] : "Задание не определено.",
                            'data-content' => $mark['lesson_topic'] . ' ' . $mark['lesson_rem'],
                            'data-html' => 'true',
                            'role' => 'button',
                            'style' => 'margin-bottom: 5px; padding: 0 5px;',
                            'class' => 'btn btn-sm role-help-btn',
                        ]);
                        $helpIcon .= $mark['mark_label'] . ($mark['mark_label'] ? '<span style="font-size: 6pt;">' . $mark['test_name_short'] . '</span>' : '');
                        $helpIcon .= \artsoft\helpers\Html::endTag('span');
                        $data[$item][$date_label] = $helpIcon;
                    } else {
                        if($readonly) {
                            $data[$item][$date_label] = self::getEditableForm($mark_list, $mark) . ($mark['mark_label'] ? '<span style="font-size: 6pt;">' . $mark['test_name_short'] . '</span>' : '');
                        } else {
                            $data[$item][$date_label] = $mark['mark_label'] . ($mark['mark_label'] ? '<span style="font-size: 6pt;">' . $mark['test_name_short'] . '</span>' : '');
                        }
                        if ($isDisorder) {
                            $data[$item][$date_label] = 'б/л';
                        }
                        // $data[$item][$date_label] = !$readonly ? self::getEditableForm($mark_list, $mark) . ($mark['mark_label'] ? '<span style="font-size: 6pt;">' . $mark['test_name_short'] . '</span>' : '') : $mark->mark_label . ($mark->mark_label ? '<span style="font-size: 6pt;">' . $mark->test_name_short . '</span>' : '');
                    }
                }
            }
            if (isset($modelsMarksProtocol[$modelProgress['teachers_id']][$modelProgress['studyplan_subject_id']])) {
                $mark_label = $modelsMarksProtocol[$modelProgress['teachers_id']][$modelProgress['studyplan_subject_id']]['mark_label'];
                $data[$item]['pa'] = '<span title="Оценка выставлена через протокол" style="color: #F23600;">' . $mark_label . '</span>';
            } elseif (isset($modelsMarksCertif[$modelProgress['teachers_id']][$modelProgress['studyplan_subject_id']])) {
                $mark = $modelsMarksCertif[$modelProgress['teachers_id']][$modelProgress['studyplan_subject_id']];
                $data[$item]['pa'] = !$readonly ? self::getEditableFormAttestation($mark_list_sertif, $mark) : ($mark->lessonMark->mark_label ?? '');
            } elseif (isset($modelsMarksCertif[''][$modelProgress['studyplan_subject_id']])) {
                $mark = $modelsMarksCertif[''][$modelProgress['studyplan_subject_id']];
                $data[$item]['pa'] = !$readonly ? self::getEditableFormAttestation($mark_list_sertif, $mark) : ($mark->lessonMark->mark_label ?? '');
            }

            if (isset($modelsMarksProtocol_2[$modelProgress['teachers_id']][$modelProgress['studyplan_subject_id']])) {
                $mark_label = $modelsMarksProtocol_2[$modelProgress['teachers_id']][$modelProgress['studyplan_subject_id']]['mark_label'];
                $data[$item]['ia'] = '<span title="Оценка выставлена через протокол" style="color: #468847;">' . $mark_label . '</span>';
            }elseif (isset($modelsMarksCertif_2[$modelProgress['teachers_id']][$modelProgress['studyplan_subject_id']])) {
                $mark = $modelsMarksCertif_2[$modelProgress['teachers_id']][$modelProgress['studyplan_subject_id']];
                $data[$item]['ia'] = !$readonly ? self::getEditableFormAttestation($mark_list_sertif, $mark) : ($mark->lessonMark->mark_label ?? '');
            } elseif (isset($modelsMarksCertif_2[''][$modelProgress['studyplan_subject_id']])) {
                $mark = $modelsMarksCertif_2[''][$modelProgress['studyplan_subject_id']];
                $data[$item]['ia'] = !$readonly ? self::getEditableFormAttestation($mark_list_sertif, $mark) : ($mark->lessonMark->mark_label ?? '');
            }

        }
        // echo '<pre>' . print_r($data, true) . '</pre>'; die();
        return ['data' => $data, 'lessonDates' => $dates, 'attributes' => $attributes, 'columns' => $columns];
    }

    public static function getDataTeachers($model_date, $teachers_id, $plan_year, $editTable = true, $history = false)
    {
        $mark_list = LessonMark::getMarkLabelForStudent([LessonMark::PRESENCE, LessonMark::MARK, LessonMark::OFFSET_NONOFFSET, LessonMark::REASON_ABSENCE]);
        $mark_list_sertif = LessonMark::getMarkLabelForStudent([LessonMark::MARK, LessonMark::OFFSET_NONOFFSET, LessonMark::REASON_ABSENCE]);
        $studyplanSubjectsPass = StudyplanSubjectHist::getStudyplanSubjectPass();
        $data = $dates = $modelsProgress = [];
        $columns = [];
        $timestamp = ArtHelper::getMonYearParamsFromArray([$model_date->date_in, $model_date->date_out]);
        $timestamp_in = $timestamp[0];
        $timestamp_out = $timestamp[1];

        $attributes = ['studyplan_subject_id' => 'Название предмета'];
        $attributes += ['subject_sect_studyplan_id' => 'Название группы'];
        $attributes += ['student_id' => 'Ученик'];
        $attributes += ['pa' => 'ПА'];
        $attributes += ['ia' => 'ИА'];
        $dates_load_total = 0;
        $disorder_data = [];
        if ($model_date->subject_sect_studyplan_id != null) {
            $lessonDates = LessonItemsProgressView::find()->select('lesson_date, test_name_short')->distinct()
                ->where(['between', 'lesson_date', $timestamp_in, $timestamp_out])
                ->andWhere(['teachers_id' => $teachers_id])
                ->andWhere(['=', 'subject_sect_studyplan_id', $model_date->subject_sect_studyplan_id])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->orderBy('lesson_date')
                ->asArray()->all();

            $modelsProgress = self::find()
                ->select(['subject_sect_studyplan_id','studyplan_subject_id','plan_year','studyplan_id','student_id','sect_name','student_fullname','subject'])
                ->distinct()
                ->where(['teachers_id' => $teachers_id])
                ->andWhere(['=', 'subject_sect_studyplan_id', $model_date->subject_sect_studyplan_id])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass]);
            if (!$history) {
                $modelsProgress = $modelsProgress->andWhere(['OR',
                    ['status' => Studyplan::STATUS_ACTIVE],
                    ['AND',
                        ['status' => Studyplan::STATUS_INACTIVE],
                        ['status_reason' => [1, 2, 4]]
                    ]
                ]);
            }
            $modelsProgress = $modelsProgress->andWhere(['plan_year' => $plan_year])
                ->all();
            $studyplanSubjectIds = ArrayHelper::getColumn($modelsProgress, 'studyplan_subject_id');

            $modelsMarksQuery = LessonItemsProgressView::find()
                ->where(['between', 'lesson_date', $timestamp_in, $timestamp_out])
                ->andWhere(['subject_sect_studyplan_id' => $model_date->subject_sect_studyplan_id])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->andWhere(['=', 'test_category', 1])
                ->all();
            $modelsMarks = ArrayHelper::index($modelsMarksQuery, null, ['studyplan_subject_id']);

            $modelsMarksProtocol = ArrayHelper::index((new Query())->from('schoolplan_protocol_items_view')
                ->select(['mark_label', 'studyplan_subject_id'])
                ->where(['studyplan_subject_id' => $studyplanSubjectIds])
                ->andWhere(['plan_year' => $plan_year])
                ->andWhere(['med_cert' => true])
                ->andWhere(['IS NOT', 'lesson_mark_id', NULL])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->all(), 'studyplan_subject_id');

            $modelsMarksCertif = ArrayHelper::index(AttestationItems::find()
                ->where(['plan_year' => $plan_year])
                ->andWhere(['vid_cert' => 2])
                ->andWhere(['studyplan_subject_id' => $studyplanSubjectIds])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->all(), 'studyplan_subject_id');

            $modelsMarksProtocol_2 = ArrayHelper::index((new Query())->from('schoolplan_protocol_items_view')
                ->select(['mark_label', 'studyplan_subject_id'])
                ->where(['studyplan_subject_id' => $studyplanSubjectIds])
                ->andWhere(['plan_year' => $plan_year])
                ->andWhere(['fin_cert' => true])
                ->andWhere(['IS NOT', 'lesson_mark_id', NULL])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->all(), 'studyplan_subject_id');

            $modelsMarksCertif_2 = ArrayHelper::index(AttestationItems::find()
                ->where(['plan_year' => $plan_year])
                ->andWhere(['vid_cert' => 1])
                ->andWhere(['studyplan_subject_id' => $studyplanSubjectIds])
                ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                ->all(), 'studyplan_subject_id');

            $user_id = RefBook::find('teachers_users')->getValue($teachers_id);

            if (Art::isBackend()) {
                $modelsMarksLoadQuery = LessonItemsProgressView::find()
                    ->where(['between', 'lesson_date', $timestamp_in, $timestamp_out])
                    ->andWhere(['subject_sect_studyplan_id' => $model_date->subject_sect_studyplan_id])
                    ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass])
                    ->andWhere(['=', 'test_category', 1])
                    ->andWhere(['IS NOT', 'lesson_mark_id', NULL])
                    ->all();
                $modelsMarksLoad = ArrayHelper::index($modelsMarksLoadQuery, 'lesson_date');
            }
            foreach ($lessonDates as $id => $lessonDate) {
                $dates_load = 0;
                $isDisorder = Routine::isDisorder($lessonDate['lesson_date'], $user_id);
                $disorder_data[$lessonDate['lesson_date']] = $isDisorder;
                $date = Yii::$app->formatter->asDate($lessonDate['lesson_date'], 'php:d.m.Y');
                $label = Yii::$app->formatter->asDate($lessonDate['lesson_date'], 'php:d') . ' ' . $lessonDate['test_name_short'];
                $my = ArtHelper::getMonthsNominativeList()[date('n', $lessonDate['lesson_date'])] . ' ' . date('Y', $lessonDate['lesson_date']);
                $columns[$my] = isset($columns[$my]) ? $columns[$my] + 1 : 1;
                $attributes += [$date => $label];
                if (Art::isBackend()) {
                    if (isset($modelsMarksLoad[$lessonDate['lesson_date']])) {
                        $dates_load = $modelsMarksLoad[$lessonDate['lesson_date']]['lesson_mark_id']  ? Schedule::astr2academ($modelsMarksLoad[$lessonDate['lesson_date']]['time_out'] - $modelsMarksLoad[$lessonDate['lesson_date']]['time_in']) : 0;
                        $dates_load_total += $dates_load;
                    }
                }
                $dates[] = ['date' => $date, 'dates_load' => $dates_load, 'isDisorder' => $isDisorder];
            }
        }
        foreach ($modelsProgress as $item => $modelProgress) {
            $data[$item]['lesson_timestamp'] = $lessonDates;
            $data[$item]['subject_sect_studyplan_id'] = $modelProgress['subject_sect_studyplan_id'];
            $data[$item]['studyplan_subject_id'] = $modelProgress['studyplan_subject_id'];
            $data[$item]['plan_year'] = $modelProgress['plan_year'];
            $data[$item]['teachers_id'] = $teachers_id;
            $data[$item]['studyplan_id'] = $modelProgress['studyplan_id'];
            $data[$item]['student_id'] = $modelProgress['student_id'];
            $data[$item]['sect_name'] = $modelProgress['sect_name'];
            $data[$item]['student_fio'] = $modelProgress['student_fullname'];
            $data[$item]['subject'] = $modelProgress['subject'];
//            $data[$item]['timestamp_in'] = $timestamp_in;

            if (isset($modelsMarks[$modelProgress['studyplan_subject_id']])) {
                foreach ($modelsMarks[$modelProgress['studyplan_subject_id']] as $id => $mark) {
                    $date_label = Yii::$app->formatter->asDate($mark->lesson_date, 'php:d.m.Y');

                    if ($editTable) {
                        $data[$item][$date_label] = self::getEditableForm($mark_list, $mark, $teachers_id);
                    } else {
                        $data[$item][$date_label] = $mark->mark_label ?? '';
                    }
                    if ($disorder_data[$mark->lesson_date]) {
                        $data[$item][$date_label] = 'б/л';
                    }
                }
            }
            if (isset($modelsMarksProtocol[$modelProgress['studyplan_subject_id']])) {
                $mark_label = $modelsMarksProtocol[$modelProgress['studyplan_subject_id']]['mark_label'];
                $data[$item]['pa'] = '<span title="Оценка выставлена через протокол" style="color: #F23600;">' . $mark_label . '</span>';
            } elseif (isset($modelsMarksCertif[$modelProgress['studyplan_subject_id']])) {
                $mark = $modelsMarksCertif[$modelProgress['studyplan_subject_id']];
                //  echo '<pre>' . print_r($mark, true) . '</pre>'; die();
                $data[$item]['pa'] = $editTable ? self::getEditableFormAttestation($mark_list_sertif, $mark) : ($mark->lessonMark ? $mark->lessonMark->mark_label : '');
            }

            if (isset($modelsMarksProtocol_2[$modelProgress['studyplan_subject_id']])) {
                $mark_label = $modelsMarksProtocol_2[$modelProgress['studyplan_subject_id']]['mark_label'];
                $data[$item]['ia'] = '<span title="Оценка выставлена через протокол" style="color: #468847;">' . $mark_label . '</span>';
            } elseif (isset($modelsMarksCertif_2[$modelProgress['studyplan_subject_id']])) {
                $mark = $modelsMarksCertif_2[$modelProgress['studyplan_subject_id']];
                $data[$item]['ia'] = $editTable ? self::getEditableFormAttestation($mark_list_sertif, $mark) : ($mark->lessonMark ? $mark->lessonMark->mark_label : '');
            }
        }

        return ['data' => $data, 'lessonDates' => $dates, 'attributes' => $attributes, 'dates_load_total' => $dates_load_total, 'columns' => $columns];
    }

    public static function getSectListForTeachersQuery($teachers_id, $plan_year)
    {
        return self::find()
            ->select('subject_sect_studyplan_id, sect_name, subject')
            ->distinct()
            ->where(['!=', 'subject_sect_studyplan_id', 0])
            ->andWhere(['plan_year' => $plan_year])
            ->andWhere(['teachers_id' => $teachers_id])
            ->orderBy('sect_name');

    }

    public static function getSectListForTeachers($teachers_id, $plan_year)
    {
        return ArrayHelper::map(self::getSectListForTeachersQuery($teachers_id, $plan_year)->all(), 'subject_sect_studyplan_id', 'sect_name', 'subject');
    }

    public static function getSecListForTeachersDefault($teachers_id, $plan_year)
    {
        $model = self::getSectListForTeachersQuery($teachers_id, $plan_year)->one();
        return $model->subject_sect_studyplan_id ?? null;
    }

    public static function getDataIndivTeachers($model_date, $teachers_id, $plan_year, $editTable = true, $history = false)
    {
        $mark_list = LessonMark::getMarkLabelForStudent([LessonMark::PRESENCE, LessonMark::MARK, LessonMark::OFFSET_NONOFFSET, LessonMark::REASON_ABSENCE]);
        $mark_list_sertif = LessonMark::getMarkLabelForStudent([LessonMark::MARK]);
        $studyplanSubjectsPass = StudyplanSubjectHist::getStudyplanSubjectPass();

        $data = $dates = $dates_load = $certif = [];
        $columns = [];
        $timestamp = ArtHelper::getMonYearParamsFromArray([$model_date->date_in, $model_date->date_out]);
        $timestamp_in = $timestamp[0];
        $timestamp_out = $timestamp[1];

        $attributes = ['studyplan_subject_id' => 'Название предмета'];
        $attributes += ['subject_sect_studyplan_id' => 'Название группы'];
        $attributes += ['student_id' => 'Ученик'];
        $attributes += ['subject_load' => 'Кол-во час.'];

        $modelsProgress = self::find()
            ->select(['subject_sect_studyplan_id', 'studyplan_subject_id', 'studyplan_id', 'student_id', 'sect_name', 'student_fullname', 'subject_key', 'subject'])
            ->distinct()
            ->where(['teachers_id' => $teachers_id])
            ->andWhere(['=', 'subject_key', $model_date->subject_key])
            ->andWhere(['not in', 'studyplan_subject_id', $studyplanSubjectsPass]);

        if (!$history) {
            $modelsProgress = $modelsProgress->andWhere(['OR',
                ['status' => Studyplan::STATUS_ACTIVE],
                ['AND',
                    ['status' => Studyplan::STATUS_INACTIVE],
                    ['status_reason' => [1, 2, 4]]
                ]
            ]);
        }
        $modelsProgress = $modelsProgress->andWhere(['plan_year' => $plan_year]);

        $lessonItems = LessonItemsProgressView::find() // Берем дисциплины из оценок, если был заменен преподаватель и прочее
        ->select(['subject_sect_studyplan_id', 'studyplan_subject_id', 'studyplan_id', 'student_id', 'sect_name', 'student_fullname', 'subject_key', 'subject'])
            ->where(['between', 'lesson_date', $timestamp_in, $timestamp_out])
            ->andWhere(['teachers_id' => $teachers_id])
            ->andWhere(['=', 'subject_key', $model_date->subject_key])
            ->andWhere(['subject_sect_studyplan_id' => 0])
            ->asArray();
        $modelsProgress = $modelsProgress->union($lessonItems)
            ->distinct()
            ->all();
//         echo '<pre>' . print_r($modelsProgress, true) . '</pre>'; die();
        // echo '<pre>' . print_r($modelsProgress, true) . '</pre>'; die();
        $studyplanSubjectIds = ArrayHelper::getColumn($modelsProgress, 'studyplan_subject_id');
        $dates_load_total = 0;

        $modelsMarks = (new Query())->from('lesson_items_progress_view')
            ->where(['between', 'lesson_date', $timestamp_in, $timestamp_out])
            ->andWhere(['studyplan_subject_id' => $studyplanSubjectIds])
            ->andWhere(['teachers_id' => $teachers_id])
            ->andWhere(['subject_sect_studyplan_id' => 0])
            ->orderBy('lesson_date')->all();

//        echo '<pre>' . print_r($modelsMarks, true) . '</pre>'; die();
        $lessonDates = array_values(array_unique(ArrayHelper::getColumn($modelsMarks, 'lesson_date')));
        $disorder_data = [];
        $user_id = RefBook::find('teachers_users')->getValue($teachers_id);
        // echo '<pre>' . print_r($modelsMarksSubjectLoad, true) . '</pre>'; die();
        foreach ($lessonDates as $id => $lessonDate) {
            $isDisorder = Routine::isDisorder($lessonDate, $user_id);
            $disorder_data[$lessonDate] = $isDisorder;
            $dates_load = 0;
            $date = Yii::$app->formatter->asDate($lessonDate, 'php:d.m.Y');
            $label = Yii::$app->formatter->asDate($lessonDate, 'php:d');
            $my = ArtHelper::getMonthsNominativeList()[date('n', $lessonDate)] . ' ' . date('Y', $lessonDate);
            $columns[$my] = isset($columns[$my]) ? $columns[$my] + 1 : 1;
            $attributes += [$date => $label];
            if (Art::isBackend()) {
                // Убираем дубли индексом - остаются последние записи
                $modelsMarksLoad = ArrayHelper::index($modelsMarks, 'studyplan_subject_id', ['lesson_date']);
                $modelsMarksSubjectLoad = ArrayHelper::index($modelsMarks, 'lesson_date', ['studyplan_subject_id']);
                if (isset($modelsMarksLoad[$lessonDate])) {
                    foreach ($modelsMarksLoad[$lessonDate] as $index => $m) {
                        $dates_load += $m['lesson_mark_id'] ? Schedule::astr2academ($m['time_out'] - $m['time_in']) : 0;
                    }
                    $dates_load_total += $dates_load;
                }
            }
            $dates[] = ['date' => $date, 'dates_load' => $dates_load, 'isDisorder' => $isDisorder];
        }
        $attributes += ['pa' => 'ПА'];
        $attributes += ['ia' => 'ИА'];
        // Убираем дубли индексом - остаются последние записи
        $modelsMarks = ArrayHelper::index($modelsMarks, 'lesson_date', ['subject_sect_studyplan_id', 'studyplan_subject_id']);
        //echo '<pre>' . print_r($modelsMarks, true) . '</pre>'; die();

        $modelsMarksProtocol = ArrayHelper::index((new Query())->from('schoolplan_protocol_items_view')
            ->select(['teachers_id', 'mark_label', 'studyplan_subject_id'])
            ->where(['studyplan_subject_id' => $studyplanSubjectIds])
            ->andWhere(['plan_year' => $plan_year])
            ->andWhere(['teachers_id' => $teachers_id])
            ->andWhere(['med_cert' => true])
            ->andWhere(['IS NOT', 'lesson_mark_id', NULL])
            ->all(), 'studyplan_subject_id');

        $modelsMarksCertif = ArrayHelper::index(AttestationItems::find()
            ->joinWith('lessonMark')
            ->select('attestation_items.id, attestation_items.plan_year, attestation_items.lesson_mark_id, attestation_items.studyplan_subject_id, guide_lesson_mark.mark_label')
            ->where(['plan_year' => $plan_year])
            ->andWhere(['studyplan_subject_id' => $studyplanSubjectIds])
            ->andWhere(['vid_cert' => 2])
            ->andWhere(new \yii\db\Expression("CASE
                        WHEN attestation_items.teachers_id IS NOT NULL THEN attestation_items.teachers_id = :teachers_id
                        ELSE true END", [':teachers_id' => $teachers_id]))
            ->all(), 'studyplan_subject_id');

        $modelsMarksProtocol_2 = ArrayHelper::index((new Query())->from('schoolplan_protocol_items_view')
            ->select(['teachers_id', 'mark_label', 'studyplan_subject_id'])
            ->where(['studyplan_subject_id' => $studyplanSubjectIds])
            ->andWhere(['plan_year' => $plan_year])
            ->andWhere(['teachers_id' => $teachers_id])
            ->andWhere(['fin_cert' => true])
            ->andWhere(['IS NOT', 'lesson_mark_id', NULL])
            ->all(), 'studyplan_subject_id');

        $modelsMarksCertif_2 = ArrayHelper::index(AttestationItems::find()
            ->joinWith('lessonMark')
            ->select('attestation_items.id, attestation_items.plan_year, attestation_items.lesson_mark_id, attestation_items.studyplan_subject_id, guide_lesson_mark.mark_label')
            ->where(['plan_year' => $plan_year])
            ->andWhere(['studyplan_subject_id' => $studyplanSubjectIds])
            ->andWhere(['vid_cert' => 1])
            ->andWhere(new \yii\db\Expression("CASE
                        WHEN attestation_items.teachers_id IS NOT NULL THEN attestation_items.teachers_id = :teachers_id
                        ELSE true END", [':teachers_id' => $teachers_id]))
            ->all(), 'studyplan_subject_id');
        foreach ($modelsProgress as $item => $modelProgress) {
            $dates_subject_load = null;
            if (Art::isBackend()) {
                if (isset($modelsMarksSubjectLoad[$modelProgress['studyplan_subject_id']])) {
                    foreach ($modelsMarksSubjectLoad[$modelProgress['studyplan_subject_id']] as $index => $m) {
                        $dates_subject_load += $m['lesson_mark_id'] ? Schedule::astr2academ($m['time_out'] - $m['time_in']) : 0;
                    }
                }
            }
            $data[$item]['lesson_timestamp'] = $lessonDates;
            $data[$item]['subject_sect_studyplan_id'] = $modelProgress['subject_sect_studyplan_id'];
            $data[$item]['studyplan_subject_id'] = $modelProgress['studyplan_subject_id'];
            $data[$item]['plan_year'] = $plan_year;
            $data[$item]['teachers_id'] = $teachers_id;
            $data[$item]['studyplan_id'] = $modelProgress['studyplan_id'];
            $data[$item]['student_id'] = $modelProgress['student_id'];
            $data[$item]['sect_name'] = $modelProgress['sect_name'];
            $data[$item]['student_fio'] = $modelProgress['student_fullname'];
            $data[$item]['subject_key'] = $modelProgress['subject_key'];
            $data[$item]['subject'] = $modelProgress['subject'];
            $data[$item]['timestamp_in'] = $timestamp_in;
            $data[$item]['subject_load'] = $dates_subject_load;

            if (isset($modelsMarks[$modelProgress['subject_sect_studyplan_id']][$modelProgress['studyplan_subject_id']])) {
                foreach ($modelsMarks[$modelProgress['subject_sect_studyplan_id']][$modelProgress['studyplan_subject_id']] as $id => $mark) {
                    $date_label = Yii::$app->formatter->asDate($mark['lesson_date'], 'php:d.m.Y');

                    if($editTable) {
                        $data[$item][$date_label] = self::getEditableForm($mark_list, $mark, $teachers_id) . ($mark['mark_label'] ? '<span style="font-size: 6pt;">' . $mark['test_name_short'] . '</span>' : '');
                    } else {
                        $data[$item][$date_label] = $mark['mark_label'] ?? '';
                    }
                    if ($disorder_data[$mark['lesson_date']]) {
                        $data[$item][$date_label] = 'б/л';
                    }
                    //$data[$item][$date_label] = $editTable && !$disorder_data[$mark['lesson_date']] ? self::getEditableForm($mark_list, $mark, $teachers_id) . ($mark['mark_label'] ? '<span style="font-size: 6pt;">' . $mark['test_name_short'] . '</span>' : '') : ($mark['mark_label'] ?? '');
                }
            }
            if (isset($modelsMarksProtocol[$modelProgress['studyplan_subject_id']])) {
                $mark_label = $modelsMarksProtocol[$modelProgress['studyplan_subject_id']]['mark_label'];
                $data[$item]['pa'] = '<span title="Оценка выставлена через протокол" style="color: #F23600;">' . $mark_label . '</span>';
            } elseif (isset($modelsMarksCertif[$modelProgress['studyplan_subject_id']])) {
                $mark = $modelsMarksCertif[$modelProgress['studyplan_subject_id']];
                $data[$item]['pa'] = $editTable ? self::getEditableFormAttestation($mark_list_sertif, $mark, $teachers_id) : ($mark->mark_label ?? '');
            }
            if (isset($modelsMarksProtocol_2[$modelProgress['studyplan_subject_id']])) {
                $mark_label = $modelsMarksProtocol_2[$modelProgress['studyplan_subject_id']]['mark_label'];
                $data[$item]['ia'] = '<span title="Оценка выставлена через протокол" style="color: #468847;">' . $mark_label . '</span>';
            } elseif (isset($modelsMarksCertif_2[$modelProgress['studyplan_subject_id']])) {
                $mark = $modelsMarksCertif_2[$modelProgress['studyplan_subject_id']];
                $data[$item]['ia'] = $editTable ? self::getEditableFormAttestation($mark_list_sertif, $mark, $teachers_id) : ($mark->mark_label ?? '');
            }
        }
        return ['data' => $data, 'lessonDates' => $dates, 'attributes' => $attributes, 'dates_load_total' => $dates_load_total, 'columns' => $columns];
    }

    public static function getIndivListForTeachersQuery($teachers_id, $plan_year, $history = false)
    {
        $models = self::find()
            ->select('subject_key, subject')
            ->distinct()
            ->where(['is not', 'subject_key', NULL]);
        if (!$history) {
            $models = $models->andWhere(['OR',
                ['status' => Studyplan::STATUS_ACTIVE],
                ['AND',
                    ['status' => Studyplan::STATUS_INACTIVE],
                    ['status_reason' => [1, 2, 4]]
                ]
            ]);
        }
        $models = $models->andWhere(['plan_year' => $plan_year])
            ->andWhere(['teachers_id' => $teachers_id])
            ->orderBy('subject');
        return $models;

    }

    public static function getIndivListForTeachers($teachers_id, $plan_year)
    {
        return ArrayHelper::map(self::getIndivListForTeachersQuery($teachers_id, $plan_year)->all(), 'subject_key', 'subject');
    }

    public static function getIndivListForTeachersDefault($teachers_id, $plan_year)
    {
        $model = self::getIndivListForTeachersQuery($teachers_id, $plan_year)->one();
        return $model['subject_key'] ?? null;
    }

    public static function getEditableForm($mark_list, $mark, $teachers_id = null)
    {
        return Editable::widget([
            'buttonsTemplate' => "{reset}{submit}",
            'name' => 'lesson_mark_id',
            'asPopover' => true,
            'disabled' => $teachers_id !== null ? (\artsoft\Art::isFrontend() && !Teachers::isOwnTeacher($teachers_id)) : false,
            'value' => $mark['lesson_mark_id'],
            'header' => Yii::$app->formatter->asDate($mark['lesson_date'], 'php:d.m.Y') . ' - ' . $mark['test_name'] . ($mark['lesson_topic'] ? ' (' . $mark['lesson_topic'] . ')' : ''),
            'displayValueConfig' => $mark_list,
            'format' => Editable::FORMAT_LINK,
            'inputType' => Editable::INPUT_DROPDOWN_LIST,
            'data' => $mark_list,
            'size' => 'md',
            'options' => ['class' => 'form-control', 'placeholder' => Yii::t('art', 'Select...')],
            'formOptions' => [
                'action' => Url::toRoute(['/studyplan/lesson-progress/set-mark', 'lesson_progress_id' => $mark['lesson_progress_id']]),
            ],
        ]);
    }

    public static function getEditableFormAttestation($mark_list, $mark, $teachers_id = null)
    {
        return Editable::widget([
            'buttonsTemplate' => "{reset}{submit}",
            'name' => 'lesson_mark_id',
            'asPopover' => true,
            'disabled' => $teachers_id !== null ? (\artsoft\Art::isFrontend() && !Teachers::isOwnTeacher($teachers_id)) : false,
            'value' => $mark->lesson_mark_id,
            'header' => 'ПА - ' . $mark->plan_year . '/' . ($mark->plan_year + 1) . ' учебный год.',
            'displayValueConfig' => $mark_list,
            'format' => Editable::FORMAT_LINK,
            'inputType' => Editable::INPUT_DROPDOWN_LIST,
            'data' => $mark_list,
            'size' => 'md',
            'options' => ['class' => 'form-control', 'placeholder' => Yii::t('art', 'Select...')],
            'formOptions' => [
                'action' => Url::toRoute(['/studyplan/lesson-progress/set-mark-attestation', 'attestation_id' => $mark->id]),
            ],
        ]);
    }
}
