<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddHolidaysAndAnnouncementsTables extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('auth_version', 'users')) {
            $this->forge->addColumn('users', [
                'auth_version' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'   => true,
                    'default'    => 0,
                    'after'      => 'is_active',
                ],
            ]);
        }

        $this->forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'holiday_date' => ['type' => 'DATE'],
            'name' => ['type' => 'VARCHAR', 'constraint' => 150],
            'created_by' => ['type' => 'INT', 'unsigned' => true],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('holiday_date', 'uq_holidays_date');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('holidays', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 150],
            'body' => ['type' => 'TEXT'],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_by' => ['type' => 'INT', 'unsigned' => true],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['is_active', 'created_at']);
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('announcements', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'setting_key' => ['type' => 'VARCHAR', 'constraint' => 100],
            'setting_value' => ['type' => 'TEXT'],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('setting_key');
        $this->forge->createTable('settings', false, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('settings', true);
        $this->forge->dropTable('announcements', true);
        $this->forge->dropTable('holidays', true);
        if ($this->db->fieldExists('auth_version', 'users')) {
            $this->forge->dropColumn('users', 'auth_version');
        }
    }
}
