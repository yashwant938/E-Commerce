<?php
require_once __DIR__ . '/Config.class.php';

/**
 * Hardened utility & helper class.
 *
 * Security improvements:
 * - CSPRNG random_int() / random_bytes() replacing weak rand() / mt_rand().
 * - Strict table/column allowlist in CheckIfUniqueIDexist() eliminating SQL identifier injection.
 * - Trusted-proxy-aware client IP resolution preventing spoofed X-Forwarded-For bypasses.
 * - UTF-8 ENT_QUOTES HTML output encoding in filterInput().
 */
class Functions
{
    private static $db;

    /**
     * Strict allowlist of (table => [columns]) permitted for UID uniqueness lookups.
     */
    private static $allowedTablesColumns = [
        'auth_token' => ['session_uid', 'auth_token'],
        'property'   => ['property_uid'],
        'email_otp'  => ['link'],
        'payment'    => ['receipt_id', 'razorpay_order_id'],
    ];

    public static function constructStatic($db)
    {
        self::$db = $db;
    }

    public static function cleanString($string)
    {
        $string = str_replace(' ', '-', (string) $string);
        return preg_replace('/[^A-Za-z0-9\-]/', '', $string);
    }

    public static function cleanStringOnlyCharacter($string)
    {
        return preg_replace('/[^A-Za-z]/', '', (string) $string);
    }

    public static function cleanStringOnlyNumber($string)
    {
        return preg_replace('/[^0-9]/', '', (string) $string);
    }

    /**
     * Cryptographically secure random alphanumeric string via random_int().
     */
    public static function randomString($length = 16)
    {
        $length = max(1, (int) $length);
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $maxIndex = strlen($characters) - 1;
        $str = '';
        for ($i = 0; $i < $length; $i++) {
            $str .= $characters[random_int(0, $maxIndex)];
        }
        return $str;
    }

    public static function generateRandomString($length = 32)
    {
        return self::randomString($length);
    }

    public static function get_rand_critical_small($length = 30)
    {
        $length = max(8, (int) $length);
        $characters = '0123456789abcdefghijklmnopqrstuvwxyz';
        $maxIndex = strlen($characters) - 1;
        $str = '';
        for ($i = 0; $i < $length; $i++) {
            $str .= $characters[random_int(0, $maxIndex)];
        }
        return $str;
    }

    public static function isValidEmail($email)
    {
        return is_string($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function isNumber($val)
    {
        return is_scalar($val) && preg_match('/\A[0-9]+\z/', (string) $val) === 1;
    }

    public static function isPriceDecimal($val, $maxPrice = 999999999.99)
    {
        if (!is_scalar($val)) {
            return false;
        }
        $str = trim((string) $val);
        if (!preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $str)) {
            return false;
        }
        $num = (float) $str;
        return $num > 0 && $num <= (float) $maxPrice;
    }

    public static function isValidDate($date)
    {
        return self::check_if_valid_date($date);
    }

    /**
     * Backward-compatible unique ID helper supporting ($column, $table, $size) order.
     */
    public static function GetUniqueID($column_name, $table_name, $size)
    {
        return self::getUniqueID($table_name, $column_name, $size);
    }

    public static function GetUniqueIDSmall($column_name, $table_name, $size)
    {
        self::assertAllowedTableColumn($table_name, $column_name);
        $attempts = 0;
        do {
            $uid = self::get_rand_critical_small($size);
            $attempts++;
            if ($attempts > 25) {
                throw new RuntimeException('Unable to generate unique token.');
            }
        } while (self::CheckIfUniqueIDexist($table_name, $column_name, $uid));
        return $uid;
    }

    /**
     * Cryptographically secure hex token (2 * $bytes characters).
     */
    public static function secureHexToken($bytes = 32)
    {
        return bin2hex(random_bytes(max(16, (int) $bytes)));
    }

    /**
     * Cryptographically secure numeric OTP (default 6 digits: 100000-999999).
     */
    public static function generateSecureOtp($digits = 6)
    {
        $digits = max(6, min(8, (int) $digits));
        $min = (int) pow(10, $digits - 1);
        $max = (int) pow(10, $digits) - 1;
        return (string) random_int($min, $max);
    }

    public static function getUniqueID($table_name, $column_name, $size)
    {
        self::assertAllowedTableColumn($table_name, $column_name);
        $attempts = 0;
        do {
            $uid = self::randomString($size);
            $attempts++;
            if ($attempts > 25) {
                throw new RuntimeException('Unable to generate unique identifier.');
            }
        } while (self::CheckIfUniqueIDexist($table_name, $column_name, $uid));
        return $uid;
    }

    public static function assertAllowedTableColumn($table_name, $column_name)
    {
        $table = (string) $table_name;
        $column = (string) $column_name;
        if (!isset(self::$allowedTablesColumns[$table]) ||
            !in_array($column, self::$allowedTablesColumns[$table], true)) {
            throw new InvalidArgumentException('Disallowed table or column identifier.');
        }
    }

    public static function CheckIfUniqueIDexist($table_name, $column_name, $uid)
    {
        self::assertAllowedTableColumn($table_name, $column_name);
        $sql = sprintf('SELECT 1 FROM `%s` WHERE `%s` = :uid LIMIT 1', $table_name, $column_name);
        $stmt = self::$db->prepare($sql);
        $stmt->execute([':uid' => (string) $uid]);
        return $stmt->fetch() !== false;
    }

    public static function check_if_valid_date($date)
    {
        if (!is_string($date) || !preg_match('/\A\d{2}-\d{2}-\d{4}\z/', $date)) {
            return false;
        }
        $parts = explode('-', $date);
        return checkdate((int) $parts[1], (int) $parts[0], (int) $parts[2]);
    }

    public static function date_db_format($date)
    {
        if (!self::check_if_valid_date($date)) {
            return null;
        }
        $dt = DateTime::createFromFormat('d-m-Y', $date);
        return $dt ? $dt->format('Y-m-d') : null;
    }

    public static function date_disp_format($date)
    {
        if (empty($date)) {
            return '';
        }
        $ts = strtotime((string) $date);
        return $ts === false ? '' : date('d-m-Y', $ts);
    }

    public static function date_time_disp_format($date)
    {
        if (empty($date)) {
            return '';
        }
        $ts = strtotime((string) $date);
        return $ts === false ? '' : date('d-m-Y H:i:s', $ts);
    }

    /**
     * Resolve client IP safely. Only trusts X-Forwarded-For if REMOTE_ADDR
     * is explicitly configured in TRUSTED_PROXIES.
     */
    public static function get_client_ip()
    {
        $remote = isset($_SERVER['REMOTE_ADDR']) ? trim((string) $_SERVER['REMOTE_ADDR']) : '0.0.0.0';
        $trusted = Config::trustedProxies();
        if (!empty($trusted) && in_array($remote, $trusted, true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $hops = array_map('trim', explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']));
            foreach ($hops as $candidate) {
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }
        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
    }

    public static function filterInput($data)
    {
        return htmlspecialchars(trim((string) $data), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
