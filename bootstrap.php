<?php
ini_set('log_errors', 'On');
if (is_dir(__DIR__ . '/logs') && is_writable(__DIR__ . '/logs')) {
    ini_set('error_log', __DIR__ . '/logs/php-error.log');
}

require_once __DIR__ . '/vendor/autoload.php';
