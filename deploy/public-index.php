<?php

// Copy this file to public_html/index.php only when the private application
// lives in a sibling directory named rankpulse. Verify the path over SSH.

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appRoot = realpath(__DIR__.'/../rankpulse');

if ($appRoot === false || ! is_file($appRoot.'/vendor/autoload.php')) {
    http_response_code(503);
    exit('RankPulse is not installed.');
}

if (file_exists($maintenance = $appRoot.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appRoot.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $appRoot.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
