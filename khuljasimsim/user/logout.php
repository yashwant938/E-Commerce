<?php
require_once __DIR__ . '/../../api/autoload/init.php';
require_once __DIR__ . '/../../api/classes/SecurityBootstrap.php';

SecurityBootstrap::startSecureSession();
SecurityBootstrap::sendSecurityHeaders();

if (!empty($_SESSION['user_uid'])) {
    try {
        $db = Database::getInstance();
        AdminUser::constructStatic($db);
        AdminUser::revokeSessions((int) $_SESSION['user_uid']);
    } catch (Throwable $e) {
        // Proceed with local session destruction even if DB is unreachable.
    }
}

SecurityBootstrap::destroySession();
header('Location: ../login.php');
exit();
