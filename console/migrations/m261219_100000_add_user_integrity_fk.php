<?php


class m261219_100000_add_user_integrity_fk extends \artsoft\db\BaseMigration
{
    public function safeUp()
    {
        $constraints = [
            ['public.students', 'user_common_id', 'public.user_common', 'fk_students_user_common'],
            ['public.parents', 'user_common_id', 'public.user_common', 'fk_parents_user_common'],
            ['public.document', 'user_common_id', 'public.user_common', 'fk_document_user_common'],
            ['public.users_attendlog', 'user_common_id', 'public.user_common', 'fk_users_attendlog_user_common'],
            ['public.entrant', 'student_id', 'public.students', 'fk_entrant_student'],
            ['public.entrant_preregistrations', 'student_id', 'public.students', 'fk_entrant_preregistrations_student'],
            ['public.student_dependence', 'student_id', 'public.students', 'fk_student_dependence_student'],
            ['public.student_dependence', 'parent_id', 'public.parents', 'fk_student_dependence_parent'],
        ];

        foreach ($constraints as [$table, $col, $refTable, $name]) {
            // NOT VALID: мгновенно, без полной проверки таблицы
            $this->execute(
                "ALTER TABLE {$table} ADD CONSTRAINT {$name}
                 FOREIGN KEY ({$col}) REFERENCES {$refTable}(id)
                 ON DELETE RESTRICT NOT VALID"
            );
            // Валидация отдельно — короткая блокировка, проверка идёт без блокировки записи
            $this->execute("ALTER TABLE {$table} VALIDATE CONSTRAINT {$name}");
        }
    }

    public function safeDown()
    {
        foreach ([
                     'fk_student_dependence_parent', 'fk_student_dependence_student',
                     'fk_entrant_preregistrations_student', 'fk_entrant_student',
                     'fk_users_attendlog_user_common', 'fk_document_user_common',
                     'fk_parents_user_common', 'fk_students_user_common',
                 ] as $name) {
            $this->execute("ALTER TABLE public." . ($name === 'fk_student_dependence_parent' || $name === 'fk_student_dependence_student' ? 'student_dependence' : str_replace(['fk_students_', 'fk_parents_', 'fk_document_', 'fk_users_attendlog_', 'fk_entrant_preregistrations_', 'fk_entrant_'], '', $name)) . " DROP CONSTRAINT IF EXISTS {$name}");
        }
    }
}
