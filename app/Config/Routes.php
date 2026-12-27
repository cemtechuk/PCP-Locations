<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/login', 'AuthController::login');
$routes->post('/login', 'AuthController::loginPost');
$routes->get('/logout', 'AuthController::logout');

$routes->group('', ['filter' => 'admin'], function($routes) {
    $routes->get('/users', 'UsersController::index');
    $routes->get('/users/create', 'UsersController::create');
    $routes->post('/users/create', 'UsersController::store');
    $routes->get('/users/edit/(:num)', 'UsersController::edit/$1');
    $routes->post('/users/edit/(:num)', 'UsersController::update/$1');
    $routes->post('/users/delete/(:num)', 'UsersController::delete/$1');

    // Settings — general, import, API keys
    $routes->get('/settings',                              'SettingsController::general');
    $routes->post('/settings',                             'SettingsController::saveGeneral');
    $routes->get('/settings/import',                       'SettingsController::import');
    $routes->post('/settings/import',                      'SettingsController::importStore');
    $routes->get('/settings/apikeys',                      'SettingsController::apiKeys');
    $routes->get('/settings/apikeys/new',                  'SettingsController::apiKeyNew');
    $routes->post('/settings/apikeys/new',                 'SettingsController::apiKeyStore');
    $routes->post('/settings/apikeys/revoke/(:num)',        'SettingsController::apiKeyRevoke/$1');
    $routes->post('/settings/apikeys/delete/(:num)',        'SettingsController::apiKeyDelete/$1');

    // Legacy redirects
    $routes->get('/apikeys',  function() { return redirect()->to('/settings/apikeys'); });
    $routes->get('/import',   function() { return redirect()->to('/settings/import'); });
});

// Public REST API — authenticated via X-API-Key header, no session required
$routes->group('api/v1', ['filter' => 'apikey'], function($routes) {
    $routes->get('exchanges', 'ApiController::exchanges');
    $routes->get('exchanges/(:segment)/(:segment)', 'ApiController::exchangeDetail/$1/$2');
    $routes->get('cabinets/(:num)', 'ApiController::cabinet/$1');
    $routes->get('nearby', 'ApiController::nearby');
    $routes->get('search', 'ApiController::search');
});

// Cabinet & Exchange management — editor and admin only
$routes->group('', ['filter' => 'editor'], function($routes) {
    $routes->get('/exchange/create', 'CabinetController::createExchange');
    $routes->post('/exchange/create', 'CabinetController::storeExchange');
    $routes->post('/exchange/delete/(:segment)/(:segment)', 'CabinetController::deleteExchange/$1/$2');
    $routes->get('/cabinet/create/(:segment)/(:segment)', 'CabinetController::create/$1/$2');
    $routes->post('/cabinet/create', 'CabinetController::store');
    $routes->get('/cabinet/edit/(:num)', 'CabinetController::edit/$1');
    $routes->post('/cabinet/edit/(:num)', 'CabinetController::update/$1');
});

// Profile — any logged-in user (auth filter is global)
$routes->get('/profile', 'ProfileController::index');
$routes->post('/profile', 'ProfileController::update');

$routes->get('/', 'Home::index');
$routes->get('/api/exchanges', 'Home::exchangeSearch');
$routes->get('/api/nearby', 'Home::nearbyExchanges');

// Old link formats — redirect to the /{db}/{exchange}/{cab} URLs below
$routes->get('/cabinet/(:num)', 'Home::cabinet/$1');
$routes->get('/cabinet/(:segment)/(:segment)/(:segment)', static fn (string $db, string $exchange, string $cab) => redirect()->to(
    exchange_path($db, $exchange) . '/' . urlencode(strtolower($cab))
));
$routes->get('/exchange/(:segment)/(:segment)', static fn (string $db, string $exchange) => redirect()->to(
    exchange_path($db, $exchange)
));

// Admin dashboard
$routes->group('', ['filter' => 'admin'], function($routes) {
    $routes->get('/dashboard', 'DashboardController::index');
    $routes->get('/dashboard/export', 'Home::exportAll');
});

// Exchange and cabinet pages: /{db}/{exchange}/{cab}, e.g. /cl/hackney/p1
// Keep these last: they match almost any path, so every fixed route must win first.
// {db} is at most 5 characters (see the cabinets table).
$db = '([A-Za-z0-9]{1,5})';
$routes->get("/{$db}/(:segment)", 'Home::exchangeDetail/$1/$2');
$routes->get("/{$db}/(:segment)/export", 'Home::exportExchange/$1/$2');
$routes->get("/{$db}/(:segment)/(:segment)", 'Home::cabinetByName/$1/$2/$3');
$routes->get("/{$db}/(:segment)/(:segment)/edit", 'CabinetController::editByName/$1/$2/$3', ['filter' => 'editor']);
