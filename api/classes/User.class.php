<?php
require_once __DIR__ . '/StructuredLogger.php';

/**
 * Hardened User data-access model.
 *
 * Improvements over legacy implementation:
 * - Eliminates the 4-subquery N+1 & duplicate user_ip query in fetchAllUserWithAuth()
 *   using a single-pass CTE aggregation with indexed joins and pagination.
 * - Adds session revocation (`revokeSession`, `revokeAllUserSessions`) on logout & password reset.
 * - Enforces `isVerified = 0` when fetching active OTPs and atomic transactions in verifyEmail().
 * - Invalidates all remaining reset links when a password is updated.
 */
class User
{
    public static $db;

    public static function constructStatic($db)
    {
        self::$db = $db;
    }

    public static function fetchUser($user_id)
    {
        $db = self::$db;
        try {
            $stmt = $db->prepare('SELECT * FROM users WHERE user_id = :user_id LIMIT 1');
            $stmt->execute(['user_id' => (int) $user_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            StructuredLogger::error('user_fetch_failed', ['code' => $e->getCode()]);
            return false;
        }
    }

    public static function fetchOTPCount($user_id, $otp_type)
    {
        try {
            $stmt = self::$db->prepare(
                'SELECT COUNT(otp_id) AS otp_count FROM email_otp WHERE user_id = :user_id AND otp_type = :otp_type'
            );
            $stmt->execute([
                'user_id' => (int) $user_id,
                'otp_type' => (int) $otp_type,
            ]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function fetchAllUser($limit = 100, $offset = 0)
    {
        try {
            $limit = max(1, min(500, (int) $limit));
            $offset = max(0, (int) $offset);
            $stmt = self::$db->prepare('SELECT * FROM users ORDER BY user_id DESC LIMIT :limit OFFSET :offset');
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Single-pass CTE query replacing 4 correlated subqueries (including duplicate user_ip).
     */
    public static function fetchAllUserWithAuth($limit = 100, $offset = 0)
    {
        try {
            $limit = max(1, min(500, (int) $limit));
            $offset = max(0, (int) $offset);
            $sql = 'WITH latest_auth AS (
                        SELECT user_id, MAX(session_id) AS max_sid
                        FROM auth_token
                        GROUP BY user_id
                    ),
                    contract_counts AS (
                        SELECT user_id, COUNT(*) AS contracts
                        FROM (
                            SELECT created_by AS user_id FROM property
                            UNION ALL
                            SELECT buyer_id AS user_id FROM property WHERE buyer_id IS NOT NULL
                        ) AS party_rows
                        GROUP BY user_id
                    )
                    SELECT u.user_id, u.full_name, u.email, u.isActive, u.isKYC, u.isEmailVerified, u.created_on,
                           at.login_on AS loggedin_on,
                           at.user_ip AS user_ip,
                           COALESCE(cc.contracts, 0) AS contracts
                    FROM users u
                    LEFT JOIN latest_auth la ON la.user_id = u.user_id
                    LEFT JOIN auth_token at ON at.session_id = la.max_sid
                    LEFT JOIN contract_counts cc ON cc.user_id = u.user_id
                    ORDER BY u.user_id DESC
                    LIMIT :limit OFFSET :offset';
            $stmt = self::$db->prepare($sql);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            StructuredLogger::error('fetch_all_user_with_auth_failed', ['code' => $e->getCode()]);
            return false;
        }
    }

    public static function addUser($full_name, $email, $password)
    {
        $db = self::$db;
        try {
            $created_on = date('Y-m-d H:i:s');
            $sql = 'INSERT INTO users (full_name, email, password, created_on, `address`)
                    VALUES (:full_name, :email, :password, :created_on, \'\')';
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'full_name' => $full_name,
                'email' => $email,
                'password' => $password,
                'created_on' => $created_on,
            ]);
            if ($stmt->rowCount()) {
                return $db->lastInsertId();
            }
        } catch (PDOException $e) {
            StructuredLogger::error('user_insert_failed', ['code' => $e->getCode()]);
            return false;
        }
        return false;
    }

    public static function addEmailOTP($user_id, $code, $expire_on, $otp_type)
    {
        $db = self::$db;
        try {
            if (!Email::sendEmail($user_id, $code)) {
                return false;
            }
            $created_on = date('Y-m-d H:i:s');
            $sql = 'INSERT INTO email_otp (user_id, code, expire_on, created_on, otp_type)
                    VALUES (:user_id, :code, :expire_on, :created_on, :otp_type)';
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'user_id' => (int) $user_id,
                'code' => (string) $code,
                'expire_on' => $expire_on,
                'created_on' => $created_on,
                'otp_type' => (int) $otp_type,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function updateAadhar($user_id, $addhar_file)
    {
        try {
            $stmt = self::$db->prepare(
                'UPDATE users SET addhar_file = :addhar_file, modified_on = :modified_on WHERE user_id = :user_id'
            );
            $stmt->execute([
                'addhar_file' => $addhar_file,
                'modified_on' => date('Y-m-d H:i:s'),
                'user_id' => (int) $user_id,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function toggleActive($user_id)
    {
        try {
            $stmt = self::$db->prepare(
                'UPDATE users SET isActive = IF(isActive = 1, 0, 1), modified_on = :modified_on WHERE user_id = :user_id'
            );
            $stmt->execute([
                'modified_on' => date('Y-m-d H:i:s'),
                'user_id' => (int) $user_id,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function updateEKYC($user_id, $full_name, $addhar_file, $address, $kyc_email)
    {
        try {
            $stmt = self::$db->prepare(
                'UPDATE users
                 SET full_name = :full_name, addhar_file = :addhar_file, `address` = :address,
                     modified_on = :modified_on, isKYC = 1, isDocVerified = 1, kyc_email = :kyc_email
                 WHERE user_id = :user_id'
            );
            $stmt->execute([
                'full_name' => $full_name,
                'kyc_email' => $kyc_email,
                'address' => $address,
                'addhar_file' => $addhar_file,
                'modified_on' => date('Y-m-d H:i:s'),
                'user_id' => (int) $user_id,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function updateUserDetails($user_id, $full_name, $address)
    {
        try {
            $stmt = self::$db->prepare(
                'UPDATE users SET full_name = :full_name, `address` = :address, modified_on = :modified_on WHERE user_id = :user_id'
            );
            $stmt->execute([
                'full_name' => $full_name,
                'address' => $address,
                'modified_on' => date('Y-m-d H:i:s'),
                'user_id' => (int) $user_id,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function fetchResetLink($link)
    {
        try {
            $stmt = self::$db->prepare('SELECT * FROM email_otp WHERE link = :link LIMIT 1');
            $stmt->execute(['link' => (string) $link]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function verifyResetOTP($user_id, $otp_id, $link, $link_expire_on)
    {
        try {
            $stmt = self::$db->prepare(
                'UPDATE email_otp
                 SET isVerified = 1, verified_on = :verified_on, link = :link, link_expire_on = :link_expire_on
                 WHERE otp_id = :otp_id AND user_id = :user_id AND isVerified = 0'
            );
            $stmt->execute([
                'verified_on' => date('Y-m-d H:i:s'),
                'otp_id' => (int) $otp_id,
                'user_id' => (int) $user_id,
                'link' => $link,
                'link_expire_on' => $link_expire_on,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function verifyEmail($user_id, $otp_id)
    {
        $db = self::$db;
        try {
            $db->beginTransaction();
            $stmt = $db->prepare(
                'UPDATE email_otp SET isVerified = 1, verified_on = :verified_on
                 WHERE otp_id = :otp_id AND user_id = :user_id AND isVerified = 0'
            );
            $stmt->execute([
                'verified_on' => date('Y-m-d H:i:s'),
                'otp_id' => (int) $otp_id,
                'user_id' => (int) $user_id,
            ]);
            if ($stmt->rowCount() !== 1) {
                $db->rollBack();
                return false;
            }
            $stmt2 = $db->prepare('UPDATE users SET isEmailVerified = 1 WHERE user_id = :user_id');
            $stmt2->execute(['user_id' => (int) $user_id]);
            $db->commit();
            return true;
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return false;
        }
    }

    public static function markLinkDone($link)
    {
        try {
            $stmt = self::$db->prepare('UPDATE email_otp SET isLinkUsed = 1 WHERE link = :link AND isLinkUsed = 0');
            $stmt->execute(['link' => (string) $link]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Update password, invalidate all active auth sessions, and mark other reset links used.
     */
    public static function resetPass($user_id, $password)
    {
        $db = self::$db;
        try {
            $db->beginTransaction();
            $timestamp = date('Y-m-d H:i:s');
            $stmt = $db->prepare(
                'UPDATE users SET `password` = :password, modified_on = :modified_on WHERE user_id = :user_id'
            );
            $stmt->execute([
                'password' => $password,
                'modified_on' => $timestamp,
                'user_id' => (int) $user_id,
            ]);
            if ($stmt->rowCount() === 0) {
                $db->rollBack();
                return false;
            }
            $stmtRevoke = $db->prepare(
                'UPDATE auth_token SET isactive = 0, logout_on = :logout_on WHERE user_id = :user_id AND isactive = 1'
            );
            $stmtRevoke->execute(['logout_on' => $timestamp, 'user_id' => (int) $user_id]);

            $stmtLinks = $db->prepare(
                'UPDATE email_otp SET isLinkUsed = 1 WHERE user_id = :user_id AND otp_type = 1 AND isLinkUsed = 0'
            );
            $stmtLinks->execute(['user_id' => (int) $user_id]);

            $db->commit();
            return true;
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return false;
        }
    }

    public static function isExist($email)
    {
        try {
            $stmt = self::$db->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
            $stmt->execute(['email' => $email]);
            return $stmt->fetch(PDO::FETCH_ASSOC) !== false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function fetchUserByEmail($email)
    {
        try {
            $stmt = self::$db->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
            $stmt->execute(['email' => $email]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function fetchEmailOTP($user_id, $otp_type)
    {
        try {
            $stmt = self::$db->prepare(
                'SELECT * FROM email_otp
                 WHERE user_id = :user_id AND otp_type = :otp_type AND isVerified = 0
                 ORDER BY otp_id DESC LIMIT 1'
            );
            $stmt->execute([
                'user_id' => (int) $user_id,
                'otp_type' => (int) $otp_type,
            ]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function addUserAuth($session_uid, $user_id, $auth_token, $user_ip)
    {
        try {
            $stmt = self::$db->prepare(
                'INSERT INTO auth_token (session_uid, user_id, auth_token, login_on, user_ip)
                 VALUES (:session_uid, :user_id, :auth_token, :login_on, :user_ip)'
            );
            $stmt->execute([
                'session_uid' => $session_uid,
                'user_id' => (int) $user_id,
                'auth_token' => $auth_token,
                'login_on' => date('Y-m-d H:i:s'),
                'user_ip' => $user_ip,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function revokeSession($session_uid, $user_id)
    {
        try {
            $stmt = self::$db->prepare(
                'UPDATE auth_token SET isactive = 0, logout_on = :logout_on
                 WHERE session_uid = :session_uid AND user_id = :user_id AND isactive = 1'
            );
            $stmt->execute([
                'logout_on' => date('Y-m-d H:i:s'),
                'session_uid' => (string) $session_uid,
                'user_id' => (int) $user_id,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function revokeAllUserSessions($user_id)
    {
        try {
            $stmt = self::$db->prepare(
                'UPDATE auth_token SET isactive = 0, logout_on = :logout_on WHERE user_id = :user_id AND isactive = 1'
            );
            $stmt->execute([
                'logout_on' => date('Y-m-d H:i:s'),
                'user_id' => (int) $user_id,
            ]);
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }
}
