<?php

namespace console\controllers;

use artsoft\fileinput\models\FileManager;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\helpers\FileHelper;

/**
 * Чистка файлового хранилища:
 *  1) сироты с отрицательным item_id (брошенные формы) старше grace-периода;
 *  2) физические файлы в uploads без записи в БД старше grace-периода.
 *
 * Репетиция без удаления:  php yii file-manager-cleanup --dryRun
 */
class FileManagerCleanupController extends Controller
{
    /**
     * Сколько секунд держать сироту перед удалением
     * @var int
     */
    public $gracePeriod = 86400;

    /**
     * Только показать, что будет удалено, ничего не трогать
     * @var bool
     */
    public $dryRun = false;

    public function actionIndex()
    {
        $this->deleteDbOrphans();
        $this->deleteOrphanFiles();

        return ExitCode::OK;
    }
    public function options($actionID)
    {
        return array_merge(parent::options($actionID), ['dryRun', 'gracePeriod']);
    }
    /**
     * Шаг 1: записи с отрицательным item_id старше grace-периода.
     * delete() через beforeDelete подчищает и физический файл.
     */
    private function deleteDbOrphans()
    {
        $orphans = FileManager::find()
            ->where(['<', 'item_id', 0])
            ->andWhere(['<', 'created_at', time() - $this->gracePeriod])
            ->all();

        $this->stdout("DB orphans: " . count($orphans) . "\n");
        foreach ($orphans as $model) {
            $this->stdout("  - record #{$model->id} [{$model->class}] {$model->name}\n");
            if (!$this->dryRun) {
                $model->delete();
            }
        }
    }

    /**
     * Шаг 2: физические файлы, для которых нет записи в БД.
     * Важно: выполняется ПОСЛЕ шага 1 — иначе бы убивало файлы
     * свежезагруженных несохранённых форм.
     */
    private function deleteOrphanFiles()
    {
        $baseDir = FileManager::getAbsoluteDir();
        if (!is_dir($baseDir)) {
            $this->stdout("Uploads dir not found: {$baseDir}\n");
            return;
        }

        // все имена, известные БД, одним запросом
        $known = FileManager::find()
            ->select('name')
            ->column();
        $known = array_flip($known); // name => true

        $candidates = [];
        foreach (FileHelper::findFiles($baseDir) as $file) {
            // служебные каталоги (_errors и подобные) не чистим никогда
            if (strpos(str_replace($baseDir, '', $file), DIRECTORY_SEPARATOR . '_errors' . DIRECTORY_SEPARATOR) !== false) {
                continue;
            }
            $name = basename($file);
            if (isset($known[$name])) {
                continue; // запись есть — живой файл
            }
            $mtime = filemtime($file);
            if ($mtime > time() - $this->gracePeriod) {
                continue; // слишком свежий — возможно, загрузка в процессе
            }
            $candidates[$file] = $mtime;
        }

        $this->stdout("Orphan files: " . count($candidates) . "\n");
        foreach ($candidates as $file => $mtime) {
            $this->stdout("  - {$file} (mtime " . date('Y-m-d H:i', $mtime) . ")\n");
            if (!$this->dryRun) {
                @unlink($file);
            }
        }

        // подчистить опустевшие папки классов
        if (!$this->dryRun) {
            foreach (glob($baseDir . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) as $dir) {
                if (basename($dir) === '_errors') {
                    continue;
                }
                @rmdir($dir); // сработает только если папка пуста
            }
        }
    }
}
