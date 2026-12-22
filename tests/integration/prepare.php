<?php

// Separate from the production CLI and seeder, with a guarded disposable connection.
define('HOMEPATH', dirname(__DIR__, 2) . '/');
define('CONFIGPATH', HOMEPATH . 'app/Config/');
define('PUBLICPATH', HOMEPATH . 'public/');
require HOMEPATH . 'vendor/codeigniter4/framework/system/Test/bootstrap.php';
require __DIR__ . '/AttendanceFixture.php';
AttendanceFixture::prepare();
AttendanceFixture::prepare();
print "Disposable schema ready; second migration completed.\n";
