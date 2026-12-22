<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAttendanceTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'INT', 'unsigned' => true],
            'attendance_date' => ['type' => 'DATE'],
            'type' => ['type' => 'VARCHAR', 'constraint' => 10],
            'status' => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'pending'],
            'check_in_at' => ['type' => 'DATETIME', 'null' => true],
            'reason' => ['type' => 'TEXT', 'null' => true],
            'admin_note' => ['type' => 'TEXT', 'null' => true],
            'created_by' => ['type' => 'INT', 'unsigned' => true],
            'reviewed_by' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'reviewed_at' => ['type' => 'DATETIME', 'null' => true],
            'version' => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['user_id', 'attendance_date'], 'uq_attendance_user_date');
        $this->forge->addKey(['attendance_date', 'status']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('reviewed_by', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('attendances', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'attendance_id' => ['type' => 'INT', 'unsigned' => true],
            'actor_id' => ['type' => 'INT', 'unsigned' => true],
            'action' => ['type' => 'VARCHAR', 'constraint' => 20],
            'before_data' => ['type' => 'TEXT', 'null' => true],
            'after_data' => ['type' => 'TEXT'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['attendance_id', 'id']);
        $this->forge->addForeignKey('attendance_id', 'attendances', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('actor_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('attendance_logs', false, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('attendance_logs');
        $this->forge->dropTable('attendances');
    }
}
