<?php declare(strict_types=1);

// Debug (désactiver en production : APP_DEBUG = false)
define('APP_DEBUG', true);

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}
define('DB_HOST', 'localhost');
define('DB_NAME', 'gestion_societe');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');
define('DB_PORT', 3306);

define('APP_NAME', 'Smartagrisystem');
define('BASE_URL', '/gestion_societe');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('UPLOAD_URL', BASE_URL . '/uploads/');

define('ROLES', [
    'super_admin' => 'Super Admin',
    'admin'       => 'Admin Société',
    'rh'          => 'Responsable RH',
    'pointeur'    => 'Pointeur',
    'magasinier'  => 'Magasinier',
    'stationnaire'=> 'Stationnaire',
]);

date_default_timezone_set('Africa/Casablanca');
