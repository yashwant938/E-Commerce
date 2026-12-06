<?php
require_once __DIR__ . '/EnvConfig.php';

/**
 * Environment-driven application configuration.
 *
 * All credentials, cryptographic keys, payment keys, and SMTP secrets are loaded
 * strictly from runtime environment variables (or a local untracked `.env` file).
 * Zero live secrets are stored in source control.
 */
class Config
{
    public static function dbHost()
    {
        return EnvConfig::get('DB_HOST', '127.0.0.1');
    }

    public static function dbPort()
    {
        return EnvConfig::getInt('DB_PORT', 3306);
    }

    public static function dbName()
    {
        return EnvConfig::get('DB_NAME', 'fcs');
    }

    public static function dbUser()
    {
        return EnvConfig::get('DB_USER', 'fcs_app');
    }

    public static function dbPass()
    {
        return EnvConfig::get('DB_PASS', '');
    }

    public static function appEnv()
    {
        return EnvConfig::get('APP_ENV', 'development');
    }

    public static function isProduction()
    {
        return strtolower(self::appEnv()) === 'production';
    }

    public static function appBasePath()
    {
        return EnvConfig::get('APP_BASE_PATH', '');
    }

    public static function contractSigningKey()
    {
        return EnvConfig::requireSecret('CONTRACT_SIGNING_KEY', 32);
    }

    public static function webhookSecret()
    {
        return EnvConfig::requireSecret('ESCROW_WEBHOOK_SECRET', 32);
    }

    public static function captchaSiteKey()
    {
        return EnvConfig::get('RECAPTCHA_SITE_KEY', '');
    }

    public static function captchaSecretKey()
    {
        return EnvConfig::get('RECAPTCHA_SECRET_KEY', '');
    }

    public static function captchaEnabled()
    {
        return EnvConfig::getBool('RECAPTCHA_ENABLED', self::captchaSecretKey() !== '');
    }

    public static function razorpayKeyId()
    {
        return EnvConfig::get('RAZORPAY_KEY_ID', '');
    }

    public static function razorpayKeySecret()
    {
        return EnvConfig::get('RAZORPAY_KEY_SECRET', '');
    }

    public static function paymentSandboxMode()
    {
        return EnvConfig::getBool('PAYMENT_SANDBOX_MODE', false);
    }

    public static function kycApiUrl()
    {
        return EnvConfig::get('KYC_API_URL', '');
    }

    public static function kycSandboxMode()
    {
        return EnvConfig::getBool('KYC_SANDBOX_MODE', false);
    }

    public static function smtpHost()
    {
        return EnvConfig::get('SMTP_HOST', 'mailpit');
    }

    public static function smtpPort()
    {
        return EnvConfig::getInt('SMTP_PORT', 1025);
    }

    public static function smtpUser()
    {
        return EnvConfig::get('SMTP_USER', '');
    }

    public static function smtpPass()
    {
        return EnvConfig::get('SMTP_PASS', '');
    }

    public static function smtpFromEmail()
    {
        return EnvConfig::get('SMTP_FROM_EMAIL', 'noreply@example.invalid');
    }

    public static function smtpFromName()
    {
        return EnvConfig::get('SMTP_FROM_NAME', 'Cyb3rC1ph3r Marketplace');
    }

    public static function smtpSecure()
    {
        return EnvConfig::get('SMTP_SECURE', 'tls');
    }

    public static function trustedProxies()
    {
        $raw = EnvConfig::get('TRUSTED_PROXIES', '');
        if ($raw === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    public static function uploadStorageDir()
    {
        return EnvConfig::get('UPLOAD_STORAGE_DIR', dirname(__DIR__, 2) . '/storage/uploads');
    }

    public static function logFilePath()
    {
        return EnvConfig::get('APP_LOG_FILE', dirname(__DIR__, 2) . '/storage/logs/app.jsonl');
    }

    public static function cacheDir()
    {
        return EnvConfig::get('APP_CACHE_DIR', dirname(__DIR__, 2) . '/storage/cache');
    }
}
