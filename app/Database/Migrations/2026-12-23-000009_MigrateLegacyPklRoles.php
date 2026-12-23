<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class MigrateLegacyPklRoles extends Migration
{
    public function up(): void
    {
        $this->db->transStart();
        $supervisor = $this->db->table('users')->where('role', 'admin')->where('is_active', 1)->orderBy('id')->get()->getRowArray();
        if ($supervisor !== null) {
            $this->db->table('users')->where('role', 'user')->where('supervisor_id', null)->update(['supervisor_id' => (int) $supervisor['id']]);
        }
        $this->db->query("UPDATE users SET role = 'supervisor', is_coordinator = 1, auth_version = auth_version + 1 WHERE role = 'admin'");
        $this->db->query("UPDATE users SET role = 'student', auth_version = auth_version + 1 WHERE role = 'user'");
        $this->db->transComplete();
        if (! $this->db->transStatus()) throw new RuntimeException('Migrasi peran PKL gagal.');
    }

    public function down(): void
    {
        throw new RuntimeException('Migrasi data peran tidak dapat dibalik otomatis. Gunakan migrasi maju atau pulihkan backup privat.');
    }
}
