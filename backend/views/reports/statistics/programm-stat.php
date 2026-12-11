<?php

use artsoft\grid\GridView;
use yii\widgets\Pjax;

/* @var $this yii\web\View */
/* @var $model_date */
/* @var $data */

$this->title = 'Статистика преподавателей по программам';
$this->params['breadcrumbs'][] = $this->title;

$columns = [
    ['class' => 'kartik\grid\SerialColumn'],
    [
        'attribute' => 'teachers_fio',
        'label' => $model['attributes']['teachers_fio'],
        'group' => true,
    ],
    [
        'attribute' => 'subject',
        'label' => $model['attributes']['subject'],
        'group' => true,
        'subGroupOf' => 1,
    ],
    [
        'attribute' => 'course',
        'label' => $model['attributes']['course'],
        'group' => true,
        'subGroupOf' => 2,
    ],
    [
        'attribute' => 'programm_name',
        'label' => $model['attributes']['programm_name'],
    ],
    [
        'attribute' => 'count_programm',
        'label' => $model['attributes']['count_programm'],
    ],
];


?>
<div class="studyplan-progress-stat-index">
    <div class="panel">
        <div class="panel-heading">
        </div>
        <?= $this->render('_programm_stat_search', compact('model_date')) ?>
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
                <div class="col-sm-6 text-right">
                    <?= \artsoft\grid\GridPageSize::widget(['pjaxId' => 'studyplan-progress-stat-grid-pjax']) ?>
                </div>
            </div>
            <?php
            Pjax::begin([
                'id' => 'studyplan-progress-stat-grid-pjax',
            ])
            ?>
            <?php
            echo GridView::widget([
                'id' => 'studyplan-progress-stat-grid',
                'pjax' => false,
                'showPageSummary' => false,
                'showFooter' => \artsoft\Art::isBackend(),
                'dataProvider' => new \yii\data\ArrayDataProvider([
                    'allModels' => $model['data'],
                    'sort' => [
                        'attributes' => array_keys($model['attributes']),
                        'defaultOrder' => [
                            'teachers_fio' => SORT_ASC,
                        ],
                    ],
                    'pagination' => false,
                ]),
                'panel' => [
                    'heading' => false,
                    'type' => '',
                    'footer' => '',
                ],
                'columns' => $columns,

            ]);
            ?>
        </div>
    </div>
</div>
