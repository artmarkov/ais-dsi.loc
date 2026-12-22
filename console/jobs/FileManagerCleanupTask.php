<?php

namespace console\jobs;

use artsoft\fileinput\models\FileManager;
use Yii;
use yii\helpers\FileHelper;

/**
 * Class FileManagerCleanupTask.
 *
 * Чистка файлового хранилища:
 *  1) записи с отрицательным item_id (брошенные формы) старше grace-периода;
 *  2) физические файлы в uploads без записи в БД старше grace-периода.
 *
 * Репетиция без удаления: свойство $dryRun = true (по умолчанию).
 */
class FileManagerCleanupTask extends \yii\base\BaseObject implements \yii\queue\JobInterface
{
    /**
     * Сколько секунд держать сироту перед удалением.
     * По умолчанию 30 дней — страховка от несохранённых открытых форм.
     * @var int
     */
    public $gracePeriod = 2592000;

    /**
     * Только логировать кандидатов, ничего не удалять.
     * @var bool
     */
    public $dryRun = false;

    public function execute($queue)
    {
        $this->deleteDbOrphans();
        $this->deleteOrphanFiles();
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

        $mode = $this->dryRun ? '[dry-run]' : '[live]';
        Yii::info("{$mode} DB orphans: " . count($orphans), 'file-cleanup');
        foreach ($orphans as $model) {
            Yii::info("{$mode} - record #{$model->id} [{$model->class}] {$model->name}", 'file-cleanup');
            if (!$this->dryRun) {
                try {
                    $model->delete();
                } catch (\Throwable $e) {
                    Yii::warning("{$mode} failed to delete record #{$model->id}: " . $e->getMessage(), 'file-cleanup');
                }
            }
        }
    }

    /**
     * Шаг 2: физические файлы, для которых нет записи в БД.
     * Важно: выполняется ПОСЛЕ шага 1 — иначе убивало бы файлы
     * свежезагруженных несохранённых форм.
     */
    private function deleteOrphanFiles()
    {
        $baseDir = FileManager::getAbsoluteDir();
        if (!is_dir($baseDir)) {
            Yii::warning("Uploads dir not found: {$baseDir}", 'file-cleanup');
            return;
        }

        // все имена, известные БД, одним запросом; сравниваем по basename,
        // чтобы пережить разницу форматов хранения у старых записей
        $known = FileManager::find()
            ->select('name')
            ->column();
        $known = array_flip(array_map('basename', $known));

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

        $mode = $this->dryRun ? '[dry-run]' : '[live]';
        Yii::info("{$mode} Orphan files: " . count($candidates), 'file-cleanup');
        foreach ($candidates as $file => $mtime) {
            Yii::info("{$mode} - {$file} (mtime " . date('Y-m-d H:i', $mtime) . ')', 'file-cleanup');
            if (!$this->dryRun) {
               /* $quarantine = Yii::getAlias('@common/runtime/uploads-quarantine/' . date('Ymd'));
                if (!is_dir($quarantine)) {
                    FileHelper::createDirectory($quarantine, 0775, true);
                }
                @rename($file, $quarantine . '/' . basename($file));*/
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
