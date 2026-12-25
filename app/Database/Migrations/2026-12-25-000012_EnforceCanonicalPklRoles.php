<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class EnforceCanonicalPklRoles extends Migration
{
    public function up(): void
    {
        $this->db->transStart();
        $this->db->query("UPDATE users SET role = 'supervisor', is_coordinator = 1, auth_version = auth_version + 1 WHERE role = 'admin'");
        $this->db->query("UPDATE users SET role = 'student', auth_version = auth_version + 1 WHERE role IS NULL OR role NOT IN ('student', 'teacher', 'supervisor')");
        $this->db->query("ALTER TABLE users MODIFY COLUMN role ENUM('student', 'teacher', 'supervisor') NOT NULL DEFAULT 'student'");
        $this->db->transComplete();
        if (! $this->db->transStatus()) {
            throw new RuntimeException('Migrasi batasan peran PKL gagal.');
        }
    }

    public function down(): void
    {
        // Structural rollback only: canonical roles remain valid values for legacy VARCHAR storage.
        $this->db->query("ALTER TABLE users MODIFY COLUMN role VARCHAR(20) NOT NULL DEFAULT 'student'");
    }
}
