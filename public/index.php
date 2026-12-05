<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
|--------------------------------------------------------------------------
| Document Root
|--------------------------------------------------------------------------
|
| Front controller ini dilayani dari beberapa lokasi berbeda, jadi lokasi
| folder aplikasi harus ditentukan dulu:
|
|   1. Pengembangan lokal
|      Document root = Read-Assist/public
|      Folder aplikasi = __DIR__.'/..'
|
|   2. Hosting cPanel (layout datar)
|      Document root = ~/public_html
|      Folder aplikasi = ~/Read-Assist
|
|   3. Hosting cPanel (layout bertingkat)
|      Document root = ~/public_html
|      Folder aplikasi = ~/Read-Assist-App/Read-Assist
|
| Pada layout cPanel folder aplikasi adalah SAUDARA sejajar dari document
| root, bukan anaknya. Karena itu kandidat dicoba satu per satu sampai ada
| folder yang berisi vendor/autoload.php dan bootstrap/app.php.
|
| Satu berkas ini dipakai untuk semua layout supaya deploy-public.sh bisa
| menyalin apa adanya tanpa perlu menyunting file di server.
|
*/

$appCandidates = [
    __DIR__.'/..',                                   // lokal: app/public
    dirname(__DIR__).'/Read-Assist',                 // cPanel datar
    dirname(__DIR__).'/Read-Assist-App/Read-Assist', // cPanel bertingkat
];

$appBase = null;

foreach ($appCandidates as $candidate) {
    if (is_file($candidate.'/vendor/autoload.php') && is_file($candidate.'/bootstrap/app.php')) {
        $appBase = $candidate;
        break;
    }
}

if ($appBase === null) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Read-Assist: folder aplikasi tidak ditemukan di document root ini.\n";
    echo 'Document root : '.__DIR__."\n";

    foreach ($appCandidates as $candidate) {
        echo ' Dicoba        : '.$candidate."\n";
    }

    echo ' Perbaiki dengan: bash scripts/deploy-public.sh';

    exit;
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $appBase.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $appBase.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $appBase.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
