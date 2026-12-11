<?php

use artsoft\grid\GridView;
use artsoft\helpers\RefBook;
use common\models\routine\Routine;
use common\models\teachers\Teachers;
use artsoft\helpers\Html;
use common\models\schedule\SubjectScheduleStudyplanView;
use common\models\education\LessonItems;
use yii\widgets\Pjax;

/* @var $this yii\web\View */
/* @var $model_date */
/* @var $modelTeachers */
/* @var $modelConfirm */

$this->title = Yii::t('art/guide', 'Group Progress');
$this->params['breadcrumbs'][] = $this->title;
//echo '<pre>' . print_r($model['columns'], true) . '</pre>'; die();
$readonly = (Teachers::isOwnTeacher($modelTeachers->id)) ? false : true;
$confirm_available = ((count($model['columns']) == 1 && $model_date->subject_sect_studyplan_id  && \artsoft\Art::isFrontend() && $model_confirm->confirm_status != 0) || \artsoft\Art::isBackend()) && Yii::$app->settings->get('mailing.confirm_progress_perform_doc');
$attestation_flag = Yii::$app->settings->get('module.attestation_on', 0) == 0 ? false : true; // открыт ли доступ к выставлению ПА
$user_id = RefBook::find('teachers_users')->getValue($modelTeachers->id);
$columnsHeader = [];
foreach ($model['columns'] as $my => $qty) {
    $columnsHeader[] = ['content' => $my, 'options' => ['colspan' => $qty, 'class' => 'text-center']];
}
$lessons = [];
$is_schedule_exists = false;

//echo '<pre>' . print_r($model, true) . '</pre>'; die();
if(isset($model['data'][0])) { // отсекаем, если не выбрана группа и список пуст
    $lessonDates = \yii\helpers\ArrayHelper::getColumn($model['data'][0]['lesson_timestamp'], 'lesson_date');
    $lessonItems = LessonItems::isLessonAllExist($model['data'][0]['subject_sect_studyplan_id'], 0, $lessonDates);
    $lessons = \yii\helpers\ArrayHelper::index($lessonItems, 'lesson_date');
    $is_schedule_exists = SubjectScheduleStudyplanView::getScheduleIsExist($model['data'][0]['subject_sect_studyplan_id'], 0);
}
$editMarks = function ($model, $key, $index, $widget) use ($modelTeachers, $attestation_flag, $user_id, $lessons, $is_schedule_exists) {
    $content = [];
    if ($is_schedule_exists) {
        $content += [3 => Html::a('<span class="glyphicon glyphicon-plus" aria-hidden="true"></span>',
            \artsoft\Art::isBackend() ? ['/teachers/default/studyplan-progress', 'id' => $model['teachers_id'], 'subject_sect_studyplan_id' => $model['subject_sect_studyplan_id'], 'mode' => 'create'] :
                ['/teachers/studyplan-progress/create', 'subject_sect_studyplan_id' => $model['subject_sect_studyplan_id']],
            [
                'disabled' => \artsoft\Art::isFrontend() && !Teachers::isOwnTeacher($modelTeachers->id),
                'title' => 'Добавить занятие',
                'data-method' => 'post',
                'data-pjax' => '0',
                'class' => 'btn btn-xxs btn-link'

            ]
        )];
    }
    $item = 0;

//    echo '<pre>' . print_r($lessons, true) . '</pre>'; die();
    foreach ($model['lesson_timestamp'] as $id => $item) {
        if (isset($lessons[$item['lesson_date']])) {
            $content += [$id + 4 => Html::a('<span class="glyphicon glyphicon-pencil" aria-hidden="true"></span>',
                    \artsoft\Art::isBackend() ? ['/teachers/default/studyplan-progress', 'id' => $model['teachers_id'], 'objectId' => $lessons[$item['lesson_date']]['id'], 'mode' => 'update'] :
                        ['/teachers/studyplan-progress/update', 'id' => $model['teachers_id'], 'id' => $lessons[$item['lesson_date']]['id']], [
                        'disabled' => \artsoft\Art::isFrontend() && (!Teachers::isOwnTeacher($modelTeachers->id) || Routine::isDisorder($item['lesson_date'], $user_id)),
                        'title' => Yii::t('art', 'Update'),
                        'data-method' => 'post',
                        'data-pjax' => '0',
                        'class' => 'btn btn-xxs btn-link',
                    ])
                . Html::a('<span class="glyphicon glyphicon-trash" aria-hidden="true"></span>',
                    \artsoft\Art::isBackend() ? ['/teachers/default/studyplan-progress', 'id' => $model['teachers_id'], 'objectId' => $lessons[$item['lesson_date']]['id'], 'mode' => 'delete'] :
                        ['/teachers/studyplan-progress/delete', 'id' => $model['teachers_id'], 'id' => $lessons[$item['lesson_date']]['id']], [
                        'disabled' => \artsoft\Art::isFrontend() && !Teachers::isOwnTeacher($modelTeachers->id),
                        'title' => Yii::t('art', 'Delete'),
                        'class' => 'btn btn-xxs btn-link',
                        'data' => [
                            'confirm' => Yii::t('yii', 'Are you sure you want to delete this item?'),
                            'pjax' => '0',
                            'method' => 'post',
                        ],
                    ]
                ),
            ];
        }
        $item = $id;
    }
    $content += [$item + 5 => Html::a('<span class="glyphicon glyphicon-pencil" aria-hidden="true"></span>',
            \artsoft\Art::isBackend() ? ['/teachers/default/studyplan-progress-sertif', 'id' => $model['teachers_id'], 'objectId' => base64_encode($model['subject_sect_studyplan_id'] . '||' . $model['plan_year'] . '||' . 2), 'mode' => 'update'] :
                ['/teachers/studyplan-progress-sertif/update', 'id' => $model['teachers_id'], 'objectId' => base64_encode($model['subject_sect_studyplan_id'] . '||' . $model['plan_year'] . '||' . 2)], [
                'disabled' => \artsoft\Art::isFrontend() && (!Teachers::isOwnTeacher($modelTeachers->id) || !$attestation_flag),
                'title' => Yii::t('art', 'Update'),
                'data-method' => 'post',
                'data-pjax' => '0',
                'class' => 'btn btn-xxs btn-link',
            ])
        . Html::a('<span class="glyphicon glyphicon-trash" aria-hidden="true"></span>',
            \artsoft\Art::isBackend() ? ['/teachers/default/studyplan-progress-sertif', 'id' => $model['teachers_id'], 'objectId' => base64_encode($model['subject_sect_studyplan_id'] . '||' . $model['plan_year'] . '||' . 2), 'mode' => 'delete'] :
                ['/teachers/studyplan-progress-sertif/delete', 'id' => $model['teachers_id'], 'objectId' => base64_encode($model['subject_sect_studyplan_id'] . '||' . $model['plan_year'] . '||' . 2)], [
                'disabled' => \artsoft\Art::isFrontend() && (!Teachers::isOwnTeacher($modelTeachers->id) || !$attestation_flag),
                'title' => Yii::t('art', 'Delete'),
                'class' => 'btn btn-xxs btn-link',
                'data' => [
                    'confirm' => Yii::t('yii', 'Are you sure you want to delete this item?'),
                    'pjax' => '0',
                    'method' => 'post',
                ],
            ]
        ),
    ];
    $content += [$item + 6 => Html::a('<span class="glyphicon glyphicon-pencil" aria-hidden="true"></span>',
            \artsoft\Art::isBackend() ? ['/teachers/default/studyplan-progress-sertif', 'id' => $model['teachers_id'], 'objectId' => base64_encode($model['subject_sect_studyplan_id'] . '||' . $model['plan_year'] . '||' . 1), 'mode' => 'update'] :
                ['/teachers/studyplan-progress-sertif/update', 'id' => $model['teachers_id'], 'objectId' => base64_encode($model['subject_sect_studyplan_id'] . '||' . $model['plan_year'] . '||' . 1)], [
                'disabled' => \artsoft\Art::isFrontend() && (!Teachers::isOwnTeacher($modelTeachers->id) || !$attestation_flag),
                'title' => Yii::t('art', 'Update'),
                'data-method' => 'post',
                'data-pjax' => '0',
                'class' => 'btn btn-xxs btn-link',
            ])
        . Html::a('<span class="glyphicon glyphicon-trash" aria-hidden="true"></span>',
            \artsoft\Art::isBackend() ? ['/teachers/default/studyplan-progress-sertif', 'id' => $model['teachers_id'], 'objectId' => base64_encode($model['subject_sect_studyplan_id'] . '||' . $model['plan_year'] . '||' . 1), 'mode' => 'delete'] :
                ['/teachers/studyplan-progress-sertif/delete', 'id' => $model['teachers_id'], 'objectId' => base64_encode($model['subject_sect_studyplan_id'] . '||' . $model['plan_year'] . '||' . 1)], [
                'disabled' => \artsoft\Art::isFrontend() && (!Teachers::isOwnTeacher($modelTeachers->id) || !$attestation_flag),
                'title' => Yii::t('art', 'Delete'),
                'class' => 'btn btn-xxs btn-link',
                'data' => [
                    'confirm' => Yii::t('yii', 'Are you sure you want to delete this item?'),
                    'pjax' => '0',
                    'method' => 'post',
                ],
            ]
        ),
    ];
    return [
        'content' => $content,
        'contentOptions' => [      // content html attributes for each summary cell
            3 => ['class' => 'text-right text-end'],
        ],
        'options' => ['class' => 'info h-25 text-left']
    ];
};
$columns = [
    ['class' => 'kartik\grid\SerialColumn'],
    [
        'attribute' => 'studyplan_subject_id',
        'label' => $model['attributes']['studyplan_subject_id'],
        'value' => function ($models) {
            return $models['subject'];
        },
        'format' => 'raw',
        'group' => true,
        'groupFooter' => $editMarks
    ],
    [
        'attribute' => 'subject_sect_studyplan_id',
        'label' => $model['attributes']['subject_sect_studyplan_id'],
        'value' => function ($models) {
            return $models['sect_name'];
        },
        'format' => 'raw',
        'group' => true,
        'subGroupOf' => 1,
        'footer' => 'ИТОГО: ' . $model['dates_load_total'] . ' ак.час.',
    ],
    [
        'attribute' => 'student_id',
        'label' => $model['attributes']['student_id'],
        'value' => function ($model) {
            return Html::a($model['student_fio'],
                \artsoft\Art::isBackend() ? ['/studyplan/default/schedule-items', 'id' => $model['studyplan_id']] : ['/teachers/studyplan/schedule-items', 'id' => $model['studyplan_id']],
                [
                    'target' => '_blank',
//                    'class' => 'btn btn-link',
                ]);
        },
        'format' => 'raw',
    ],
];
foreach ($model['lessonDates'] as $id => $name) {
    $columns[] = [
        'attribute' => $name['date'],
        'label' => $model['attributes'][$name['date']],
        'format' => 'raw',
        'footer' =>$name['isDisorder'] ? 0 : $name['dates_load'],
        'contentOptions' => function ($models) use ($name) {
            return $name['isDisorder'] ? ['class' => 'danger'] : ['class' => ''];

        },
    ];
}
$columns[] = [
    'attribute' => 'pa',
    'label' => $model['attributes']['pa'],
    'format' => 'raw',
//        'headerOptions' => ['style' => 'height: 50px;'],
    'contentOptions' => ['style' => 'background-color: #ebebeb;'],
];
$columns[] = [
    'attribute' => 'ia',
    'label' => $model['attributes']['ia'],
    'format' => 'raw',
//        'headerOptions' => ['style' => 'height: 50px;'],
    'contentOptions' => ['style' => 'background-color: #ebebeb;'],
];
$hints = '<i class="fa fa-square" aria-hidden="true" style="color: #f2dede;"></i> - Преподаватель на больничном';
$hints .= '<br/><br/>';
$hints .= '<span class="panel-title"><b>Сокращения Вид занятия:</b></span><br/>';
foreach (\common\models\education\LessonTest::getLessonTestHints() as $item => $hint) {
    $hints .= $item . ' - ' . $hint . '; ';
}
$hints .= '<br/><br/>';
$hints .= '<span class="panel-title"><b>Сокращения Оценки:</b></span><br/>';
foreach (\common\models\education\LessonMark::getMarkHints() as $item => $hint) {
    $hints .= $item . ' - ' . $hint . '; ';
}


?>
<div class="teachers-progress-index">
    <div class="panel">
        <div class="panel-heading">
            Журнал успеваемости группы: <?php echo RefBook::find('teachers_fullname')->getValue($modelTeachers->id); ?>
        </div>
        <div class="panel-body">
            <?php if (\artsoft\Art::isFrontend() && $readonly): ?>
                <?php echo \yii\bootstrap\Alert::widget([
                    'body' => '<i class="fa fa-info-circle"></i> Для отправки на утверждение журнала успеваемости, выберите дисциплину и период не более одного месяца.',
                    'options' => ['class' => 'alert-danger'],
                ]);
                ?>
            <?php endif; ?>
            <?= $this->render('_search-progress', compact('modelTeachers', 'model_date', 'plan_year')) ?>
            <?= $confirm_available ? $this->render('_confirm-progress', compact('model_confirm', 'readonly')) : null ?>
            <div class="row">
                <div class="col-sm-12">
                    <?php echo \yii\bootstrap\Alert::widget([
                        'body' => '<i class="fa fa-info-circle"></i> Совет: Для быстрого перемещения по строкам вправо, используйте колесико мышки и нажатую кнопку "Shift".',
                        'options' => ['class' => 'alert-info'],
                    ]);
                    ?>
                </div>
                <div class="col-sm-6">
                    <?php
                    /* Uncomment this to activate GridQuickLinks */
                    /* echo GridQuickLinks::widget([
                        'model' => SubjectSect::className(),
                        'searchModel' => $searchModel,
                    ])*/
                    ?>
                </div>
                <div class="col-sm-6 text-right">
                    <?= \artsoft\grid\GridPageSize::widget(['pjaxId' => 'studyplan-progress-grid-pjax']) ?>
                </div>
            </div>

            <?php
            Pjax::begin([
                'id' => 'studyplan-progress-grid-pjax',
            ])
            ?>
            <?php
            echo GridView::widget([
                'id' => 'studyplan-progress-grid',
                'pjax' => false,
                'showPageSummary' => false,
                'showFooter' => \artsoft\Art::isBackend(),
                'dataProvider' => new \yii\data\ArrayDataProvider([
                    'allModels' => $model['data'],
                    'sort' => false,
                    'pagination' => false,
                ]),
                'panel' => [
                    'heading' => false,
                    'type' => '',
                    'footer' => $hints,
                ],
                'columns' => $columns,
                'beforeHeader' => [
                    [
                        'columns' => [
                            ['content' => 'Предмет/Группа/Ученик', 'options' => ['colspan' => 4, 'rowspan' => 2, 'class' => 'text-center warning', 'style' => 'vertical-align: middle;']],
                            ['content' => 'Посещаемость/успеваемость за период', 'options' => ['colspan' => count($model['lessonDates']), 'class' => 'text-center danger']],
                            ['content' => 'Аттестация', 'options' => ['colspan' => 2, 'rowspan' => 2, 'class' => 'text-center info', 'style' => 'vertical-align: middle;']],
                        ],
                        'options' => ['class' => 'skip-export'] // remove this row from export
                    ],
                    [
                        'columns' => $columnsHeader,
                        'options' => ['class' => 'skip-export'] // remove this row from export
                    ]
                ],
            ]);
            ?>
        </div>
    </div>
</div>
