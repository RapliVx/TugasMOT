<?php

final class AttendanceFixture
{
    public static function prepare(): void
    {
        $config = config('Database');
        if (getenv('ATTENDANCE_TEST_DB') !== '1' || $config->tests['database'] !== 'attendance_test' || $config->tests['hostname'] !== 'tugasmot-attendance-test-db') {
            throw new RuntimeException('Disposable attendance database required.');
        }
        $db = \Config\Database::connect('tests');
        // Framework database tests may roll back the schema on this shared connection.
        $db->resetDataCache();
        $runner = new \CodeIgniter\Database\MigrationRunner(config('Migrations'), $db);
        $runner->setNamespace('App')->latest('tests');
        if ($db->table('users')->countAllResults() === 0) {
            foreach ([1 => ['Pengurus Uji', 'admin'], 2 => ['Anggota Uji Satu', 'user'], 3 => ['Anggota Uji Dua', 'user']] as $id => [$name, $role]) {
                $db->table('users')->insert([
                    'id' => $id, 'name' => $name, 'username' => 'test' . $id, 'email' => 'test' . $id . '@example.test',
                    'password_hash' => password_hash('attendance-test-only', PASSWORD_DEFAULT), 'role' => $role, 'is_active' => 1,
                    'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
                ]);
            }
        }
    }
}
