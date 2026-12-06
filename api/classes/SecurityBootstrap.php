<?php
/**
 * Central HTTP security headers, hardened session lifecycle, and HTML output escaping.
 */
class SecurityBootstrap
{
    const SESSION_IDLE_TIMEOUT = 1800; // 30 minutes

    public static function isHttps()
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        return false;
    }

    /**
     * Start PHP session with strict OWASP cookie hardening and idle timeout enforcement.
     */
    public static function startSecureSession()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = self::isHttps();
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.cookie_httponly', '1');
        @ini_set('session.cookie_samesite', 'Lax');
        if ($secure) {
            @ini_set('session.cookie_secure', '1');
        }
        if (PHP_VERSION_ID >= 70300) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_start();

        $now = time();
        if (isset($_SESSION['_last_activity']) && ($now - (int) $_SESSION['_last_activity']) > self::SESSION_IDLE_TIMEOUT) {
            self::destroySession();
            session_start();
        }
        $_SESSION['_last_activity'] = $now;
    }

    /**
     * Regenerate session ID to defeat session fixation on privilege boundaries (login/signup/admin).
     */
    public static function regenerateSession()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['_last_activity'] = time();
            $_SESSION['_rotated_at'] = time();
        }
    }

    /**
     * Thoroughly terminate the session and expire the client cookie.
     */
    public static function destroySession()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'] ?? '/',
                $params['domain'] ?? '',
                (bool) ($params['secure'] ?? false),
                true
            );
        }
        session_destroy();
    }

    /**
     * Return standard OWASP HTTP security headers.
     */
    public static function securityHeaders($isHttps = null)
    {
        $https = $isHttps === null ? self::isHttps() : (bool) $isHttps;
        $headers = [
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'geolocation=(), microphone=(), camera=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://ajax.googleapis.com https://cdnjs.cloudflare.com https://www.google.com https://www.gstatic.com https://kit.fontawesome.com https://checkout.razorpay.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://use.typekit.net https://fonts.googleapis.com; img-src 'self' data: https:; font-src 'self' data: https://use.typekit.net https://fonts.gstatic.com https://ka-f.fontawesome.com; frame-src https://www.google.com https://api.razorpay.com; object-src 'none'; base-uri 'self'; frame-ancestors 'none'",
        ];
        if ($https) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        return $headers;
    }

    /**
     * Send headers via PHP SAPI (for standalone scripts like khuljasimsim/login.php).
     */
    public static function sendSecurityHeaders()
    {
        if (headers_sent()) {
            return;
        }
        foreach (self::securityHeaders() as $name => $value) {
            header($name . ': ' . $value);
        }
    }

    /**
     * Attach security headers to a PSR-7 Response (for Slim 4 middleware).
     */
    public static function applyHeadersToResponse($response)
    {
        foreach (self::securityHeaders() as $name => $value) {
            $response = $response->withHeader($name, $value);
        }
        return $response;
    }

    /**
     * Context-safe HTML output encoding helper.
     */
    public static function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Validate password strength server-side (NIST-aligned minimum 8 chars + complexity).
     */
    public static function validatePasswordStrength($password)
    {
        $pw = (string) $password;
        if (strlen($pw) < 8 || strlen($pw) > 128) {
            return ['ok' => false, 'error' => 'Password must be between 8 and 128 characters.'];
        }
        if (!preg_match('/[A-Z]/', $pw) || !preg_match('/[a-z]/', $pw) || !preg_match('/[0-9]/', $pw)) {
            return ['ok' => false, 'error' => 'Password must contain uppercase, lowercase, and numeric characters.'];
        }
        return ['ok' => true, 'error' => null];
    }
}
