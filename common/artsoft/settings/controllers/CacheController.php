<?php

namespace artsoft\settings\controllers;

use artsoft\controllers\admin\BaseController;
use artsoft\helpers\ArtHelper;
use Yii;

/**
 * CacheController implements Flush Cache page.
 *
 * @author Taras Makitra <makitrataras@gmail.com>
 */
class CacheController extends BaseController
{

    /**
     * @inheritdoc
     */
    public $enableOnlyActions = ['flush'];

    public function actionFlush()
    {

        $frontendAssetPath = Yii::getAlias('@frontend') . '/web/assets/';
        $backendAssetPath = Yii::getAlias('@backend') . '/web/assets/';

        $frontendRuntimePath = Yii::getAlias('@frontend') . '/runtime/cache/';
        $backendRuntimePath = Yii::getAlias('@backend') . '/runtime/cache/';

        ArtHelper::recursiveDelete($frontendAssetPath);
        ArtHelper::recursiveDelete($backendAssetPath);

        ArtHelper::recursiveDelete($frontendRuntimePath);
        ArtHelper::recursiveDelete($backendRuntimePath);

        if (!is_dir($frontendAssetPath)) {
            @mkdir($frontendAssetPath);
        }

        if (!is_dir($backendAssetPath)) {
            @mkdir($backendAssetPath);
        }

        if (!is_dir($frontendRuntimePath)) {
            @mkdir($frontendRuntimePath);
        }

        if (!is_dir($backendRuntimePath)) {
            @mkdir($backendRuntimePath);
        }

        if ($this->cache_flush()) {
            Yii::$app->session->setFlash('success', Yii::t('art', 'Cache has been flushed.'));
        } else {
            Yii::$app->session->setFlash('error', Yii::t('art', 'Failed to flush cache.'));
        }

        return Yii::$app->getResponse()->redirect(Yii::$app->getRequest()->referrer);
    }

    protected function cache_flush()
    {
        // 1. Полный сброс кэша приложения (ключи, категории)
        try {
            Yii::$app->cache->flush();
        } catch (\Throwable $e) {
            Yii::error('Cache flush failed: ' . $e->getMessage(), __METHOD__);
            return false;
        }

        // 2. Сброс схемы БД (важно при изменениях таблиц)
        try {
            if (Yii::$app->has('db')) {
                Yii::$app->db->schema->refresh();
            }
        } catch (\Throwable $e) {
            Yii::error('Schema refresh failed: ' . $e->getMessage(), __METHOD__);
            return false;
        }

        // 3. Очистка файлов кэша представлений и схемы (если они лежат на диске)
        $runtimePath = Yii::getAlias('@runtime/cache');
        if (is_dir($runtimePath)) {
            foreach (glob("$runtimePath/*.html") as $file) {
                if (!unlink($file)) {
                    Yii::error("Failed to delete cache file: $file", __METHOD__);
                    return false;
                }
            }
            foreach (glob("$runtimePath/schema-*") as $file) {
                if (!unlink($file)) {
                    Yii::error("Failed to delete cache file: $file", __METHOD__);
                    return false;
                }
            }
        }

        return true;
    }

}
