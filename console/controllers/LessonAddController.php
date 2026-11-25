<?php

namespace console\controllers;

use common\models\education\LessonItems;
use common\models\education\LessonProgress;
use common\models\routine\Routine;
use common\models\schedule\SubjectScheduleConfirm;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Query;
use yii\helpers\ArrayHelper;
use yii\helpers\Console;

/**
 * Разовое заполнение занятий за период, когда не работал крон LessonAddTask.
 *
 * Примеры запуска:
 *   php yii lesson-add/fill 1738368000 1738454400 --dryRun   # посмотреть, без записи
 *   php yii lesson-add/fill 1738368000 1738454400            # боевой прогон
 *   php yii lesson-add/fill 2026-11-01 2026-11-15 --dryRun           # можно датами Y-m-d
 */
class LessonAddController extends Controller
{
    /**
     * @var bool показать план без записи в БД
     */
    public $dryRun = false;

    /**
     * @var bool прерывать прогон на первой ошибке (по умолчанию — продолжаем)
     */
    public $stopOnError = false;

    public function options($actionID)
    {
        return array_merge(parent::options($actionID), ['dryRun', 'stopOnError']);
    }

    /**
     * @param string|int $from дата начала (Y-m-d) или unix timestamp
     * @param string|int $to   дата конца (Y-m-d) или unix timestamp
     */
    public function actionFill($from, $to)
    {
        $fromTs = is_numeric($from) ? (int)$from : strtotime($from . ' 00:00:00');
        $toTs = is_numeric($to) ? (int)$to : strtotime($to . ' 00:00:00');

        if ($fromTs === false || $toTs === false) {
            $this->stderr("Некорректная дата. Формат: Y-m-d или unix timestamp.\n", Console::FG_RED);
            return ExitCode::DATAERR;
        }
        if ($fromTs > $toTs) {
            $this->stderr("Дата начала больше даты конца.\n", Console::FG_RED);
            return ExitCode::DATAERR;
        }

        $days = [];
        for ($ts = $fromTs; $ts <= $toTs; $ts += 86400) {
            // страховка от перевода часов: всегда работаем с 00:00 суток
            $days[] = strtotime(date('Y-m-d', $ts) . ' 00:00:00');
        }

        $this->stdout("Период: " . date('d.m.Y', $fromTs) . " — " . date('d.m.Y', $toTs)
            . " (дней: " . count($days) . ($this->dryRun ? ", DRY-RUN" : "") . ")\n", Console::BOLD);

        $stats = ['processed' => 0, 'skipped' => 0, 'errors' => 0];
        $time = microtime(true);

        foreach ($days as $i => $ts) {
            $label = sprintf('[%d/%d] %s', $i + 1, count($days), date('d.m.Y', $ts));

            try {
                if (Routine::isHolidays($ts)) { // Пропускаем каникулы
                    $this->stdout("{$label}: каникулы — пропущено\n", Console::FG_YELLOW);
                    $stats['skipped']++;
                    continue;
                }
                if (Routine::isCelebrations($ts)) { // Пропускаем праздники
                    $this->stdout("{$label}: праздник — пропущено\n", Console::FG_YELLOW);
                    $stats['skipped']++;
                    continue;
                }

                if ($this->dryRun) {
                    $count = $this->countPlanned($ts);
                    $this->stdout("{$label}: dry-run, будет создано занятий: {$count}\n");
                    $stats['processed']++;
                    continue;
                }

                $created = $this->runDay($ts);
                $this->stdout("{$label}: создано занятий {$created}\n");
                $stats['processed']++;
            } catch (\Throwable $e) {
                $stats['errors']++;
                $this->stderr("{$label}: ОШИБКА — {$e->getMessage()}\n", Console::FG_RED);
                Yii::error("LessonAdd fill {$label}: {$e->getMessage()}", 'console\LessonAdd');
                if ($this->stopOnError) {
                    break;
                }
            }
        }

        $elapsed = round(microtime(true) - $time, 1);
        $this->stdout("\nГотово за {$elapsed} с. Дней обработано: {$stats['processed']}, "
            . "пропущено: {$stats['skipped']}, ошибок: {$stats['errors']}\n", Console::BOLD);

        return $stats['errors'] > 0 ? ExitCode::UNSPECIFIED : ExitCode::OK;
    }
    /**
     * Подсчёт занятий для dry-run — та же выборка, что и в runDay().
     */
    protected function countPlanned($timestamp_in)
    {
        $teachersIds = $this->getTeachersIds($timestamp_in);
        if (empty($teachersIds)) {
            return 0; // нет согласованных расписаний — занятий не будет
        }
        $rows = $this->activeQuery($timestamp_in, $timestamp_in + 86399, $teachersIds);
        return count($rows);
    }

    /**
     * Общая выборка согласованных расписаний минус больничные.
     */
    protected function getTeachersIds($timestamp_in)
    {
        $plan_year = \artsoft\helpers\ArtHelper::getStudyYearDefault();

        $teachersIds = SubjectScheduleConfirm::find()
            ->select('teachers_id')
            ->where(['=', 'confirm_status', SubjectScheduleConfirm::STATUS_ACTIVE])
            ->andWhere(['=', 'plan_year', $plan_year])
            ->column();

        $usersDisorderIds = Routine::isDisorderUsers($timestamp_in);
        $teachersDisorderIds = (new Query())->from('teachers_view')
            ->select('teachers_id')
            ->where(['user_id' => $usersDisorderIds])
            ->column();

        return array_diff($teachersIds, $teachersDisorderIds);
    }

    /**
     * Логика одного дня — копия LessonAddTask::execute() (задача разовая).
     * @return int количество созданных занятий
     */
    protected function runDay($timestamp_in)
    {
        $timestamp_out = $timestamp_in + 86399;
        $plan_year = \artsoft\helpers\ArtHelper::getStudyYearDefault();
        $created = 0;

        // находим только согласованные расписания
        $teachersIds = $this->getTeachersIds($timestamp_in);;
        // находим все занятия согласно согласованным расписаниям
        $active = $this->activeQuery($timestamp_in, $timestamp_out, $teachersIds);
        $active = ArrayHelper::index($active, null, ['subject_sect_studyplan_id']);

        $lesson_items = (new Query())->from('lesson_items')
            ->where(['=', 'lesson_date', $timestamp_in])
            ->all();
        $lesson_items = ArrayHelper::index($lesson_items, null, ['subject_sect_studyplan_id', 'studyplan_subject_id']);

        foreach ($active as $subject_sect_studyplan_id => $data) {
            if ($subject_sect_studyplan_id != 0) {
                if ($model = $this->setLesson($data[0], $lesson_items, 0, $subject_sect_studyplan_id, $timestamp_in)) {
                    $created++;
                    foreach ($data as $item => $dataItem) {
                        $this->setProgress($model, $dataItem);
                    }
                }
            } else {
                foreach ($data as $item => $dataItem) {
                    if ($model = $this->setLesson($dataItem, $lesson_items, $dataItem['studyplan_subject_id'], 0, $timestamp_in, $dataItem['teachers_id'])) {
                        $created++;
                        $this->setProgress($model, $dataItem);
                    }
                }
            }
        }

        return $created;
    }

    protected function activeQuery($timestamp_in, $timestamp_out = null, $teachersIds = [])
    {
        $timestamp_out = $timestamp_out ?? ($timestamp_in + 86399);
        if (empty($teachersIds)) {
            return []; // пустой список преподавателей — заведомо пустая выборка
        }
        return (new Query())->from('activities_schedule_studyplan_view')
            ->select('teachers_id, studyplan_subject_id, subject_sect_studyplan_id, datetime_in, datetime_out, auditory_id')
            ->distinct()
            ->where(['between', 'datetime_in', $timestamp_in, $timestamp_out])
            ->andWhere(['teachers_id' => $teachersIds])
            ->andWhere(['direction_id' => 1000])
            ->andWhere(['status' => 1])
            ->andWhere(['studyplan_subject_status' => 1])
            ->orderBy('subject_sect_studyplan_id')
            ->all();
    }

    protected function setProgress($model, $dataItem)
    {
        $model_th = new LessonProgress();
        $model_th->lesson_items_id = $model->id;
        $model_th->studyplan_subject_id = $dataItem['studyplan_subject_id'];
        // $model_th->lesson_mark_id = 1017;
        try {
            return $model_th->save(false);
        } catch (\yii\db\Exception $e) {
            // уникальный индекс (lesson_items_id, studyplan_subject_id) — дубль пропускаем
            if ($e->getCode() == 23505) { // unique_violation (PostgreSQL)
                return false;
            }
            throw $e;
        }
    }

    protected function setLesson($data, $lesson_items, $studyplan_subject_id, $subject_sect_studyplan_id, $timestamp_in, $teachers_id = null)
    {
        if (!isset($lesson_items[$subject_sect_studyplan_id][$studyplan_subject_id])) {
            $model = new LessonItems();
            $model->subject_sect_studyplan_id = $subject_sect_studyplan_id;
            $model->studyplan_subject_id = $studyplan_subject_id;
            $model->lesson_test_id = 1000;
            $model->lesson_date = Yii::$app->formatter->asDate($timestamp_in, 'php:d.m.Y');
            $model->datetime_in = $data['datetime_in'] ?? null;
            $model->datetime_out = $data['datetime_out'] ?? null;
            $model->auditory_id = $data['auditory_id'] ?? null;
            if ($teachers_id != null) {
                $model->teachers_id = $teachers_id;
            } else {
                $model->teachers_id = $data['teachers_id'] ?? null;
            }
            try {
                return $model->save(false) ? $model : false;
            } catch (\yii\db\Exception $e) {
                if ($e->getCode() == 23505) { // запись уже есть — дубль пропускаем
                    return false;
                }
                throw $e;
            }
        }
        return false;
    }

}
