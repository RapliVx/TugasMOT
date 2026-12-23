<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePklComments extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'INT', 'unsigned' => true],
            'actor_id' => ['type' => 'INT', 'unsigned' => true],
            'actor_role' => ['type' => 'VARCHAR', 'constraint' => 20],
            'journal_date' => ['type' => 'DATE'],
            'body' => ['type' => 'TEXT'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['user_id', 'journal_date']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('actor_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('pkl_comments', false, ['ENGINE' => 'InnoDB']);
    }
    public function down(): void { $this->forge->dropTable('pkl_comments'); }
}
