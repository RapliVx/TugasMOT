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
$routes->get('attendance', 'AppController::shell');
$routes->get('admin/attendance', 'AppController::shell');

// Binary attachment serving & CSV export
$routes->get('files/task/(:num)', 'FileController::task/$1', ['filter' => 'auth']);
$routes->get('admin/monitor/export', 'AdminMonitorController::export', ['filter' => ['auth', 'role:admin']]);
$routes->get('admin/attendance/export', 'AdminAttendanceController::export', ['filter' => ['auth', 'role:admin']]);
$routes->get('admin/attendance/import-template', 'AdminAttendanceController::template', ['filter' => ['auth', 'role:admin']]);

// JSON Backend API
$routes->group('api', static function (RouteCollection $routes): void {
    $routes->get('session', 'Api\AuthApiController::sessionInfo');
    $routes->get('dev/stamp', 'AppController::devStamp');

    $routes->post('auth/login', 'Api\AuthApiController::login', ['filter' => 'guest']);
    $routes->post('auth/logout', 'Api\AuthApiController::logout', ['filter' => 'auth']);

    $routes->get('profile', 'Api\ProfileApiController::index', ['filter' => 'auth']);

    $routes->group('tasks', ['filter' => ['auth', 'role:user']], static function (RouteCollection $routes): void {
        $routes->get('/', 'Api\TaskApiController::index');
        $routes->get('(:num)', 'Api\TaskApiController::show/$1');
        $routes->post('/', 'Api\TaskApiController::store');
        $routes->post('(:num)', 'Api\TaskApiController::update/$1');
        $routes->post('(:num)/delete', 'Api\TaskApiController::delete/$1');
    });

    $routes->group('attendance', ['filter' => ['auth', 'role:user']], static function (RouteCollection $routes): void {
        $routes->get('/', 'Api\AttendanceApiController::index');
        $routes->post('/', 'Api\AttendanceApiController::store');
        $routes->get('(:num)/history', 'Api\AttendanceApiController::history/$1');
    });

    $routes->group('admin', ['filter' => ['auth', 'role:admin']], static function (RouteCollection $routes): void {
        $routes->get('attendance/export-preview', 'Api\AdminAttendanceTransferApiController::preview');
        $routes->post('attendance/import-preview', 'Api\AdminAttendanceTransferApiController::importPreview');
        $routes->post('attendance/import', 'Api\AdminAttendanceTransferApiController::import');
        $routes->get('monitor/export-preview', 'Api\AdminMonitorApiController::exportPreview');
        $routes->get('attendance', 'Api\AdminAttendanceApiController::index');
        $routes->post('attendance', 'Api\AdminAttendanceApiController::store');
        $routes->post('attendance/(:num)', 'Api\AdminAttendanceApiController::update/$1');
        $routes->get('attendance/(:num)/history', 'Api\AdminAttendanceApiController::history/$1');
        $routes->get('monitor', 'Api\AdminMonitorApiController::index');
        $routes->post('monitor/verify/(:num)', 'Api\AdminMonitorApiController::verify/$1');
        $routes->post('monitor/delete/(:num)', 'Api\AdminMonitorApiController::delete/$1');
    });
});
