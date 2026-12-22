<?php

// Worker for real independent MariaDB connections in concurrency tests.
define('HOMEPATH', dirname(__DIR__, 2) . '/');
define('CONFIGPATH', HOMEPATH . 'app/Config/');
define('PUBLICPATH', HOMEPATH . 'public/');
require HOMEPATH . 'vendor/codeigniter4/framework/system/Test/bootstrap.php';
$config = config('Database');
if (getenv('ATTENDANCE_TEST_DB') !== '1' || $config->tests['database'] !== 'attendance_test' || $config->tests['hostname'] !== 'tugasmot-attendance-test-db') {
    exit(2);
}
$data = \App\Libraries\AttendanceRules::normalize([
    'attendance_date' => '2026-12-20', 'type' => 'leave', 'reason' => 'Uji konkurensi', 'admin_note' => 'Perubahan bersamaan', 'status' => 'approved',
], true, ($argv[1] ?? '') === 'update');
try {
    $model = new \App\Models\AttendanceModel();
    if (($argv[1] ?? '') === 'update') {
        $model->updateEntry((int) $argv[2], 1, 1, $data);
    } else {
        $model->createEntry(2, 1, $data, true);
    }
    print '200';
} catch (RuntimeException $exception) {
    print (string) $exception->getCode();
}
