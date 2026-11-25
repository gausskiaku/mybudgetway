<?php

/*
 | Alternative when the subdomain's document root cannot point to the
 | application's "public" folder (see docs/deploiement-hostpapa.md, plan B).
 |
 | Layout on the server:
 |   /home/USER/mybudgetway/          ← the application (NOT reachable from the web)
 |   /home/USER/public_html/budget/   ← this file + the CONTENT of mybudgetway/public
 |
 | Adjust APP_DIR below if the application folder has another name.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

const APP_DIR = __DIR__.'/../../mybudgetway';

if (file_exists($maintenance = APP_DIR.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require APP_DIR.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once APP_DIR.'/bootstrap/app.php';

// The public files live here, not in APP_DIR/public.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
