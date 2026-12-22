<?php


class m260427_171118_add_new_job extends \artsoft\db\BaseMigration
{
    public function up()
    {
        $this->insert('{{%queue_schedule}}', ['class' => 'console\jobs\SchoolplanActivityTask', 'title' => 'Уведомления исполнителям модуля "Планировщик мероприятия"', 'content' => 'Рассылает исполнителям содержание работы и срок выполнения', 'cron_expression' => '0 7 * * *', 'priority' => 1024 ,'created_at' => time(), 'updated_at' => time(), 'created_by' => 10000, 'updated_by' => 10000]);
        $this->insert('{{%queue_schedule}}', ['class' => 'console\jobs\AfishaMailTask', 'title' => 'Уведомления разработчикам афиш и программ "План работы школы"', 'content' => 'Рассылает исполнителям список мероприятий, где требуется афиша и программа', 'cron_expression' => '0 8 * * *', 'priority' => 1024 ,'created_at' => time(), 'updated_at' => time(), 'created_by' => 10000, 'updated_by' => 10000]);
        $this->insert('{{%queue_schedule}}', ['class' => 'console\jobs\DeactivateTask', 'title' => 'Деактивация учеников и родителей без активных учебных планов', 'content' => 'Деактивация учеников без активных учебных планов и родителей, у которых ни один ребёнок не имеет активных учебных планов.', 'cron_expression' => '0 5 1 * *', 'priority' => 1024 ,'created_at' => time(), 'updated_at' => time(), 'created_by' => 10000, 'updated_by' => 10000]);
        $this->insert('{{%queue_schedule}}', ['class' => 'console\jobs\FileManagerCleanupTask', 'title' => 'Чистка файлового хранилища', 'content' => 'Чистка файлового хранилища: записи с отрицательным item_id (брошенные формы) старше grace-периода и физические файлы в uploads без записи в БД старше grace-периода', 'cron_expression' => '30 2 * * *', 'priority' => 1024 ,'created_at' => time(), 'updated_at' => time(), 'created_by' => 10000, 'updated_by' => 10000]);
        $this->insert('{{%queue_schedule}}', ['class' => 'console\jobs\DeleteTask', 'title' => 'Удаление «пустых» учеников и родителей', 'content' => 'Удаление «пустых» учеников и родителей: учеников без учебных планов, entrant-истории и preregistrations; родителей, у которых ни один ребёнок не имеет планов/entrant-истории. Удаляются только учётки в статусе INACTIVE (onlyInactive = true по умолчанию) активных пользователей джоба не трогает никогда. Репетиция без удаления: свойство $dryRun = true (по умолчанию). Деактивация кандидатов — отдельная операция (DeactivateController)', 'cron_expression' => '55 3 1 * *', 'priority' => 1024 ,'created_at' => time(), 'updated_at' => time(), 'created_by' => 10000, 'updated_by' => 10000]);
    }

    public function down()
    {
        $this->delete('{{%queue_schedule}}', ['class' => 'console\jobs\DeleteTask']);
        $this->delete('{{%queue_schedule}}', ['class' => 'console\jobs\FileManagerCleanupTask']);
        $this->delete('{{%queue_schedule}}', ['class' => 'console\jobs\DeactivateTask']);
        $this->delete('{{%queue_schedule}}', ['class' => 'console\jobs\AfishaMailTask']);
        $this->delete('{{%queue_schedule}}', ['class' => 'console\jobs\SchoolplanActivityTask']);
    }
}
