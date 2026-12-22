<?php

use yii\helpers\Html;
use yii\helpers\Json;

$titles = [
    'user_common' => 'Общие данные пользователя',
    'users' => 'Учётные записи',
    'entrant' => 'Поступающий',
    'students' => 'Ученик',
    'parents' => 'Родители',
    'parents_dependencies' => 'Связи родителей',
];
?>
<div class="students-restore-view">
    <div class="panel">
        <div class="panel-heading">
            Восстановление записи ученика #<?= $id ?>
        </div>
        <div class="panel-body">
            <div class="alert alert-info">
                <strong>Учётная запись</strong> — будет создана заново
                (история для users не ведётся). Пароль задаётся через сброс.
            </div>
            <?php if (!empty($data['meta'])): ?>
                <p class="text-muted">
                    Удалена: <?= Yii::$app->formatter->asDatetime($data['meta']['deleted_at']) ?>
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
                            <?php foreach ($tableRows as $pk => $payload): ?>
                                <table class="table table-bordered table-condensed">
                                    <caption class="text-left"><strong><?= Html::encode($table) ?> #<?= Html::encode($pk) ?></strong></caption>
                                    <?php foreach ($payload as $col => $val): ?>
                                        <tr>
                                            <th width="30%"><?= Html::encode($col) ?></th>
                                            <td><code><?= Html::encode(is_array($val) ? Json::encode($val) : $val) ?></code></td>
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
            <?= Html::beginForm(['restore', 'id' => $id]) ?>
            <?= Html::submitButton('Восстановить запись', [
                'class' => 'btn btn-success',
                'data' => ['confirm' => 'Восстановить запись и все зависимости с исходными id?'],
            ]) ?>
            <?= Html::a('Вернуться к списку', ['index'], ['class' => 'btn btn-default']) ?>
            <?= Html::endForm() ?>

        </div>
    </div>
</div>