<?php

date_default_timezone_set('Asia/Kolkata');

spl_autoload_register(function ($class_name) {
    if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $class_name)) {
        return;
    }
    $classesDir = dirname(__DIR__) . '/classes/';
    $legacyFile = $classesDir . $class_name . '.class.php';
    if (is_file($legacyFile)) {
        require_once $legacyFile;
        return;
    }
    $modernFile = $classesDir . $class_name . '.php';
    if (is_file($modernFile)) {
        require_once $modernFile;
    }
});
