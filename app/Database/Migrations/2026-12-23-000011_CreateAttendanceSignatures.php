<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAttendanceSignatures extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'attendance_id' => ['type' => 'INT', 'unsigned' => true],
            'signer_id' => ['type' => 'INT', 'unsigned' => true],
            'signer_name' => ['type' => 'VARCHAR', 'constraint' => 150],
            'signed_at' => ['type' => 'DATETIME'],
            'attendance_version' => ['type' => 'INT', 'unsigned' => true],
            'snapshot' => ['type' => 'TEXT'],
            'signature_png' => ['type' => 'MEDIUMBLOB'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['attendance_id', 'attendance_version'], 'uq_attendance_signature_version');
        $this->forge->addForeignKey('attendance_id', 'attendances', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('signer_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('attendance_signatures', false, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('attendance_signatures');
    }
}
