<?php

use yii\helpers\Html;
use backend\models\admintools\StudentMergeService;

$this->title = 'Объединение дублей учеников';
$this->params['breadcrumbs'][] = ['label' => 'Дубли учеников', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

$titles = [
    'students' => 'Ученик',
    'user_common' => 'Общие данные пользователя',
    'studyplan' => 'Учебные планы',
    'entrant' => 'Испытания',
    'entrant_preregistrations' => 'Предварительные записи',
    'student_dependence' => 'Родители (связи)',
];
$labelMaps = [
    'students'    => (new \common\models\students\Student())->attributeLabels(),
    'user_common' => (new \common\models\user\UserCommon())->attributeLabels(),
];

?>
<div class="merge-view">
    <div class="panel">
        <div class="panel-heading"><?= $this->title ?></div>
        <div class="panel-body">
            <?php $form = \yii\widgets\ActiveForm::begin([
                'action' => ['merge'],
                'options' => ['data' => ['confirm' => 'Объединить дубли? Неотмеченные зависимости будут удалены безвозвратно.']],
            ]) ?>

            <?= Html::hiddenInput('ids', implode(',', $ids)) ?>
            <?php
            $warnings = StudentMergeService::mergeWarnings($ids);
            ?>
            <?php if (!empty($warnings)): ?>
                <?php foreach ($warnings as $w): ?>
                    <div class="alert alert-warning"><?= Html::encode($w) ?></div>
                <?php endforeach; ?>
            <?php endif; ?>
            <div class="alert alert-info">
                <strong>Мастер</strong> — запись, которая останется. Радио-лист по каждому
                полю выбирает, чьё значение будет у итоговой записи.
            </div>

            <h4>Какая запись останется</h4>
            <?php foreach ($ids as $i => $sid): $fio = implode(' ', array_filter([
                $data['user_common'][$data['students'][$sid]['user_common_id']]['last_name'] ?? '',
                $data['user_common'][$data['students'][$sid]['user_common_id']]['first_name'] ?? '',
            ])); ?>
                <label class="radio-inline">
                    <?= Html::radio('master', $i === 0, ['value' => $sid, 'uncheck' => null]) ?>
                    #<?= $sid ?> — <?= Html::encode($fio ?: 'без ФИО') ?>
                </label>
            <?php endforeach; ?>

            <?php foreach (['students', 'user_common'] as $table): ?>
                <?php
//                echo '<pre>' . print_r($data, true) . '</pre>'; die();
                // собираем варианты значений по каждому полю
                $fields = [];
                foreach ($data[$table] as $sid => $row) {
                    foreach ($row as $col => $val) {
                        $fields[$col][$sid] = StudentMergeService::displayValue($col, $val);
                    }
                }

                $excluded = StudentMergeService::EXCLUDE_FIELDS[$table] ?? [];
                $labels = $labelMaps[$table];

                // порядок полей — как в модели; чего нет в attributeLabels, прижимаем в конец
                $ordered = [];
                foreach ($labels as $col => $label) {
                    if (isset($fields[$col])) {
                        $ordered[$col] = $fields[$col];
                    }
                }
                foreach ($fields as $col => $variants) {
                    if (!isset($ordered[$col])) {
                        $ordered[$col] = $variants;
                    }
                }
                ?>
                <h4><?= $titles[$table] ?></h4>
                <?php foreach ($ordered as $col => $variants): ?>
                    <?php if (in_array($col, $excluded, true)) { continue; } ?>
                    <div class="row" style="margin-bottom:4px;">
                        <div class="col-sm-3">
                            <strong><?= Html::encode($labels[$col] ?? $col) ?></strong>
                        </div>
                        <div class="col-sm-9">
                            <?php
                            $unique = array_values(array_unique(array_map(fn($v) => (string)$v, $variants)));
                            $isSingle = count($unique) === 1;

                            // дефолт: первый непустой вариант; если пустые все — первый по порядку
                            $defaultSid = null;
                            foreach ($variants as $sid => $val) {
                                if ($val !== null && trim((string)$val) !== '') {
                                    $defaultSid = $sid;
                                    break;
                                }
                            }
                            if ($defaultSid === null) {
                                $defaultSid = array_key_first($variants);
                            }
                            ?>
                            <?php if ($isSingle): ?>
                                <span class="text-muted"><?= Html::encode($unique[0] ?: '—') ?> (одинаково у всех)</span>
                            <?php else: ?>
                                <?php foreach ($variants as $sid => $val): ?>
                                    <label class="radio-inline">
                                        <?= Html::radio("f[{$table}][{$col}]", $sid === $defaultSid, [
                                            'value' => $val,
                                            'uncheck' => null,
                                            'label' => Html::encode($val === null || trim((string)$val) === '' ? '(пусто)' : $val) . " (#{$sid})",
                                        ]) ?>
                                    </label>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>

            <h4>Зависимости</h4>
            <?php foreach ($data['deps'] as $table => $deps): ?>
                <div class="panel panel-default">
                    <div class="panel-heading"><?= $titles[$table] ?> (<?= count($deps) ?>)</div>
                    <div class="panel-body">
                        <?php if (!$deps): ?>
                            <span class="text-muted">нет записей</span>
                        <?php else: ?>
                            <?php foreach ($deps as $depId => $info): ?>
                                <label style="display:block;">
                                    <?= Html::checkbox("keep[{$table}][]", true, ['value' => $depId, 'uncheck' => null]) ?>
                                    <?= Html::encode("#{$depId} — " . $this->render('_dep_label', ['table' => $table, 'row' => $info['row']])) ?>
                                    <span class="text-muted">(дубль #<?= $info['student_id'] ?>)</span>
                                </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="form-group">
                <?= Html::submitButton('Объединить', [
                    'class' => 'btn btn-danger',
                    'disabled' => !empty($warnings),
                    'title' => !empty($warnings)
                        ? 'Объединение заблокировано: у дублей разные имена. Требуется уточнение у родителей.'
                        : null,
                    'data' => ['confirm' => 'Действие необратимо: зависимости будут перенесены на выбранного мастера, дубли удалены. Продолжить?'],
                ]) ?>
                <?= Html::a('Вернуться к списку', ['index'], ['class' => 'btn btn-default']) ?>
            </div>

            <?php \yii\widgets\ActiveForm::end() ?>
        </div>
    </div>
</div>
