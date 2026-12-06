<?php
require_once __DIR__ . '/../api/autoload/init.php';
require_once __DIR__ . '/../api/classes/SecurityBootstrap.php';
require_once __DIR__ . '/../api/classes/RateLimiter.php';
require_once __DIR__ . '/../api/classes/StructuredLogger.php';
require_once __DIR__ . '/../files/include/php-csrf.php';

SecurityBootstrap::startSecureSession();
SecurityBootstrap::sendSecurityHeaders();

$csrf = new CSRF('admin-csrf-hashes', 'csrf_token', 300, 64);
$rateLimiter = new RateLimiter();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['username'])) {
    $clientIp = Functions::get_client_ip();
    $limit = $rateLimiter->consume('admin_login', $clientIp, 5, 300);

    if (!$limit['allowed']) {
        $msg = 'Too many login attempts. Please retry in ' . (int) $limit['retry_after'] . ' seconds.';
        StructuredLogger::security('admin_login_rate_limited', ['ip' => $clientIp]);
    } elseif (!$csrf->validate('admin-login-form')) {
        $msg = 'Invalid or expired security token. Please refresh and try again.';
        StructuredLogger::security('admin_login_csrf_failed', ['ip' => $clientIp]);
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $msg = 'Username and password are required.';
        } else {
            try {
                $db = Database::getInstance();
                AdminUser::constructStatic($db);
                Functions::constructStatic($db);
                $user = AdminUser::fetchUserByUsername($username);
                if (is_array($user) && password_verify($password, (string) $user['password'])) {
                    $rateLimiter->reset('admin_login', $clientIp);
                    SecurityBootstrap::regenerateSession();
                    AdminUser::addUserAuth($user['admin_id'], $clientIp);
                    $_SESSION['login'] = true;
                    $_SESSION['user_uid'] = (int) $user['admin_id'];
                    $_SESSION['full_name'] = (string) $user['full_name'];
                    $_SESSION['username'] = (string) $user['username'];
                    $_SESSION['is_super_user'] = 1;
                    StructuredLogger::security('admin_login_success', ['admin_id' => (int) $user['admin_id']]);
                    header('Location: index.php');
                    exit();
                }
                StructuredLogger::security('admin_login_failed', ['username' => $username, 'ip' => $clientIp]);
                $msg = 'Incorrect username or password.';
            } catch (Throwable $e) {
                StructuredLogger::error('admin_login_error', ['exception' => get_class($e)]);
                $msg = 'Authentication service temporarily unavailable.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Admin Login · Cyb3rC1ph3r</title>
	<style>
		* { box-sizing: border-box; }
		html, body { margin: 0; padding: 0; height: 100%; background: #0f172a; font-family: system-ui, -apple-system, sans-serif; }
		.layer { min-height: 100%; display: flex; align-items: center; justify-content: center; padding: 24px; }
		.form { width: 100%; max-width: 420px; background: #1e293b; color: #f8fafc; padding: 36px 32px; border-radius: 14px; border: 1px solid #334155; box-shadow: 0 20px 50px rgba(0,0,0,0.4); }
		.heading { font-size: 22px; margin-bottom: 8px; text-align: center; }
		.sub { font-size: 13px; color: #94a3b8; text-align: center; margin-bottom: 24px; }
		.error { color: #fca5a5; background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.3); border-radius: 8px; padding: 10px 12px; font-size: 13px; margin-bottom: 18px; }
		.input { width: 100%; padding: 12px 14px; background: #0f172a; border: 1px solid #334155; border-radius: 8px; margin-bottom: 16px; color: #f8fafc; font-size: 15px; }
		.input:focus { outline: none; border-color: #38bdf8; }
		.submit { width: 100%; padding: 12px; background: #0ea5e9; color: #0f172a; font-weight: 700; border: none; border-radius: 8px; cursor: pointer; font-size: 15px; text-transform: uppercase; letter-spacing: 1px; }
		.submit:hover { background: #38bdf8; }
	</style>
</head>
<body>
	<div class="layer">
		<div class="form">
			<div class="heading">Admin <strong>Console</strong></div>
			<div class="sub">CSRF-protected · Rate-limited · Session-hardened</div>
			<?php if ($msg !== '') { ?>
				<div class="error" role="alert"><?php echo SecurityBootstrap::escape($msg); ?></div>
			<?php } ?>
			<form action="<?php echo SecurityBootstrap::escape($_SERVER['PHP_SELF'] ?? 'login.php'); ?>" method="post" autocomplete="off">
				<input type="text" class="input" placeholder="Admin Username" required name="username" autocomplete="username">
				<input type="password" class="input" placeholder="Password" required name="password" autocomplete="current-password">
				<?php echo $csrf->input('admin-login-form', 300, 2); ?>
				<button type="submit" class="submit">Sign In</button>
			</form>
		</div>
	</div>
</body>
</html>
