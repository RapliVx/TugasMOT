<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPklRolesAndAssignments extends Migration
{
    public function up(): void
    {
        $this->forge->modifyColumn('users', ['role' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'student']]);
        $this->forge->addColumn('users', [
            'teacher_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'supervisor_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'is_coordinator' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
        ]);
        $this->db->query('ALTER TABLE users ADD INDEX idx_users_teacher (teacher_id), ADD INDEX idx_users_supervisor (supervisor_id), ADD CONSTRAINT fk_users_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE RESTRICT, ADD CONSTRAINT fk_users_supervisor FOREIGN KEY (supervisor_id) REFERENCES users(id) ON DELETE RESTRICT');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE users DROP FOREIGN KEY fk_users_teacher, DROP FOREIGN KEY fk_users_supervisor');
        $this->forge->dropColumn('users', ['teacher_id', 'supervisor_id', 'is_coordinator']);
        // Keep VARCHAR: reverting to the old ENUM would truncate the new roles.
    }
}
