<?php
require_once __DIR__ . '/Config.class.php';

/**
 * Structured JSON-Lines application & security audit logger.
 * Automatically redacts sensitive credential fields before persistence.
 */
class StructuredLogger
{
    private static $redactedKeys = [
        'password', 'pass', 'repassword', 'new_pass', 'renew_pass',
        'kyc_password', 'secret', 'token', 'auth_token', 'csrf_token',
        'signature', 'razorpay_signature', 'api_key', 'authorization',
    ];

    public static function redact(array $context)
    {
        $clean = [];
        foreach ($context as $k => $v) {
            $lower = strtolower((string) $k);
            $shouldRedact = false;
            foreach (self::$redactedKeys as $needle) {
                if (strpos($lower, $needle) !== false) {
                    $shouldRedact = true;
                    break;
                }
            }
            if ($shouldRedact) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = self::redact($v);
            } else {
                $clean[$k] = $v;
            }
        }
        return $clean;
    }

    public static function log($level, $event, array $context = [])
    {
        $entry = [
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => strtoupper((string) $level),
            'event' => (string) $event,
            'request_id' => $_SERVER['HTTP_X_REQUEST_ID'] ?? null,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'cli',
            'context' => self::redact($context),
        ];
        $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        $logPath = Config::logFilePath();
        $dir = dirname($logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            @file_put_contents($logPath, $line, FILE_APPEND | LOCK_EX);
        } else {
            @error_log(trim($line));
        }
        return $entry;
    }

    public static function info($event, array $context = [])
    {
        return self::log('INFO', $event, $context);
    }

    public static function warning($event, array $context = [])
    {
        return self::log('WARNING', $event, $context);
    }

    public static function error($event, array $context = [])
    {
        return self::log('ERROR', $event, $context);
    }

    public static function security($event, array $context = [])
    {
        return self::log('SECURITY', $event, $context);
    }
}
