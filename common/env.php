<?php
/**
 * Require helpers
 */
require_once(__DIR__ . '/helpers.php');

/**
 * Load application environment from .env file
 */
if (method_exists(\Dotenv\Dotenv::class, 'createImmutable')) {
    $dotenv = \Dotenv\Dotenv::createImmutable(dirname(__DIR__));
    $dotenv->safeLoad();
} else {
    $dotenv = new \Dotenv\Dotenv(dirname(__DIR__));
    $dotenv->load();
}

/**
 * Init application constants
 */
defined('YII_ENV') or define('YII_ENV', env('YII_ENV', 'prod'));
//defined('YII_DEBUG') or define('YII_DEBUG', env('YII_DEBUG', false));

defined('YII_DEBUG') or define('YII_DEBUG', env('YII_DEBUG', false)
    || (isset($_COOKIE['yii_debug']) && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['31.133.205.63'], true)));


