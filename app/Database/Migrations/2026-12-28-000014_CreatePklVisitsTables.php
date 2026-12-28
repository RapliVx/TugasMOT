<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePklVisitsTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'visit_date' => ['type' => 'DATE'],
            'teacher_id' => ['type' => 'INT', 'unsigned' => true],
            'supervisor_id' => ['type' => 'INT', 'unsigned' => true],
            'location' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'summary' => ['type' => 'TEXT'],
            'follow_up' => ['type' => 'TEXT', 'null' => true],
            'supervisor_feedback' => ['type' => 'TEXT', 'null' => true],
            'attachment_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'attachment_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'attachment_mime' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'status' => ['type' => 'ENUM', 'constraint' => ['draft', 'pending_supervisor', 'revision', 'completed'], 'default' => 'draft'],
            'version' => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['teacher_id', 'visit_date'], false, false, 'idx_pkl_visits_teacher_date');
        $this->forge->addKey(['supervisor_id', 'visit_date'], false, false, 'idx_pkl_visits_supervisor_date');
        $this->forge->addKey('status', false, false, 'idx_pkl_visits_status');
        $this->forge->addForeignKey('teacher_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('supervisor_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('pkl_visits', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'visit_id' => ['type' => 'INT', 'unsigned' => true],
            'student_id' => ['type' => 'INT', 'unsigned' => true],
        ]);
        $this->forge->addPrimaryKey(['visit_id', 'student_id']);
        $this->forge->addKey('student_id', false, false, 'idx_pkl_visit_students_student');
        $this->forge->addForeignKey('visit_id', 'pkl_visits', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('student_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('pkl_visit_students', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'visit_id' => ['type' => 'INT', 'unsigned' => true],
            'visit_version' => ['type' => 'INT', 'unsigned' => true],
            'signer_role' => ['type' => 'ENUM', 'constraint' => ['teacher', 'supervisor']],
            'signer_id' => ['type' => 'INT', 'unsigned' => true],
            'signer_name' => ['type' => 'VARCHAR', 'constraint' => 150],
            'signed_at' => ['type' => 'DATETIME'],
            'snapshot' => ['type' => 'LONGTEXT'],
            'signature_png' => ['type' => 'MEDIUMBLOB'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['visit_id', 'visit_version', 'signer_role'], 'uq_pkl_visit_sig_ver_role');
        $this->forge->addForeignKey('visit_id', 'pkl_visits', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('signer_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('pkl_visit_signatures', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'visit_id' => ['type' => 'INT', 'unsigned' => true],
            'actor_id' => ['type' => 'INT', 'unsigned' => true],
            'action' => ['type' => 'VARCHAR', 'constraint' => 32],
            'before_data' => ['type' => 'TEXT', 'null' => true],
            'after_data' => ['type' => 'TEXT', 'null' => true],
            'note' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['visit_id', 'id'], false, false, 'idx_pkl_visit_logs_visit');
        $this->forge->addForeignKey('visit_id', 'pkl_visits', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('actor_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('pkl_visit_logs', false, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('pkl_visit_logs', true);
        $this->forge->dropTable('pkl_visit_signatures', true);
        $this->forge->dropTable('pkl_visit_students', true);
        $this->forge->dropTable('pkl_visits', true);
    }
}
