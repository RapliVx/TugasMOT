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
        $db->resetDataCache();
        $runner = new \CodeIgniter\Database\MigrationRunner(config('Migrations'), $db);
        $runner->setNamespace('App')->latest('tests');
        foreach ([1 => ['Pembimbing Uji', 'supervisor'], 2 => ['Siswa Uji Satu', 'student'], 3 => ['Siswa Uji Dua', 'student']] as $id => [$name, $role]) {
            $data = [
                'name' => $name, 'role' => $role, 'is_active' => 1, 'auth_version' => 0,
                'is_coordinator' => $id === 1 ? 1 : 0,
                'supervisor_id' => $id === 1 ? null : 1, 'teacher_id' => null,
            ];
            if ($db->table('users')->where('id', $id)->countAllResults() === 0) {
                $db->table('users')->insert($data + [
                    'id' => $id, 'username' => 'test' . $id, 'email' => 'test' . $id . '@example.test',
                    'password_hash' => password_hash('attendance-test-only', PASSWORD_DEFAULT),
                    'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
                ]);
            } else {
                $db->table('users')->where('id', $id)->update($data);
            }
        }
        // Reserve the canonical supervisor's roster for these fixtures, even after browser tests.
        $db->table('users')->where('supervisor_id', 1)->whereNotIn('id', [2, 3])->update(['supervisor_id' => null]);
        // Domain libraries use the current actor for assignment scope even outside an HTTP request.
        session()->set(['user_id' => 1, 'role' => 'supervisor', 'auth_version' => 0, 'is_logged_in' => true]);
    }
}
