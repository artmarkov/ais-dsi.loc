<?php

use artsoft\grid\GridView;
use yii\widgets\Pjax;
use backend\models\admintools\ParentMergeService;

$this->title = 'Дубликаты записей родителей';
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="merge-index">
    <div class="panel">
        <div class="panel-heading"><?= $this->title ?></div>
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
                    <?= \artsoft\grid\GridPageSize::widget(['pjaxId' => 'merge-grid-pjax']) ?>
                </div>
            </div>
            <?php Pjax::begin(['id' => 'merge-grid-pjax']) ?>
            <?= GridView::widget([
                'dataProvider' => $dataProvider,
                'rowOptions' => function ($m) {
                    return (int)$m['name_variants'] > 1 ? ['class' => 'danger'] : [];
                },
                'columns' => [
                    ['attribute' => 'ids', 'label' => 'ID дублей'],
                    ['attribute' => 'fios', 'label' => 'ФИО (варианты)'],
                    ['attribute' => 'cnt', 'label' => 'Кол-во'],
                    [
                        'attribute' => 'mode',
                        'label' => 'Признак',
                        'value' => fn($m) => ParentMergeService::MODE_NAMES[$m['mode']] ?? '?',
                    ],
                    [
                        'class' => 'yii\grid\ActionColumn',
                        'template' => '{view}',
                        'buttons' => [
                            'view' => function ($url, $m) {
                                $firstId = intval(explode(',', $m['ids'])[0]);
                                return \artsoft\helpers\Html::a(
                                    '<span class="glyphicon glyphicon-scissors" aria-hidden="true"></span>',
                                    ['parent-view', 'id' => $firstId],
                                    ['title' => 'Объединение', 'data-pjax' => '0']
                                );
                            },
                        ],
                    ],
                ],
            ]) ?>
            <?php Pjax::end() ?>
        </div>
    </div>
</div>
