<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->setAutoRoute(false);

// HTML shell entrypoints (client-side modular HTML templates)
$routes->get('/', 'AppController::shell');
$routes->get('login', 'AppController::shell');
$routes->get('profile', 'AppController::shell');
$routes->get('tasks', 'AppController::shell');
$routes->get('tasks/create', 'AppController::shell');
$routes->get('tasks/edit/(:num)', 'AppController::shell');
$routes->get('admin/monitor', 'AppController::shell');
$routes->get('admin/export', 'AppController::shell');
$routes->get('admin/users', 'AppController::shell');
$routes->get('admin/dashboard', 'AppController::shell');
$routes->get('admin/recap', 'AppController::shell');
$routes->get('admin/audit', 'AppController::shell');
$routes->get('audit', 'AppController::shell');
$routes->get('admin/settings', 'AppController::shell');
$routes->get('announcements', 'AppController::shell');
$routes->get('attendance', 'AppController::shell');
$routes->get('admin/attendance', 'AppController::shell');
$routes->get('journal', 'AppController::shell');
$routes->get('visits', 'AppController::shell');
$routes->get('visits/create', 'AppController::shell');
$routes->get('visits/edit/(:num)', 'AppController::shell');
// Keep legacy bookmarks/deep links alive; the SPA still canonicalizes to /journal client-side.
$routes->get('daily-journal', static fn () => redirect()->to('/journal' . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''), 302));
$routes->get('files/attendance-signature/(:num)', 'Api\AttendanceSignatureApiController::image/$1', ['filter' => 'auth']);
$routes->get('files/visit-signature/(:num)', 'Api\VisitApiController::signatureImage/$1', ['filter' => 'auth']);

$routes->get('journal/print', 'DailyJournalPrintController::index', ['filter' => 'auth']);
$routes->get('visits/(:num)/print', 'VisitPrintController::index/$1', ['filter' => ['auth', 'role:teacher,supervisor']]);

// Binary attachment serving, printable recap & CSV export
$routes->get('files/task/(:num)', 'FileController::task/$1', ['filter' => 'auth']);
$routes->get('files/visit/(:num)', 'FileController::visit/$1', ['filter' => 'auth']);
$routes->get('admin/monitor/export', 'AdminMonitorController::export', ['filter' => ['auth', 'role:teacher,supervisor']]);
$routes->get('admin/attendance/export', 'AdminAttendanceController::export', ['filter' => ['auth', 'role:teacher,supervisor']]);
$routes->get('admin/attendance/import-template', 'AdminAttendanceController::template', ['filter' => ['auth', 'role:supervisor']]);
$routes->get('admin/attendance/recap/print', 'AdminAttendanceRecapController::html', ['filter' => ['auth', 'role:teacher,supervisor']]);

// JSON Backend API
$routes->group('api', static function (RouteCollection $routes): void {
    $routes->get('session', 'Api\AuthApiController::sessionInfo');
    $routes->get('branding', 'Api\BrandingApiController::index');
    $routes->get('dev/stamp', 'AppController::devStamp');

    $routes->post('auth/login', 'Api\AuthApiController::login', ['filter' => 'guest']);
    $routes->post('auth/logout', 'Api\AuthApiController::logout', ['filter' => 'auth']);

    $routes->get('daily-journal', 'Api\DailyJournalApiController::index', ['filter' => 'auth']);
    $routes->post('daily-journal/comments', 'Api\DailyJournalApiController::comment', ['filter' => ['auth', 'role:teacher,supervisor']]);

    $routes->get('profile', 'Api\ProfileApiController::index', ['filter' => 'auth']);
    $routes->post('profile/password', 'Api\PasswordApiController::change', ['filter' => 'auth']);

    $routes->get('notifications', 'Api\NotificationApiController::index', ['filter' => 'auth']);
    $routes->post('notifications/read', 'Api\NotificationApiController::markRead', ['filter' => 'auth']);
    $routes->get('announcements', 'Api\AnnouncementApiController::index', ['filter' => 'auth']);
    $routes->get('audit', 'Api\AuditApiController::index', ['filter' => 'auth']);

    $routes->group('tasks', ['filter' => ['auth', 'role:student']], static function (RouteCollection $routes): void {
        $routes->get('/', 'Api\TaskApiController::index');
        $routes->get('(:num)', 'Api\TaskApiController::show/$1');
        $routes->get('(:num)/history', 'Api\TaskApiController::history/$1');
        $routes->post('/', 'Api\TaskApiController::store');
        $routes->post('(:num)', 'Api\TaskApiController::update/$1');
        $routes->post('(:num)/delete', 'Api\TaskApiController::delete/$1');
    });

    $routes->group('attendance', ['filter' => ['auth', 'role:student']], static function (RouteCollection $routes): void {
        $routes->get('/', 'Api\AttendanceApiController::index');
        $routes->post('/', 'Api\AttendanceApiController::store');
        $routes->get('(:num)/history', 'Api\AttendanceApiController::history/$1');
    });

    $routes->group('visits', ['filter' => ['auth', 'role:teacher,supervisor']], static function (RouteCollection $routes): void {
        $routes->get('/', 'Api\VisitApiController::index');
        $routes->get('options', 'Api\VisitApiController::options', ['filter' => 'role:teacher']);
        $routes->get('(:num)', 'Api\VisitApiController::show/$1');
        $routes->get('(:num)/history', 'Api\VisitApiController::history/$1');
        $routes->post('/', 'Api\VisitApiController::store', ['filter' => 'role:teacher']);
        $routes->post('(:num)', 'Api\VisitApiController::update/$1', ['filter' => 'role:teacher']);
        $routes->post('(:num)/delete', 'Api\VisitApiController::delete/$1', ['filter' => 'role:teacher']);
        $routes->post('(:num)/sign', 'Api\VisitApiController::sign/$1');
        $routes->post('(:num)/revision', 'Api\VisitApiController::revision/$1', ['filter' => 'role:supervisor']);
    });

    $routes->group('admin', ['filter' => ['auth', 'role:teacher,supervisor']], static function (RouteCollection $routes): void {
        $routes->get('dashboard', 'Api\AdminDashboardApiController::index');
        $routes->get('attendance/export-preview', 'Api\AdminAttendanceTransferApiController::preview');
        $routes->post('attendance/import-preview', 'Api\AdminAttendanceTransferApiController::importPreview', ['filter' => 'role:supervisor']);
        $routes->post('attendance/import', 'Api\AdminAttendanceTransferApiController::import', ['filter' => 'role:supervisor']);
        $routes->get('attendance/recap', 'Api\AttendanceRecapApiController::index');
        $routes->get('monitor/export-preview', 'Api\AdminMonitorApiController::exportPreview');
        $routes->get('attendance', 'Api\AdminAttendanceApiController::index');
        $routes->post('attendance', 'Api\AdminAttendanceApiController::store', ['filter' => 'role:supervisor']);
        $routes->post('attendance/(:num)', 'Api\AdminAttendanceApiController::update/$1', ['filter' => 'role:supervisor']);
        $routes->post('attendance/sign-batch', 'Api\AttendanceSignatureApiController::signMany', ['filter' => 'role:supervisor']);
        $routes->post('attendance/(:num)/sign', 'Api\AttendanceSignatureApiController::sign/$1', ['filter' => 'role:supervisor']);
        $routes->get('attendance/(:num)/history', 'Api\AdminAttendanceApiController::history/$1');
        $routes->get('monitor', 'Api\AdminMonitorApiController::index');
        $routes->get('monitor/(:num)/history', 'Api\AdminMonitorApiController::history/$1');
        $routes->post('monitor/verify/(:num)', 'Api\AdminMonitorApiController::verify/$1', ['filter' => 'role:supervisor']);
        $routes->post('monitor/delete/(:num)', 'Api\AdminMonitorApiController::delete/$1', ['filter' => 'role:supervisor']);
        $routes->get('users', 'Api\AdminUserApiController::index', ['filter' => 'role:coordinator']);
        $routes->get('users/(:num)', 'Api\AdminUserApiController::show/$1', ['filter' => 'role:coordinator']);
        $routes->post('users', 'Api\AdminUserApiController::store', ['filter' => 'role:coordinator']);
        $routes->post('users/(:num)', 'Api\AdminUserApiController::update/$1', ['filter' => 'role:coordinator']);
        $routes->post('users/(:num)/delete', 'Api\AdminUserApiController::delete/$1', ['filter' => 'role:coordinator']);
        $routes->get('holidays', 'Api\HolidayApiController::index', ['filter' => 'role:coordinator']);
        $routes->post('holidays', 'Api\HolidayApiController::store', ['filter' => 'role:coordinator']);
        $routes->post('holidays/(:num)/delete', 'Api\HolidayApiController::delete/$1', ['filter' => 'role:coordinator']);
        $routes->post('settings/skip-off-days', 'Api\HolidayApiController::settings', ['filter' => 'role:coordinator']);
        $routes->post('settings/branding', 'Api\BrandingApiController::update', ['filter' => 'role:coordinator']);
        $routes->post('announcements', 'Api\AnnouncementApiController::store', ['filter' => 'role:coordinator']);
        $routes->post('announcements/(:num)', 'Api\AnnouncementApiController::update/$1', ['filter' => 'role:coordinator']);
        $routes->post('announcements/(:num)/delete', 'Api\AnnouncementApiController::delete/$1', ['filter' => 'role:coordinator']);
        $routes->get('audit', 'Api\AuditApiController::index');
    });
});
