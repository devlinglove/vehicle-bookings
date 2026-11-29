<?php

    // $routes = [
    //     '/' => 'controllers/home.php',
    //     '/listings' => 'controllers/listings/index.php',
    //     '/listings/create' => 'controllers/listings/create.php',
    //     '404' => 'controllers/error/404.php',
    // ];

    // Everything except login/register needs an account (customer or admin).
    $router->get('/', 'HomeController@index')->only(['member']);
    // $router->get('/listings', 'ListingController@index');
    // $router->get('/listings/create', 'ListingController@create')->only(['auth']);
    // $router->get('/listing', 'ListingController@show');
    //$router->get('/trips', 'TripsController@index');
    //$router->get('/trip', 'TripsController@show');

    //initiate-payment
    $router->post('/booking', 'HomeController@bookings')->only(['member']);
    $router->get('/checkout', 'HomeController@checkout')->only(['member']);
    $router->post('/initiate-payment', 'HomeController@initiatePayment')->only(['member']);
    $router->get('/success', 'HomeController@success')->only(['member']);
    $router->get('/cancel', 'HomeController@cancel');
    
    $router->get('/checkout/selection', 'HomeController@selection')->only(['member']);
    $router->get('/voucher', 'HomeController@voucher')->only(['member']);
    $router->post('/upload', 'HomeController@upload')->only(['member']);

    $router->post('/payment-redirect', 'HomeController@paymentRedirect')->only(['member']);
    $router->get('/ticket', 'HomeController@ticket')->only(['member']);

    // Admin: voucher receipt review
    $router->get('/admin/vouchers', 'AdminController@vouchers')->only(['admin']);
    $router->post('/admin/vouchers/approve', 'AdminController@approveVoucher')->only(['admin']);
    $router->post('/admin/vouchers/reject', 'AdminController@rejectVoucher')->only(['admin']);

    
    $router->get('/auth/login', 'AuthController@login')->only(['guest']);
    $router->get('/auth/register', 'AuthController@create')->only(['guest']);
    $router->post('/auth/register', 'AuthController@store');
    $router->post('/auth/login', 'AuthController@authenticate');
    $router->post('/auth/logout', 'AuthController@logout');

    $router->get('/auth/profile', 'AuthController@profile')->only(['auth']);
    $router->post('/auth/update-profile', 'AuthController@update')->only(['auth']);


    $router->get('/admin/login', 'AdminController@login');
    $router->get('/admin/register', 'AdminController@create');
    $router->post('/admin/login', 'AdminController@authenticate');
    $router->post('/admin/register', 'AdminController@store');
    $router->post('/admin/logout', 'AdminController@logout');


    $router->get('/transporters', 'TransporterController@index')->only(['admin']);
    $router->get('/transporters/create', 'TransporterController@create')->only(['admin']);
    $router->post('/transporters/create', 'TransporterController@store')->only(['admin']);
    $router->get('/transporters/update', 'TransporterController@update')->only(['admin']);
    $router->post('/transporters/search', 'TransporterController@search')->only(['admin']);
    $router->post('/transporters/update', 'TransporterController@change')->only(['admin']);
    $router->get('/transporters/delete', 'TransporterController@delete')->only(['admin']);
    $router->post('/transporters/search-delete', 'TransporterController@searchDelete')->only(['admin']);
    $router->post('/transporters/delete', 'TransporterController@remove')->only(['admin']);


    // $router->get('/admin/trips', 'TripController@index');
    // $router->get('/admin/trips/create', 'TripController@create')->only(['admin']);
    // $router->post('/admin/trips/create', 'TripController@store')
    
    
    $router->get('/trips', 'TripsController@index')->only(['member']);
    $router->get('/trip', 'TripsController@show')->only(['member']);
    $router->get('/admin/trips/create', 'TripsController@create')->only(['admin']);
    $router->post('/admin/trips/create', 'TripsController@store')->only(['admin']);




?>