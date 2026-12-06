<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/Config.class.php';
require_once __DIR__ . '/SecurityBootstrap.php';
require_once __DIR__ . '/StructuredLogger.php';

/**
 * Environment-configured transactional email sender.
 *
 * Security improvements:
 * - Eliminates hardcoded Gmail username and application password.
 * - HTML-escapes recipient display name and dynamic parameters.
 * - Logs delivery errors cleanly via StructuredLogger without exposing SMTP secrets.
 */
class Email
{
    /**
     * Backward-compatible wrapper used by User::addEmailOTP().
     */
    public static function sendEmail($user_id, $otp)
    {
        $user = User::fetchUser($user_id);
        if (!is_array($user)) {
            return false;
        }
        return self::sendOTP($user, $otp);
    }

    public static function sendOTP($user, $otp)
    {
        $recipientEmail = isset($user['email']) ? trim((string) $user['email']) : '';
        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $safeName = SecurityBootstrap::escape($user['full_name'] ?? 'User');
        $safeOtp = SecurityBootstrap::escape((string) $otp);

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = Config::smtpHost();
            $mail->Port = Config::smtpPort();
            $smtpUser = Config::smtpUser();
            $smtpPass = Config::smtpPass();
            $mail->SMTPAuth = ($smtpUser !== '' && $smtpPass !== '');
            if ($mail->SMTPAuth) {
                $mail->Username = $smtpUser;
                $mail->Password = $smtpPass;
            }
            $secure = strtolower((string) Config::smtpSecure());
            if ($secure === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($secure === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            }

            $mail->setFrom(Config::smtpFromEmail(), Config::smtpFromName());
            $mail->addAddress($recipientEmail, $user['full_name'] ?? '');
            $mail->isHTML(true);
            $mail->Subject = 'Verification OTP - ' . Config::smtpFromName();
            $mail->Body = '<p>Hi ' . $safeName . ',</p>'
                . '<p>Your one-time verification code is: <strong>' . $safeOtp . '</strong></p>'
                . '<p>This code expires in 15 minutes and can only be used once. Do not share it with anyone.</p>';
            $mail->AltBody = "Hi " . ($user['full_name'] ?? 'User')
                . ", your one-time verification code is: {$otp}. It expires in 15 minutes.";
            $mail->send();
            return true;
        } catch (Exception $e) {
            StructuredLogger::error('email_delivery_failed', [
                'host' => Config::smtpHost(),
                'reason' => $mail->ErrorInfo,
            ]);
            return false;
        }
    }
}
