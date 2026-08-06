<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

$routes->get('/login', 'AuthController::login');
$routes->post('/login', 'AuthController::login');
$routes->get('/logout', 'AuthController::logout');

$routes->get('/dashboard', 'DashboardController::index', ['filter' => 'roleauth:dashboard']);

$routes->get('/products', 'ProductController::index', ['filter' => 'roleauth:products']);
$routes->get('/products/create', 'ProductController::create', ['filter' => 'roleauth:products']);
$routes->post('/products/create', 'ProductController::create', ['filter' => 'roleauth:products']);
$routes->get('/products/edit/(:num)', 'ProductController::edit/$1', ['filter' => 'roleauth:products']);
$routes->post('/products/edit/(:num)', 'ProductController::edit/$1', ['filter' => 'roleauth:products']);
$routes->post('/products/delete/(:num)', 'ProductController::delete/$1', ['filter' => 'roleauth:products']);

$routes->get('/categories', 'CategoryController::index', ['filter' => 'roleauth:categories']);
$routes->get('/categories/create', 'CategoryController::create', ['filter' => 'roleauth:categories']);
$routes->post('/categories/create', 'CategoryController::create', ['filter' => 'roleauth:categories']);
$routes->get('/categories/edit/(:num)', 'CategoryController::edit/$1', ['filter' => 'roleauth:categories']);
$routes->post('/categories/edit/(:num)', 'CategoryController::edit/$1', ['filter' => 'roleauth:categories']);
$routes->post('/categories/delete/(:num)', 'CategoryController::delete/$1', ['filter' => 'roleauth:categories']);

$routes->get('/orders', 'OrderController::index', ['filter' => 'roleauth:orders']);
$routes->get('/orders/create', 'OrderController::create', ['filter' => 'roleauth:orders']);
$routes->post('/orders/create', 'OrderController::create', ['filter' => 'roleauth:orders']);
$routes->get('/orders/edit/(:num)', 'OrderController::edit/$1', ['filter' => 'roleauth:orders']);
$routes->post('/orders/edit/(:num)', 'OrderController::edit/$1', ['filter' => 'roleauth:orders']);
$routes->post('/orders/delete/(:num)', 'OrderController::delete/$1', ['filter' => 'roleauth:orders']);
$routes->post('/orders/transition/(:num)', 'OrderController::transition/$1', ['filter' => 'roleauth:orders']);

$routes->get('/stock-movements', 'StockMovementController::index', ['filter' => 'roleauth:stock_movements']);
$routes->get('/stock-movements/create', 'StockMovementController::create', ['filter' => 'roleauth:stock_movements']);
$routes->post('/stock-movements/create', 'StockMovementController::create', ['filter' => 'roleauth:stock_movements']);
// Deliberately no edit/delete routes - executed stock movements are
// immutable; corrections are made via a new, reversing movement.

$routes->get('/users', 'UserController::index', ['filter' => 'roleauth:users']);
$routes->get('/users/create', 'UserController::create', ['filter' => 'roleauth:users']);
$routes->post('/users/create', 'UserController::create', ['filter' => 'roleauth:users']);
$routes->get('/users/edit/(:num)', 'UserController::edit/$1', ['filter' => 'roleauth:users']);
$routes->post('/users/edit/(:num)', 'UserController::edit/$1', ['filter' => 'roleauth:users']);
$routes->post('/users/delete/(:num)', 'UserController::delete/$1', ['filter' => 'roleauth:users']);

$routes->get('/branches', 'BranchController::index', ['filter' => 'roleauth:branches']);
$routes->get('/branches/create', 'BranchController::create', ['filter' => 'roleauth:branches']);
$routes->post('/branches/create', 'BranchController::create', ['filter' => 'roleauth:branches']);
$routes->get('/branches/edit/(:num)', 'BranchController::edit/$1', ['filter' => 'roleauth:branches']);
$routes->post('/branches/edit/(:num)', 'BranchController::edit/$1', ['filter' => 'roleauth:branches']);
$routes->post('/branches/delete/(:num)', 'BranchController::delete/$1', ['filter' => 'roleauth:branches']);
$routes->post('/branches/deactivate/(:num)', 'BranchController::deactivate/$1', ['filter' => 'roleauth:branches']);

$routes->get('/reports', 'ReportsController::index', ['filter' => 'roleauth:reports']);
$routes->get('/reports/export/low-stock', 'ReportsController::exportLowStock', ['filter' => 'roleauth:reports']);
$routes->get('/reports/export/orders', 'ReportsController::exportOrders', ['filter' => 'roleauth:reports']);

// No resource argument: login required, but every role may access their own profile.
$routes->get('/profile', 'ProfileController::index', ['filter' => 'roleauth']);
$routes->post('/profile/update', 'ProfileController::update', ['filter' => 'roleauth']);
$routes->post('/profile/change-password', 'ProfileController::changePassword', ['filter' => 'roleauth']);
