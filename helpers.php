<?php

use Cloudinary\Cloudinary;
use Framework\Session;

function basePath($path = '')
{
    return __DIR__ . '/' . $path;
}


function loadPartialView(string $name, array $data = [])
{
    $viewPath = basePath("App/views/partials/$name.php");

    if (!file_exists($viewPath)) {
        echo "File with name $name does not exist";
        return;
    }

    extract($data);
    require $viewPath;
}

function loadView(string $name, $data = [])
{
    $viewPath = basePath("App/views/$name.view.php");
    if (!file_exists($viewPath)) {
        echo "File with name $name does not exists";
        return;
    }
    extract($data);
    require $viewPath;
}


function inspect(mixed $value)
{
    echo '<pre>';
    var_dump($value);
    echo '</pre>';
}

function formatSalary(int $value)
{
    return '$' . number_format(floatval($value));
}

function dd($value)
{
    echo '<pre>';
    die(var_dump($value));
    echo '</pre>';
}


function redirect($url)
{
  header("Location: {$url}");
  exit;
}


/**
 * Seat button classes. Keep in sync with seatClass() in assets/js/trip-show.js.
 * Matches the seat guide: selected (yours) = solid accent, on hold (someone else) = yellow, booked = grey.
 */
function seatClass($status, bool $mine = false)
{
    $base = 'seat relative w-[46px] min-w-[46px] h-[46px] min-h-[46px] not-mobile:w-[38px] not-mobile:min-w-[38px] not-mobile:h-[38px] not-mobile:min-h-[38px] flex items-center justify-center rounded-xl text-sm sm:text-base font-bold focus:outline-none focus-visible:ring-4';

    if ($mine) {
        return $base . ' border-2 border-blue-600 bg-blue-600 text-white shadow-md hover:bg-blue-700 focus-visible:ring-blue-100';
    }

    if ($status == 'booked') {
        return $base . ' border-2 border-gray-200 bg-gray-200 text-gray-400 cursor-not-allowed';
    }

    if ($status == 'hold') {
        return $base . ' border-2 border-yellow-300 bg-yellow-100 text-yellow-700 cursor-not-allowed';
    }

    if ($status == 'available') {
        return $base . ' border-2 border-slate-200 bg-white text-slate-700 hover:border-navy-600 hover:shadow-md focus-visible:ring-navy-100';
    }

    return $base;
}


/**
 * The visitor's seat-hold token.
 *
 * Kept in the session AND in a 24h cookie, so seats held before the browser was
 * closed still belong to the visitor when they come back (the PHP session cookie
 * dies with the browser). Must be called before any output.
 */
function holdToken(): string
{
    $token = Session::get('hold_token');

    if (!$token) {
        $cookie = $_COOKIE['hold_token'] ?? '';
        $token  = preg_match('/^[a-f0-9]{64}$/', $cookie) ? $cookie : bin2hex(random_bytes(32));
        Session::set('hold_token', $token);
    }

    if (($_COOKIE['hold_token'] ?? null) !== $token && !headers_sent()) {
        setcookie('hold_token', $token, [
            'expires'  => time() + 86400,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        $_COOKIE['hold_token'] = $token;
    }

    return $token;
}


function failTo(string $url, string $message): void
{
    Session::set('checkout_error', $message);
    header('Location: ' . $url);
    exit;
}


function cloudinary(): Cloudinary
{
    static $client = null;

    $configPath = basePath('config/cloudinary.php');

    if (!file_exists($configPath)) {
        die('Cloudinary config file not found!');
    }

    $cloudinary = require $configPath;

    return $client ??= $cloudinary;
}


// function cloudinary(): Cloudinary
// {
//     static $client = null;
//     return $client ??= require basePath('config/cloudinary.php');
// }