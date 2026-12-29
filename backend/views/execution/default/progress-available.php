<?php

/* @var $this yii\web\View */

use artsoft\grid\GridView;
use artsoft\helpers\RefBook;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\Pjax;
use common\models\execution\ProgressAvailable;


$teachers_list = RefBook::find('teachers_fio')->getList();

$columns = [
    ['class' => 'kartik\grid\SerialColumn'],
    [
        'attribute' => 'teachers_id',
        'label' => $model['attributes']['teachers_id'],
        'value' => function ($models) use ($teachers_list){
            return Html::a($teachers_list[$models['teachers_id']],
                [\artsoft\Art::isBackend() ? '/teachers/default/schedule-items' : '/execution/teachers/schedule-items', 'id' => $models['teachers_id']],
                [
                    'target' => '_blank',
//                    'class' => 'btn btn-link',
                ]);
        },
        'format' => 'raw',
        'group' => true,

    ],
    [
        'attribute' => 'subject',
        'label' => $model['attributes']['subject'],
        'value' => function ($models) {
            return $models['subject'];
        },
        'format' => 'raw',
        'group' => true,

    ],
    ['class' => 'artsoft\grid\CheckboxColumn', 'options' => ['style' => 'width:10px'], 'checkboxOptions' => function ($models, $key, $index, $column) {
        return ['value' => ($models['timestamp_in'] . '||' . $models['teachers_id'] . '||' . $models['subject_sect_studyplan_id']. '||' . $models['subject_key'])];
    },
        'visible' => \artsoft\Art::isBackend() && ProgressAvailable::isSigner(),
    ],
    [
        'attribute' => 'sect_name',
        'label' => $model['attributes']['sect_name'],
        'value' => function ($models) {
            return $models['sect_name'];
        },
        'format' => 'raw',

    ],
    [
        'attribute' => 'confirm_status',
        'label' => $model['attributes']['confirm_status'],
        'filter' => false,
//        'filter' => \common\models\education\ProgressConfirm::getDocStatusList(),
        'value' => function ($models) {
            return  \common\models\education\ProgressConfirm::getStatusLabel($models['confirm_status']);
        },
        'contentOptions' => ['style'=>"text-align:center; vertical-align: middle;"],
        'format' => 'raw',
    ],
    [
        'attribute' => 'teachers_sign',
        'label' => $model['attributes']['teachers_sign'],
        'value' => function ($models) use ($teachers_list){
            return $teachers_list[$models['teachers_sign']] ?? '';
        },
        'format' => 'raw',

    ],
    [
        'attribute' => 'scale',
        'label' => $model['attributes']['scale'],
        'value' => function ($models) {
            return $models['scale'];
        },
        'format' => 'raw',

    ],
];

?>

<div class="execution-thematic-index">
    <div class="panel">
        <div class="panel-heading">
            Контроль проверок и заполнений журналов успеваемости
        </div>
        <div class="panel-body">
            <?= $this->render('_search-progress', compact('model_date')) ?>
            <div class="panel panel-default">
                <div class="panel-body">
                    <div class="row">
                        <div class="col-sm-6">
                            <?php
                            /* Uncomment this to activate GridQuickLinks */
                            /* echo GridQuickLinks::widget([
                                'model' => SubjectSect::className(),
                                'searchModel' => $searchModel,
                            ])*/
                            ?>
                        </div>
                        <!--<div class="col-sm-6 text-right">
                            <?/*= \artsoft\grid\GridPageSize::widget(['pjaxId' => 'studyplan-progress-grid-pjax']) */?>
                        </div>-->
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
                        'filterModel' => $searchModel,
                        'dataProvider' => $dataProvider,
                        'panel' => [
                            'heading' => false,
                            'type' => '',
                            'footer' => \common\models\execution\ProgressAvailable::getCheckLabelHints(),
                        ],
                        'bulkActionOptions' =>  artsoft\Art::isBackend() && ProgressAvailable::isSigner() ? [
                            'gridId' => 'studyplan-progress-grid',
                            'actions' =>  [
                                Url::to(['bulk-status', 'status' => 1]) => 'Перевести в статус "Проверено"',
                                Url::to(['bulk-status', 'status' => 2]) => 'Перевести в статус "На проверке"',
                                Url::to(['bulk-status', 'status' => 3]) => 'Перевести в статус "На доработке"',
                            ]
                        ] : [],
                        'columns' => $columns,
                    ]);
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>


