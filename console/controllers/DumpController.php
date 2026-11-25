<?php
namespace console\controllers;

use artsoft\dbmanager\models\Db;
use Yii;
use yii\console\Controller;
use yii\helpers\FileHelper;

/**
 * DumpController
 */
class DumpController extends Controller
{
    public function actionIndex()
    {
        $model = new Db();
        $module = Yii::$app->getModule('dbmanager');
        $path = Yii::getAlias($module->dumpPath);

        if (!is_dir($path)) {
            FileHelper::createDirectory($path, 0775, true);
        }
        $path = FileHelper::normalizePath(Yii::getAlias($path));
        if (file_exists($path)) {
            if (is_dir($path)) {
                if (is_writable($path)) {
                    $fileName = 'dump_' . date('Y_m_d_H_i_s') . '.tar';
                    $filePath = $path . DIRECTORY_SEPARATOR . $fileName;
                    $db = Yii::$app->getDb();
                    if ($db) {
                        $command = $model->makeExportComand($db, $filePath);
//                         print_r($command); die();
                        exec($command);
//                        $command = $model->makeImportComand($db, $filePath, 'postgres_last');
//                        exec($command);
                    }
                }
            }
        }
    }
}