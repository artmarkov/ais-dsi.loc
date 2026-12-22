<?php

use artsoft\grid\GridView;
use yii\helpers\Html;
use yii\widgets\Pjax;

$this->title = 'Восстановление удалённых записей учеников';
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="restore-index">
    <div class="panel">
        <div class="panel-heading">
            <?= $this->title ?>
        </div>
        <div class="panel-body">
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
                        <div class="col-sm-6 text-right">
                            <?= \artsoft\grid\GridPageSize::widget(['pjaxId' => 'restore-grid-pjax']) ?>
                        </div>
                    </div>
                    <?php
                    Pjax::begin([
                        'id' => 'restore-grid-pjax',
                    ])
                    ?>
                    <?php
                    echo GridView::widget([
                        'dataProvider' => $dataProvider,
                        'columns' => [
                            [
                                'attribute' => 'student_id',
                                'label' => 'ID ученика',
                            ],
                            [
                                'attribute' => 'user_common_id',
                                'label' => 'User Common Id',
                            ],
                            [
                                'label' => 'ФИО ученика',
                                'value' => fn (array $m): string => trim(implode(' ', array_filter([
                                    $m['last_name'], $m['first_name'], $m['middle_name'],
                                ]))) ?: '—',
                            ],
                            [
                                'attribute' => 'deleted_at',
                                'label' => 'Удалена',
                                'format' => 'datetime',
                            ],
                            [
                                'attribute' => 'deleted_by_user_id',
                                'label' => 'Удалил (user_id)',
                            ],
                            [
                                'class' => 'yii\grid\ActionColumn',
                                'template' => '{view}',
                                'buttons' => [
                                    'view' => function ($url, $m) {
                                        return \artsoft\helpers\Html::a('<span class="glyphicon glyphicon-eye-open" aria-hidden="true"></span>',
                                            ['view', 'id' => $m['student_id']], [
                                                'title' => Yii::t('art', 'View'),
                                                'data-method' => 'post',
                                                'data-pjax' => '0',
                                            ]
                                        );
                                    },
                                ],
                                'contentOptions' => ['style' => 'white-space: nowrap'],
                            ],
                        ],
                    ]);
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>