<?php

use yii\helpers\Html;
use yii\helpers\Json;
use backend\models\admintools\ParentRestoreService;

$titles = [
    'user_common' => 'Общие данные пользователя',
    'parents' => 'Родители',
    'student_dependence' => 'Связи с учениками',
];
$labelMaps = [
    'user_common' => (new \common\models\user\UserCommon())->attributeLabels(),
    'parents' => (new \common\models\parents\Parents())->attributeLabels(),
    'student_dependence' => (new \common\models\students\StudentDependence())->attributeLabels(),
];
?>
<div class="parents-restore-view">
    <div class="panel">
        <div class="panel-heading">
            Восстановление записи родителя #<?= $id ?>
        </div>
        <div class="panel-body">
            <div class="alert alert-info">
                <strong>Учётная запись</strong> — будет создана заново
                (история для users не ведётся). Пароль задаётся через сброс.
            </div>
            <?php if (!empty($data['meta'])): ?>
                <p class="text-muted">
                    Удалён: <?= Yii::$app->formatter->asDatetime($data['meta']['deleted_at']) ?>
                    (user_id <?= Html::encode($data['meta']['deleted_by']) ?>)
                </p>
            <?php endif; ?>

            <?php if ($existing): ?>
                <div class="alert alert-warning">
                    Уже существуют в живых таблицах (будут
                    пропущены): <?= Html::encode(implode(', ', $existing)) ?>
                </div>
            <?php endif; ?>

            <?php foreach ($data['rows'] as $table => $tableRows): ?>
                <div class="panel panel-default">
                    <div class="panel-heading">
                        <?= Html::encode($titles[$table] ?? $table) ?>
                    </div>
                    <div class="panel-body">
                        <?php if (!$tableRows): ?>
                            <p class="text-muted">Записей в истории нет.</p>
                        <?php else: ?>
                            <?php $labels = $labelMaps[$table] ?? []; ?>
                            <?php foreach ($tableRows as $pk => $payload): ?>
                                <?php
                                // порядок полей — как в модели; чего нет в attributeLabels, прижимаем в конец
                                $ordered = [];
                                foreach ($labels as $col => $label) {
                                    if (array_key_exists($col, $payload)) {
                                        $ordered[$col] = $payload[$col];
                                    }
                                }
                                foreach ($payload as $col => $val) {
                                    if (!isset($ordered[$col])) {
                                        $ordered[$col] = $val;
                                    }
                                }
                                ?>
                                <table class="table table-bordered table-condensed">
                                    <caption class="text-left"><strong><?= Html::encode($titles[$table] ?? $table) ?> #<?= Html::encode($pk) ?></strong></caption>
                                    <?php foreach ($ordered as $col => $val): ?>
                                        <tr>
                                            <th width="30%"><?= Html::encode($labels[$col] ?? $col) ?></th>
                                            <td><code><?= Html::encode(is_array($val) ? Json::encode($val) : ParentRestoreService::displayValue($col, $val)) ?></code></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </table>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>

        </div>
        <div class="panel-footer">
            <?= Html::beginForm(['parent-restore', 'id' => $id]) ?>
            <?= Html::submitButton('Восстановить запись', [
                'class' => 'btn btn-success',
                'data' => ['confirm' => 'Восстановить запись и все зависимости с исходными id?'],
            ]) ?>
            <?= Html::a('Вернуться к списку', ['parent'], ['class' => 'btn btn-default']) ?>
            <?= Html::endForm() ?>

        </div>
    </div>
</div>
