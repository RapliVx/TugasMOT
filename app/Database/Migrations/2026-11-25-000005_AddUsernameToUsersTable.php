<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddUsernameToUsersTable extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('username', 'users')) {
            $this->forge->addColumn('users', [
                'username' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 60,
                    'null'       => true,
                    'after'      => 'name',
                ],
            ]);

            $this->db->query('ALTER TABLE `users` ADD UNIQUE INDEX `uq_users_username` (`username`)');
        }

        $users = $this->db->table('users')
            ->select('id, email, username')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $used = [];
        foreach ($users as $row) {
            if (! empty($row['username'])) {
                $used[mb_strtolower((string) $row['username'])] = true;
            }
        }

        foreach ($users as $row) {
            if (! empty($row['username'])) {
                continue;
            }

            $emailLocal = strstr((string) $row['email'], '@', true) ?: (string) $row['email'];
            $base       = preg_replace('/[^a-z0-9._-]/', '', mb_strtolower($emailLocal)) ?: 'user';
            $base       = mb_substr($base, 0, 50);
            $candidate  = $base;
            $suffix     = 2;

            while (isset($used[$candidate])) {
                $candidate = mb_substr($base, 0, 45) . $suffix;
                $suffix++;
            }

            $used[$candidate] = true;
            $this->db->table('users')
                ->where('id', (int) $row['id'])
                ->update(['username' => $candidate]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('username', 'users')) {
            $this->db->query('ALTER TABLE `users` DROP INDEX `uq_users_username`');
            $this->forge->dropColumn('users', 'username');
        }
    }
}
