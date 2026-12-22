<?php
use backend\models\admintools\StudentMergeService;
use yii\helpers\Html;

$table = $table ?? '';
$row = $row ?? [];

echo Html::encode(StudentMergeService::depLabel($table, $row));
