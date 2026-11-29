<?php

require __DIR__ . '/vendor/autoload.php';

use Framework\Router;
use Framework\Session;

Session::start();

require('helpers.php');

// A session whose user/admin was deleted must not stay logged in
Framework\Middleware\Authorize::dropStaleLogins();
//require('bootstrap.php');

require basePath('Framework/Router.php');
require basePath('Framework/Database.php');

$router = new Router();

$routes = require basePath('routes.php');

$uri = $_SERVER['REQUEST_URI'];

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$method = $_SERVER['REQUEST_METHOD'];

$router->route($uri, $method);
