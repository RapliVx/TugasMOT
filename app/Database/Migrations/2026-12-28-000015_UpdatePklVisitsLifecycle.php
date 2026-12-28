<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class UpdatePklVisitsLifecycle extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('pkl_visits')) {
            return;
        }

        if (! $this->db->fieldExists('agenda', 'pkl_visits')) {
            $this->forge->addColumn('pkl_visits', [
                'agenda' => [
                    'type' => 'TEXT',
                    'null' => true,
                    'after' => 'location',
                ],
            ]);
        }

        $this->forge->modifyColumn('pkl_visits', [
            'summary' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'status' => [
                'type' => 'ENUM',
                'constraint' => ['scheduled', 'draft', 'pending_supervisor', 'revision', 'completed'],
                'default' => 'scheduled',
            ],
        ]);
    }

    public function down(): void
    {
        if (! $this->db->tableExists('pkl_visits')) {
            return;
        }

        $this->db->table('pkl_visits')->where('status', 'scheduled')->update(['status' => 'draft']);
        $this->db->table('pkl_visits')->where('summary IS NULL', null, false)->update(['summary' => '']);

        $this->forge->modifyColumn('pkl_visits', [
            'summary' => [
                'type' => 'TEXT',
                'null' => false,
            ],
            'status' => [
                'type' => 'ENUM',
                'constraint' => ['draft', 'pending_supervisor', 'revision', 'completed'],
                'default' => 'draft',
            ],
        ]);

        if ($this->db->fieldExists('agenda', 'pkl_visits')) {
            $this->forge->dropColumn('pkl_visits', 'agenda');
        }
    }
}
