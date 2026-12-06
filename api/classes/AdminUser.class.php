<?php
class AdminUser
{
    public static $db;

    public static function constructStatic($db)
    {
        self::$db = $db;
    }

    public static function fetchUserByUsername($username)
    {
        try {
            $stmt = self::$db->prepare('SELECT * FROM admin_users WHERE username = :username AND active = 1 LIMIT 1');
            $stmt->execute(['username' => (string) $username]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: false;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function addUserAuth($admin_id, $user_ip)
    {
        try {
            $stmt = self::$db->prepare(
                'INSERT INTO admin_auth (admin_id, login_on, user_ip) VALUES (:admin_id, :login_on, :user_ip)'
            );
            $stmt->execute([
                'admin_id' => (int) $admin_id,
                'login_on' => date('Y-m-d H:i:s'),
                'user_ip' => (string) $user_ip,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }

    public static function revokeSessions($admin_id)
    {
        try {
            $stmt = self::$db->prepare(
                'UPDATE admin_auth SET isactive = 0, logout_on = :logout_on WHERE admin_id = :admin_id AND isactive = 1'
            );
            $stmt->execute([
                'logout_on' => date('Y-m-d H:i:s'),
                'admin_id' => (int) $admin_id,
            ]);
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }
}
