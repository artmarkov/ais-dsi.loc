<?php

use artsoft\widgets\ActiveForm;
use kartik\date\DatePicker;

/* @var $this yii\web\View */
/* @var $form artsoft\widgets\ActiveForm */
/* @var $model_date */
?>

<?php
$form = ActiveForm::begin([
    'id' => 'execution-search',
    'validateOnBlur' => false,
])
?>
    <div class="execution-search">
        <div class="panel">
            <div class="panel-body">
                <div class="row">
                    <div class="col-sm-12">
                        <?php
                        if(\artsoft\Art::isBackend()) {
                            echo $form->field($model_date, 'teachers_id')->widget(\kartik\select2\Select2::class, [
                                'data' => \artsoft\helpers\RefBook::find('teachers_fio', 1)->getList(),
                                'options' => [
                                    'onchange'=>'js: $(this).closest("form").submit()',
                                    'placeholder' => Yii::t('art', 'Select...'),
                                ],
                                'pluginOptions' => [
                                    'allowClear' => true
                                ],
                            ])->label(Yii::t('art/teachers', 'Teacher'));
                        }
                        ?>
                        <?= $form->field($model_date, "date_in")->widget(DatePicker::class, [
                                'type' => \kartik\date\DatePicker::TYPE_INPUT,
                                'options' => ['placeholder' => ''],
                                'convertFormat' => true,
                                'pluginOptions' => [
                                    'format' => 'MM.yyyy',
                                    'autoclose' => true,
                                    'minViewMode' => 1,
                                    'todayBtn' => 'linked',
                                    'todayHighlight' => true,
                                    'orientation' => 'bottom',
                                ],
                                'pluginEvents' => ['changeDate' => "function(e){
                           $(e.target).closest('form').submit();
                        }"]
                            ]
                        )->label('Месяц и год');
                        ?>
                        <?= $form->field($model_date, 'view_flag')->radioList([0 => 'все', 1 => 'только заполненные', 2 => 'только проблемные'],[
                            'disabled' => false,
                            'onchange' => 'js: $(this).closest("form").submit()',
                        ])->label('Показать журналы'); ?>
                        <?= $form->field($model_date, 'disorder_flag')->checkbox([
                            'disabled' => false,
                            'onchange' => 'js: $(this).closest("form").submit()',
//                                'options' => [\artsoft\helpers\ArtHelper::getStudyYearDefault() => ['Selected' =>  true ],
//                                ],
                        ])->label('скрыть занятия преподавателей на больничном'); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php ActiveForm::end(); ?>

