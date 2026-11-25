<?php

namespace console\jobs;

use Yii;

/**
 * Class FlushCache.
 *
 * Ночное обслуживание: сброс кэша приложения,
 * схемы БД и файлов кэша во всех runtime.
 */
class FlushCache extends \yii\base\BaseObject implements \yii\queue\JobInterface
{
    /**
     * @param \yii\queue\Queue $queue
     */
    public function execute($queue)
    {
        // 1. Полный сброс кэша приложения (ключи, категории)
        try {
            Yii::$app->cache->flush();
        } catch (\Throwable $e) {
            Yii::error('Cache flush failed: ' . $e->getMessage(), __METHOD__);
            return;
        }

        // 2. Сброс схемы БД (важно при изменениях таблиц)
        try {
            if (Yii::$app->has('db')) {
                Yii::$app->db->schema->refresh();
            }
        } catch (\Throwable $e) {
            Yii::error('Schema refresh failed: ' . $e->getMessage(), __METHOD__);
            return;
        }

        // 3. Очистка файлов кэша представлений и схемы во всех runtime
        $base = dirname(Yii::getAlias('@console')); // корень проекта: /var/www/html

        foreach (['frontend', 'backend', 'api', 'console'] as $app) {
            $runtimePath = "$base/$app/runtime/cache";

            if (!is_dir($runtimePath)) {
                continue;
            }

            foreach (array_merge(
                         glob("$runtimePath/*.html") ?: [],
                         glob("$runtimePath/schema-*") ?: []
                     ) as $file) {
                if (!@unlink($file)) {
                    Yii::error("Failed to delete cache file: $file", __METHOD__);
                }
            }
        }
    }
}
