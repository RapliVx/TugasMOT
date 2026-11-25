<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->setAutoRoute(false);

$routes->get('/', 'Home::index');

$routes->get('login', 'AuthController::loginForm', ['filter' => 'guest']);
$routes->post('login', 'AuthController::attemptLogin', ['filter' => 'guest']);
$routes->post('logout', 'AuthController::logout', ['filter' => 'auth']);

$routes->get('profile', 'ProfileController::index', ['filter' => 'auth']);
$routes->get('files/task/(:num)', 'FileController::task/$1', ['filter' => 'auth']);

$routes->group('tasks', ['filter' => ['auth', 'role:user']], static function (RouteCollection $routes): void {
    $routes->get('/', 'TaskController::index');
    $routes->get('create', 'TaskController::create');
    $routes->post('store', 'TaskController::store');
    $routes->get('edit/(:num)', 'TaskController::edit/$1');
    $routes->post('update/(:num)', 'TaskController::update/$1');
    $routes->post('delete/(:num)', 'TaskController::delete/$1');
});

$routes->group('admin', ['filter' => ['auth', 'role:admin']], static function (RouteCollection $routes): void {
    $routes->get('monitor', 'AdminMonitorController::index');
    $routes->post('monitor/verify/(:num)', 'AdminMonitorController::verify/$1');
    $routes->post('monitor/delete/(:num)', 'AdminMonitorController::delete/$1');
    $routes->get('monitor/export', 'AdminMonitorController::export');
});
