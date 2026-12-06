<?php
require_once __DIR__ . '/Config.class.php';
require_once __DIR__ . '/StructuredLogger.php';

/**
 * Hardened outbound HTTP client for external verification services (e.g., e-KYC).
 *
 * Security fixes over legacy implementation:
 * - Enforces TLS certificate & hostname verification (`SSL_VERIFYPEER = true`, `SSL_VERIFYHOST = 2`).
 * - Enforces strict connect & total request timeouts (no infinite hangs).
 * - Disables automatic HTTP redirect following (blocks SSRF redirect chains).
 * - Serializes JSON payloads safely with `json_encode()` instead of string concatenation.
 * - Validates destination scheme (`https` required in production) and blocks link-local metadata IPs.
 */
class API
{
    public static function isSafeUrl($url)
    {
        if (!is_string($url) || trim($url) === '') {
            return false;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        if (Config::isProduction() && $scheme !== 'https') {
            return false;
        }
        if (!in_array($scheme, ['https', 'http'], true)) {
            return false;
        }
        $host = strtolower($parts['host']);
        // Block cloud metadata endpoints explicitly
        if (in_array($host, ['169.254.169.254', 'metadata.google.internal', '169.254.170.2'], true)) {
            return false;
        }
        return true;
    }

    public static function request($method, $url, $body = null)
    {
        $method = strtoupper(trim((string) $method));
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH'], true)) {
            throw new InvalidArgumentException('Unsupported HTTP method.');
        }
        if (!self::isSafeUrl($url)) {
            StructuredLogger::security('outbound_ssrf_blocked', ['url' => $url]);
            return json_encode(['status' => 'error', 'message' => 'Invalid external endpoint configuration.']);
        }

        $payload = null;
        if (is_array($body)) {
            $payload = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } elseif (is_string($body)) {
            $payload = $body;
        }

        $ch = curl_init();
        $opts = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ];
        if ($payload !== null && $method !== 'GET') {
            $opts[CURLOPT_POSTFIELDS] = $payload;
        }

        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch);
        $errNo = curl_errno($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errNo !== 0 || $response === false) {
            StructuredLogger::error('external_api_error', ['errno' => $errNo, 'url' => parse_url($url, PHP_URL_HOST)]);
            return json_encode(['status' => 'error', 'message' => 'External verification service unreachable.']);
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            return json_encode(['status' => 'error', 'message' => 'External verification failed.', 'http_code' => $httpCode]);
        }

        return $response;
    }

    /**
     * Verify e-KYC credentials via configured external service or explicit sandbox mode.
     * Fails CLOSED if neither sandbox mode nor a valid KYC_API_URL is configured.
     */
    public static function verifyKycCredentials($kycEmail, $kycPassword)
    {
        $email = trim((string) $kycEmail);
        $password = (string) $kycPassword;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            return ['status' => 'error', 'message' => 'Valid e-KYC email and password are required.'];
        }

        if (Config::kycSandboxMode()) {
            $sandboxPass = EnvConfig::get('KYC_SANDBOX_PASSCODE', '');
            if ($sandboxPass !== '' && hash_equals($sandboxPass, $password)) {
                return ['status' => 'success', 'mode' => 'sandbox'];
            }
            return ['status' => 'error', 'message' => 'Invalid sandbox e-KYC credentials.'];
        }

        $url = Config::kycApiUrl();
        if ($url === '') {
            return ['status' => 'error', 'message' => 'e-KYC verification service is not configured.'];
        }

        $raw = self::request('POST', $url, [
            'email' => $email,
            'password' => $password,
        ]);
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded) || ($decoded['status'] ?? '') !== 'success') {
            return ['status' => 'error', 'message' => 'e-KYC verification failed.'];
        }
        return $decoded;
    }
}
