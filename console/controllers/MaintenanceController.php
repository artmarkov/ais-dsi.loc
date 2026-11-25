<?php

namespace console\controllers;

use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Ночное обслуживание проекта.
 *
 * Пример запуска: php yii maintenance/flush
 */
class MaintenanceController extends Controller
{
    /**
     * Полный сброс кэша: приложение, схема БД, файлы runtime.
     *
     * @return int
     */
    public function actionFlush(): int
    {
        $this->stdout("[" . date('Y-m-d H:i:s') . "] Start cache flush\n");

        // 1. Полный сброс кэша приложения
        try {
            Yii::$app->cache->flush();
            $this->stdout("App cache flushed\n");
        } catch (\Throwable $e) {
            Yii::error('Cache flush failed: ' . $e->getMessage(), __METHOD__);
            $this->stderr('FAIL: ' . $e->getMessage() . "\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }

        // 2. Сброс схемы БД (важно при изменениях таблиц)
        try {
            if (Yii::$app->has('db')) {
                Yii::$app->db->schema->refresh();
                $this->stdout("DB schema refreshed\n");
            }
        } catch (\Throwable $e) {
            Yii::error('Schema refresh failed: ' . $e->getMessage(), __METHOD__);
            $this->stderr('FAIL: ' . $e->getMessage() . "\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }

        // 3. Очистка файлов кэша представлений и схемы во всех runtime
        $base = dirname(Yii::getAlias('@console'));
        $ok = true;

        foreach (['frontend', 'backend', 'api'] as $app) {
            $runtimePath = "$base/$app/runtime/cache";

            if (!is_dir($runtimePath)) {
                $this->stdout("Skip: $runtimePath not found\n");
                continue;
            }

            foreach (array_merge(
                         glob("$runtimePath/*.html") ?: [],
                         glob("$runtimePath/schema-*") ?: []
                     ) as $file) {
                if (!@unlink($file)) {
                    Yii::error("Failed to delete cache file: $file", __METHOD__);
                    $this->stderr("FAIL: cannot delete $file\n");
                    $ok = false;
                }
            }
        }

        if (!$ok) {
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout("[" . date('Y-m-d H:i:s') . "] Cache flush done\n");
        return ExitCode::OK;
    }
}
