<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// Public Routes
$routes->get('/login', 'Home::index');
$routes->get('/register', 'Home::index');
$routes->get('/forgot-password', 'Home::index');
$routes->get('/set-password', 'Home::index');

// API Routes
$routes->group('api', ['filter' => 'cors'], function ($routes) {

    // Public API
    $routes->get('health', 'Api\Health::index');

    // Plan công khai / tìm địa điểm (không bắt buộc đăng nhập)
    $routes->get('locations/search', 'Api\Location::search');
    $routes->get('mini-games', 'Api\MiniGame::index');
    $routes->get('mini-games/random', 'Api\MiniGame::random');
    $routes->get('mini-games/(:num)', 'Api\MiniGame::show/$1');
    $routes->get('affiliate-links', 'Api\MiniGame::affiliates');
    $routes->get('plans', 'Api\Plan::index');
    $routes->get('plans/(:num)', 'Api\Plan::show/$1');
    $routes->get('plans/(:num)/cost', 'Api\Plan::cost/$1');

    // Auth Routes (public)
    $routes->group('auth', function ($routes) {
        $routes->post('register', 'Api\Auth::register');
        $routes->post('verify-otp', 'Api\Auth::verifyOtp');
        $routes->post('resend-otp', 'Api\Auth::resendOtp');
        $routes->post('login', 'Api\Auth::login');
        $routes->post('logout', 'Api\Auth::logout');

        // Quên mật khẩu (MỚI)
        $routes->post('forgot-password', 'Api\Auth::forgotPassword');
        $routes->post('verify-reset-otp', 'Api\Auth::verifyResetOtp');
        $routes->post('reset-password', 'Api\Auth::resetPassword');

        // OAuth Routes - Google & Facebook
        $routes->get('oauth/google', 'Api\Auth::oauthGoogle');
        $routes->get('oauth/google/callback', 'Api\Auth::oauthGoogleCallback');

        $routes->get('oauth/facebook', 'Api\Auth::oauthFacebook');
        $routes->get('oauth/facebook/callback', 'Api\Auth::oauthFacebookCallback');

        $routes->options('(:any)', 'Api\Auth::options');
    });

    // Protected API Routes (require authentication)
    $routes->group('', ['filter' => 'token'], function ($routes) {
        $routes->get('auth/me', 'Api\Auth::me');
        $routes->put('auth/profile', 'Api\Auth::profile');
        $routes->post('auth/avatar', 'Api\Auth::avatar');
        $routes->post('auth/set-password', 'Api\Auth::setPassword'); // MỚI

        // Plan / route / địa điểm (GĐ1)
        $routes->post('plans', 'Api\Plan::create');
        $routes->get('plans/mine', 'Api\Plan::mine');
        $routes->put('plans/(:num)', 'Api\Plan::update/$1');
        $routes->delete('plans/(:num)', 'Api\Plan::delete/$1');
        $routes->put('plans/(:num)/visibility', 'Api\Plan::visibility/$1');
        $routes->post('plans/(:num)/photo', 'Api\Plan::photo/$1');

        $routes->post('plans/(:num)/routes', 'Api\Plan::addRoute/$1');
        $routes->put('routes/(:num)', 'Api\Plan::updateRoute/$1');
        $routes->delete('routes/(:num)', 'Api\Plan::deleteRoute/$1');

        $routes->post('routes/(:num)/items', 'Api\Plan::addItem/$1');
        $routes->put('route-items/(:num)', 'Api\Plan::updateItem/$1');
        $routes->delete('route-items/(:num)', 'Api\Plan::deleteItem/$1');
        $routes->post('routes/(:num)/items/reorder', 'Api\Plan::reorder/$1');
    });

    // CORS Preflight
    $routes->options('(:any)', function () {
        return service('response')->setStatusCode(204);
    });

});
