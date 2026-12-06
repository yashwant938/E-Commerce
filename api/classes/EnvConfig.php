<?php
/**
 * Minimal, dependency-free environment variable loader with optional `.env` support.
 * Never overrides variables already provided by the host / Docker runtime.
 */
class EnvConfig
{
    private static $loaded = false;
    private static $values = [];

    public static function load($envFilePath = null)
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        $path = $envFilePath ?: dirname(__DIR__, 2) . '/.env';
        if (!is_string($path) || !is_file($path) || !is_readable($path)) {
            return;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || $trimmed[0] === '#') {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));
            if ($key === '' || !preg_match('/\A[A-Z0-9_]+\z/', $key)) {
                continue;
            }
            if (strlen($val) >= 2 && (
                ($val[0] === '"' && $val[strlen($val) - 1] === '"') ||
                ($val[0] === "'" && $val[strlen($val) - 1] === "'")
            )) {
                $val = substr($val, 1, -1);
            }
            self::$values[$key] = $val;
        }
    }

    public static function get($key, $default = null)
    {
        self::load();
        $env = getenv($key);
        if ($env !== false && $env !== '') {
            return $env;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string) $_ENV[$key];
        }
        if (isset(self::$values[$key]) && self::$values[$key] !== '') {
            return self::$values[$key];
        }
        return $default;
    }

    public static function getBool($key, $default = false)
    {
        $val = self::get($key, null);
        if ($val === null) {
            return (bool) $default;
        }
        return in_array(strtolower(trim((string) $val)), ['1', 'true', 'yes', 'on'], true);
    }

    public static function getInt($key, $default = 0)
    {
        $val = self::get($key, null);
        if ($val === null || !is_numeric($val)) {
            return (int) $default;
        }
        return (int) $val;
    }

    public static function requireSecret($key, $minBytes = 16)
    {
        $val = self::get($key, '');
        if (!is_string($val) || strlen($val) < $minBytes) {
            throw new RuntimeException("Required secret environment variable {$key} is missing or shorter than {$minBytes} bytes.");
        }
        return $val;
    }
}
