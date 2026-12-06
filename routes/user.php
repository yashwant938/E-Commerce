<?php
if (!defined('app')) {
    die('Direct access not permitted');
}

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response as Psr7Response;
use Slim\Views\PhpRenderer;

require_once __DIR__ . '/../api/classes/FileUploadGuard.php';
require_once __DIR__ . '/../api/classes/SecurityBootstrap.php';
require_once __DIR__ . '/../api/classes/StructuredLogger.php';

/**
 * Helper to verify Google reCAPTCHA v2 token with fail-closed error handling.
 */
$verifyRecaptcha = function ($token) {
    if (!Config::captchaEnabled()) {
        return true;
    }
    $secret = Config::captchaSecretKey();
    if ($secret === '' || !is_string($token) || trim($token) === '') {
        return false;
    }
    $postData = http_build_query([
        'secret' => $secret,
        'response' => $token,
        'remoteip' => Functions::get_client_ip(),
    ]);
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $postData,
            'timeout' => 5,
        ],
    ]);
    $raw = @file_get_contents('https://www.google.com/recaptcha/api/siteverify', false, $ctx);
    if ($raw === false) {
        StructuredLogger::warning('recaptcha_verification_unreachable');
        return false;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) && !empty($decoded['success']);
};

$jsonResponse = function (Response $response, array $payload, $status = 200) {
    $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus((int) $status);
};

$app->post('/user/signup', function (Request $request, Response $response) use ($app, $csrf, $rateLimiter, $verifyRecaptcha) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    $data = (array) ($request->getParsedBody() ?? []);
    $clientIp = Functions::get_client_ip();

    $limit = $rateLimiter->consume('user_signup', $clientIp, 5, 300);
    if (!$limit['allowed']) {
        $_SESSION['error_message'] = 'Too many signup attempts. Please try again later.';
        StructuredLogger::security('signup_rate_limited', ['ip' => $clientIp]);
        return $response->withHeader('Location', $routeParser->urlFor('signUpForm'))->withStatus(302);
    }

    if (!$csrf->validate('signup-form')) {
        $_SESSION['error_message'] = 'Invalid or expired security token. Please refresh the page.';
        return $response->withHeader('Location', $routeParser->urlFor('signUpForm'))->withStatus(302);
    }

    if (Config::captchaEnabled() && !$verifyRecaptcha($data['g-recaptcha-response'] ?? '')) {
        $_SESSION['error_message'] = 'Captcha verification failed.';
        return $response->withHeader('Location', $routeParser->urlFor('signUpForm'))->withStatus(302);
    }

    $fullName = trim((string) ($data['full_name'] ?? ''));
    $email = strtolower(trim((string) ($data['email'] ?? '')));
    $rawPassword = (string) ($data['password'] ?? '');
    $rePassword = (string) ($data['repassword'] ?? $rawPassword);

    if ($fullName === '' || $email === '' || trim($rawPassword) === '') {
        $_SESSION['error_message'] = 'All fields are required.';
        return $response->withHeader('Location', $routeParser->urlFor('signUpForm'))->withStatus(302);
    }

    if (strlen($fullName) > 120) {
        $_SESSION['error_message'] = 'Full name must be 120 characters or fewer.';
        return $response->withHeader('Location', $routeParser->urlFor('signUpForm'))->withStatus(302);
    }

    if (!Functions::isValidEmail($email)) {
        $_SESSION['error_message'] = 'Invalid email address.';
        return $response->withHeader('Location', $routeParser->urlFor('signUpForm'))->withStatus(302);
    }

    if ($rawPassword !== $rePassword) {
        $_SESSION['error_message'] = 'Passwords do not match.';
        return $response->withHeader('Location', $routeParser->urlFor('signUpForm'))->withStatus(302);
    }

    $pwCheck = SecurityBootstrap::validatePasswordStrength($rawPassword);
    if (!$pwCheck['ok']) {
        $_SESSION['error_message'] = $pwCheck['error'];
        return $response->withHeader('Location', $routeParser->urlFor('signUpForm'))->withStatus(302);
    }

    $db = Database::getInstance();
    User::constructStatic($db);

    if (User::isExist($email)) {
        $_SESSION['error_message'] = 'An account with this email already exists.';
        return $response->withHeader('Location', $routeParser->urlFor('signUpForm'))->withStatus(302);
    }

    $passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);
    $userId = User::addUser($fullName, $email, $passwordHash);

    if ($userId) {
        $code = Functions::generateSecureOtp(6);
        $expireOn = date('Y-m-d H:i:s', strtotime('+15 minutes'));
        User::addEmailOTP($userId, $code, $expireOn, 0);

        SecurityBootstrap::regenerateSession();
        $_SESSION['isLoggedIn'] = true;
        $_SESSION['full_name'] = $fullName;
        $_SESSION['email'] = $email;
        $_SESSION['userId'] = (int) $userId;
        $_SESSION['isKYC'] = 0;
        $_SESSION['address'] = '';
        $_SESSION['isActive'] = 1;
        $_SESSION['addhar_file_name'] = '';
        $_SESSION['isEmailVerified'] = 0;

        StructuredLogger::security('user_registered', ['user_id' => (int) $userId]);
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    $_SESSION['error_message'] = 'Error while creating user account.';
    return $response->withHeader('Location', $routeParser->urlFor('signUpForm'))->withStatus(302);
})->setName('signup');

$app->post('/user/signin', function (Request $request, Response $response) use ($app, $csrf, $rateLimiter, $verifyRecaptcha) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    $data = (array) ($request->getParsedBody() ?? []);
    $clientIp = Functions::get_client_ip();

    $limit = $rateLimiter->consume('user_signin', $clientIp, 8, 300);
    if (!$limit['allowed']) {
        $_SESSION['error_message'] = 'Too many login attempts. Please wait before retrying.';
        StructuredLogger::security('login_rate_limited', ['ip' => $clientIp]);
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    if (!$csrf->validate('login-form')) {
        $_SESSION['error_message'] = 'Invalid or expired security token. Please refresh the page.';
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    if (Config::captchaEnabled() && !$verifyRecaptcha($data['g-recaptcha-response'] ?? '')) {
        $_SESSION['error_message'] = 'Captcha verification failed.';
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    $email = strtolower(trim((string) ($data['email'] ?? '')));
    $password = (string) ($data['password'] ?? '');

    if ($email === '' || trim($password) === '') {
        $_SESSION['error_message'] = 'All fields are required.';
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    $db = Database::getInstance();
    User::constructStatic($db);
    Functions::constructStatic($db);

    $user = User::fetchUserByEmail($email);
    if (!$user || !password_verify($password, (string) $user['password'])) {
        StructuredLogger::security('login_failed', ['ip' => $clientIp]);
        $_SESSION['error_message'] = 'Incorrect email or password.';
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    $sessionUid = Functions::GetUniqueID('session_uid', 'auth_token', 12);
    $authToken = Functions::secureHexToken(32);

    if (User::addUserAuth($sessionUid, $user['user_id'], hash('sha256', $authToken), $clientIp)) {
        $rateLimiter->reset('user_signin', $clientIp);
        SecurityBootstrap::regenerateSession();
        $_SESSION['isLoggedIn'] = true;
        $_SESSION['session_uid'] = $sessionUid;
        $_SESSION['full_name'] = (string) $user['full_name'];
        $_SESSION['email'] = (string) $user['email'];
        $_SESSION['userId'] = (int) $user['user_id'];
        $_SESSION['isKYC'] = (int) $user['isKYC'];
        $_SESSION['address'] = (string) $user['address'];
        $_SESSION['isActive'] = (int) $user['isActive'];
        $_SESSION['isEmailVerified'] = (int) $user['isEmailVerified'];
        $_SESSION['addhar_file_name'] = (string) ($user['addhar_file'] ?? '');
        StructuredLogger::security('login_success', ['user_id' => (int) $user['user_id']]);
    } else {
        $_SESSION['error_message'] = 'Unable to initialize session.';
    }

    return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
})->setName('signin');

$app->get('/signUp', function (Request $request, Response $response) use ($app, $csrf) {
    $renderer = new PhpRenderer('pages');
    return $renderer->render($response, 'signUp.php', [
        'route' => $app->getRouteCollector()->getRouteParser(),
        'csrf' => $csrf,
    ]);
})->setName('signUpForm');

$app->get('/ekyc', function (Request $request, Response $response) use ($app, $csrf) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    if (!empty($_SESSION['isLoggedIn'])) {
        if ((int) ($_SESSION['isKYC'] ?? 0) === 1) {
            return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
        }
        if ((int) ($_SESSION['isEmailVerified'] ?? 0) === 0) {
            return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('verifyEmailForm'))->withStatus(302);
        }
        return $this->get('renderer')->render($response, 'ekyc.php', [
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }
    return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
})->setName('ekyc');

$app->post('/ekyc', function (Request $request, Response $response) use ($app, $csrf) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    if (empty($_SESSION['isLoggedIn'])) {
        return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }
    if ((int) ($_SESSION['isKYC'] ?? 0) === 1) {
        return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }
    if ((int) ($_SESSION['isEmailVerified'] ?? 0) === 0) {
        return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('verifyEmailForm'))->withStatus(302);
    }
    if (!$csrf->validate('ekyc-form')) {
        return $this->get('renderer')->render($response, 'ekyc.php', [
            'message' => 'Invalid Token, Refresh page',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $data = (array) ($request->getParsedBody() ?? []);
    $fullName = trim((string) ($data['kyc_full_name'] ?? ''));
    $address = trim((string) ($data['ekyc_address'] ?? ''));
    $kycEmail = trim((string) ($data['kyc_email'] ?? ''));
    $kycPassword = (string) ($data['kyc_password'] ?? '');

    if ($fullName === '' || $address === '' || $kycEmail === '' || trim($kycPassword) === '') {
        return $this->get('renderer')->render($response, 'ekyc.php', [
            'message' => 'All fields are required.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $uploadedFiles = $request->getUploadedFiles();
    if (!isset($uploadedFiles['addhar_file'])) {
        return $this->get('renderer')->render($response, 'ekyc.php', [
            'message' => 'Aadhaar PDF file is required.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $kycResult = API::verifyKycCredentials($kycEmail, $kycPassword);
    if (($kycResult['status'] ?? '') !== 'success') {
        StructuredLogger::security('ekyc_verification_failed', ['user_id' => (int) $_SESSION['userId']]);
        return $this->get('renderer')->render($response, 'ekyc.php', [
            'message' => $kycResult['message'] ?? 'Invalid KYC email or password.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $uploadDir = dirname(__DIR__) . '/files/upload/aadhar';
    $stored = FileUploadGuard::validateAndStorePsr7Upload($uploadedFiles['addhar_file'], 'pdf', $uploadDir);
    if (!$stored['ok']) {
        return $this->get('renderer')->render($response, 'ekyc.php', [
            'message' => $stored['error'],
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $db = Database::getInstance();
    User::constructStatic($db);
    if (User::updateEKYC($_SESSION['userId'], $fullName, $stored['filename'], $address, $kycEmail)) {
        $_SESSION['full_name'] = $fullName;
        $_SESSION['isKYC'] = 1;
        $_SESSION['address'] = $address;
        $_SESSION['addhar_file_name'] = $stored['filename'];
        StructuredLogger::security('ekyc_verified', ['user_id' => (int) $_SESSION['userId']]);
        return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    FileUploadGuard::safeUnlink($uploadDir, $stored['filename']);
    return $this->get('renderer')->render($response, 'ekyc.php', [
        'message' => 'Error while submitting e-KYC data.',
        'route' => $routeParser,
        'csrf' => $csrf,
    ]);
})->setName('addEkyc');

$app->post('/verifyEkyc', function (Request $request, Response $response) use ($csrf, $jsonResponse) {
    if (!$csrf->validate('paymentcheckkyc-form')) {
        return $jsonResponse($response, ['message' => 'Invalid Token, Refresh page', 'status' => '400'], 200);
    }
    $data = (array) ($request->getParsedBody() ?? []);
    $kycEmail = trim((string) ($data['kyc_email'] ?? ''));
    $kycPassword = (string) ($data['kyc_password'] ?? '');

    if ($kycEmail === '' || trim($kycPassword) === '') {
        return $jsonResponse($response, ['message' => 'All fields are required', 'status' => '400'], 200);
    }

    $kycResult = API::verifyKycCredentials($kycEmail, $kycPassword);
    if (($kycResult['status'] ?? '') === 'success') {
        return $jsonResponse($response, ['message' => 'Valid', 'status' => '200'], 200);
    }
    return $jsonResponse($response, ['message' => $kycResult['message'] ?? 'Invalid KYC credentials', 'status' => '400'], 200);
})->setName('verifyEkyc')->add($authMiddleware);

$app->post('/aadhar/update', function (Request $request, Response $response) use ($app, $csrf) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    if (!$csrf->validate('aadharupdate-form')) {
        $_SESSION['message'] = 'Invalid Token, Refresh page';
        return $response->withHeader('Location', $routeParser->urlFor('profile'))->withStatus(302);
    }

    $uploadedFiles = $request->getUploadedFiles();
    if (!isset($uploadedFiles['addhar_file'])) {
        $_SESSION['message'] = 'Aadhaar PDF file required.';
        return $response->withHeader('Location', $routeParser->urlFor('profile'))->withStatus(302);
    }

    $uploadDir = dirname(__DIR__) . '/files/upload/aadhar';
    $stored = FileUploadGuard::validateAndStorePsr7Upload($uploadedFiles['addhar_file'], 'pdf', $uploadDir);
    if (!$stored['ok']) {
        $_SESSION['message'] = $stored['error'];
        return $response->withHeader('Location', $routeParser->urlFor('profile'))->withStatus(302);
    }

    $db = Database::getInstance();
    User::constructStatic($db);
    $previousFile = (string) ($_SESSION['addhar_file_name'] ?? '');

    if (User::updateAadhar($_SESSION['userId'], $stored['filename'])) {
        if ($previousFile !== '') {
            FileUploadGuard::safeUnlink($uploadDir, $previousFile);
        }
        $_SESSION['addhar_file_name'] = $stored['filename'];
        $_SESSION['message'] = 'Aadhaar document updated securely.';
    } else {
        FileUploadGuard::safeUnlink($uploadDir, $stored['filename']);
        $_SESSION['message'] = 'Error while updating Aadhaar document.';
    }

    return $response->withHeader('Location', $routeParser->urlFor('profile'))->withStatus(302);
})->setName('updateAadhar')->add($authMiddleware);

$app->get('/reset', function (Request $request, Response $response) use ($app, $csrf) {
    $renderer = new PhpRenderer('pages');
    return $renderer->render($response, 'forgot.php', [
        'type' => '0',
        'route' => $app->getRouteCollector()->getRouteParser(),
        'csrf' => $csrf,
    ]);
})->setName('resetPassword');

$app->post('/reset', function (Request $request, Response $response) use ($app, $csrf, $rateLimiter) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    $renderer = new PhpRenderer('pages');
    $clientIp = Functions::get_client_ip();

    $limit = $rateLimiter->consume('reset_send_otp', $clientIp, 5, 900);
    if (!$limit['allowed']) {
        return $renderer->render($response, 'forgot.php', [
            'type' => '0',
            'message' => 'Too many password reset requests. Please try again later.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    if (!$csrf->validate('sendotp-form')) {
        return $renderer->render($response, 'forgot.php', [
            'type' => '0',
            'message' => 'Invalid Token, Refresh page',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $data = (array) ($request->getParsedBody() ?? []);
    $resetEmail = strtolower(trim((string) ($data['reset_email'] ?? '')));
    if ($resetEmail === '' || !Functions::isValidEmail($resetEmail)) {
        return $renderer->render($response, 'forgot.php', [
            'type' => '0',
            'message' => 'Valid email address is required.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $db = Database::getInstance();
    User::constructStatic($db);
    $user = User::fetchUserByEmail($resetEmail);

    // Avoid account-enumeration timing/response leaks: proceed cleanly to OTP screen
    if ($user) {
        $code = Functions::generateSecureOtp(6);
        $expireOn = date('Y-m-d H:i:s', strtotime('+15 minutes'));
        User::addEmailOTP($user['user_id'], $code, $expireOn, 1);
    }

    return $renderer->render($response, 'forgot.php', [
        'type' => '1',
        'message' => 'If an account matches this email, an OTP has been dispatched.',
        'route' => $routeParser,
        'reset_email' => $resetEmail,
        'csrf' => $csrf,
    ]);
})->setName('sendResetOTP');

$app->post('/verifyOTP', function (Request $request, Response $response) use ($app, $csrf, $rateLimiter) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    $renderer = new PhpRenderer('pages');
    $data = (array) ($request->getParsedBody() ?? []);
    $resetEmail = strtolower(trim((string) ($data['reset_email'] ?? '')));
    $resetOtp = trim((string) ($data['reset_otp'] ?? ''));

    $limit = $rateLimiter->consume('reset_verify_otp', Functions::get_client_ip() . ':' . $resetEmail, 5, 900);
    if (!$limit['allowed']) {
        StructuredLogger::security('reset_otp_rate_limited', ['ip' => Functions::get_client_ip()]);
        return $renderer->render($response, 'forgot.php', [
            'type' => '1',
            'message' => 'Too many failed OTP attempts. Please request a new OTP later.',
            'route' => $routeParser,
            'reset_email' => $resetEmail,
            'csrf' => $csrf,
        ]);
    }

    if ($resetEmail === '' || $resetOtp === '') {
        return $renderer->render($response, 'forgot.php', [
            'type' => '1',
            'message' => 'Email and OTP are required.',
            'route' => $routeParser,
            'reset_email' => $resetEmail,
            'csrf' => $csrf,
        ]);
    }

    if (!$csrf->validate('verifyotp-form')) {
        return $renderer->render($response, 'forgot.php', [
            'type' => '1',
            'message' => 'Invalid Token, Refresh page',
            'route' => $routeParser,
            'reset_email' => $resetEmail,
            'csrf' => $csrf,
        ]);
    }

    $db = Database::getInstance();
    User::constructStatic($db);
    $user = User::fetchUserByEmail($resetEmail);
    if (!$user) {
        return $renderer->render($response, 'forgot.php', [
            'type' => '1',
            'message' => 'Incorrect or expired OTP.',
            'route' => $routeParser,
            'reset_email' => $resetEmail,
            'csrf' => $csrf,
        ]);
    }

    $emailData = User::fetchEmailOTP($user['user_id'], 1);
    if ($emailData &&
        (int) ($emailData['isVerified'] ?? 1) === 0 &&
        strtotime((string) $emailData['expire_on']) >= time() &&
        hash_equals((string) $emailData['code'], $resetOtp)) {
        $link = Functions::secureHexToken(32);
        $linkExpireOn = date('Y-m-d H:i:s', strtotime('+15 minutes'));
        if (User::verifyResetOTP($user['user_id'], $emailData['otp_id'], $link, $linkExpireOn)) {
            $rateLimiter->reset('reset_verify_otp', Functions::get_client_ip() . ':' . $resetEmail);
            return $response->withHeader('Location', $routeParser->urlFor('resetPassLink', ['link' => $link]))->withStatus(302);
        }
    }

    return $renderer->render($response, 'forgot.php', [
        'type' => '1',
        'message' => 'Incorrect or expired OTP.',
        'route' => $routeParser,
        'reset_email' => $resetEmail,
        'csrf' => $csrf,
    ]);
})->setName('verifyResetOTP');

$app->get('/reset/{link}', function (Request $request, Response $response, $args) use ($app, $csrf) {
    $link = (string) $args['link'];
    $db = Database::getInstance();
    User::constructStatic($db);
    $userLink = User::fetchResetLink($link);

    if (!$userLink || strtotime((string) $userLink['link_expire_on']) < time() || (int) $userLink['isLinkUsed'] === 1) {
        $response->getBody()->write('Invalid or expired password reset link.');
        return $response->withHeader('Content-Type', 'text/plain; charset=utf-8')->withStatus(404);
    }

    $user = User::fetchUser($userLink['user_id']);
    $renderer = new PhpRenderer('pages');
    return $renderer->render($response, 'newpass.php', [
        'user' => $user,
        'route' => $app->getRouteCollector()->getRouteParser(),
        'link' => $link,
        'csrf' => $csrf,
    ]);
})->setName('resetPassLink');

$app->post('/reset/{link}', function (Request $request, Response $response, $args) use ($app, $csrf) {
    $link = (string) $args['link'];
    $db = Database::getInstance();
    User::constructStatic($db);
    $userLink = User::fetchResetLink($link);

    if (!$userLink || strtotime((string) $userLink['link_expire_on']) < time() || (int) $userLink['isLinkUsed'] === 1) {
        $response->getBody()->write('Invalid or expired password reset link.');
        return $response->withHeader('Content-Type', 'text/plain; charset=utf-8')->withStatus(404);
    }

    $user = User::fetchUser($userLink['user_id']);
    $renderer = new PhpRenderer('pages');
    $routeParser = $app->getRouteCollector()->getRouteParser();

    if (!$csrf->validate('newpass-form')) {
        return $renderer->render($response, 'newpass.php', [
            'user' => $user,
            'status' => '0',
            'error_message' => 'Invalid or expired security token.',
            'route' => $routeParser,
            'link' => $link,
            'csrf' => $csrf,
        ]);
    }

    $data = (array) ($request->getParsedBody() ?? []);
    $newPass = (string) ($data['new_pass'] ?? '');
    $reNewPass = (string) ($data['renew_pass'] ?? $newPass);

    $pwCheck = SecurityBootstrap::validatePasswordStrength($newPass);
    if (!$pwCheck['ok'] || $newPass !== $reNewPass) {
        return $renderer->render($response, 'newpass.php', [
            'user' => $user,
            'status' => '0',
            'error_message' => $pwCheck['ok'] ? 'Passwords do not match.' : $pwCheck['error'],
            'route' => $routeParser,
            'link' => $link,
            'csrf' => $csrf,
        ]);
    }

    $hashed = password_hash($newPass, PASSWORD_DEFAULT);
    if (User::resetPass($userLink['user_id'], $hashed)) {
        User::markLinkDone($link);
        StructuredLogger::security('password_reset_completed', ['user_id' => (int) $userLink['user_id']]);
        return $renderer->render($response, 'newpass.php', [
            'user' => $user,
            'status' => '1',
            'route' => $routeParser,
            'link' => $link,
            'csrf' => $csrf,
        ]);
    }

    return $renderer->render($response, 'newpass.php', [
        'user' => $user,
        'status' => '0',
        'route' => $routeParser,
        'link' => $link,
        'csrf' => $csrf,
    ]);
})->setName('updatePass');

// Converted from state-changing GET to CSRF-protected POST
$app->post('/resendOTP', function (Request $request, Response $response) use ($app, $csrf, $rateLimiter) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    if (empty($_SESSION['isLoggedIn'])) {
        return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }
    if (!$csrf->validate('resendotp-form')) {
        $_SESSION['message'] = 'Invalid security token. Please refresh the page.';
        return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('verifyEmailForm'))->withStatus(302);
    }

    $userId = (int) $_SESSION['userId'];
    $limit = $rateLimiter->consume('resend_otp', (string) $userId, 3, 300);
    if (!$limit['allowed']) {
        $_SESSION['message'] = 'Please wait before requesting another OTP.';
        return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('verifyEmailForm'))->withStatus(302);
    }

    $db = Database::getInstance();
    User::constructStatic($db);
    $userOTPCount = User::fetchOTPCount($userId, 0);
    if ($userOTPCount && (int) $userOTPCount['otp_count'] >= 10) {
        $_SESSION['message'] = 'Maximum 10 OTP requests reached.';
        return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('verifyEmailForm'))->withStatus(302);
    }

    $code = Functions::generateSecureOtp(6);
    $expireOn = date('Y-m-d H:i:s', strtotime('+15 minutes'));
    if (User::addEmailOTP($userId, $code, $expireOn, 0)) {
        $remaining = max(0, 9 - (int) ($userOTPCount['otp_count'] ?? 0));
        $_SESSION['message'] = "OTP resent. {$remaining} OTP requests remaining.";
    } else {
        $_SESSION['message'] = 'Unable to send OTP email.';
    }

    return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('verifyEmailForm'))->withStatus(302);
})->setName('resendEmailOTP');

$app->get('/verifyEmail', function (Request $request, Response $response) use ($app, $csrf) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    if (!empty($_SESSION['isLoggedIn'])) {
        if ((int) ($_SESSION['isEmailVerified'] ?? 0) === 1) {
            return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
        }
        return $this->get('renderer')->render($response, 'verifyEmail.php', [
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }
    return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
})->setName('verifyEmailForm');

$app->post('/verifyEmail', function (Request $request, Response $response) use ($app, $csrf, $rateLimiter) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    if (empty($_SESSION['isLoggedIn'])) {
        return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }
    if ((int) ($_SESSION['isEmailVerified'] ?? 0) === 1) {
        return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    $userId = (int) $_SESSION['userId'];
    $limit = $rateLimiter->consume('verify_email_otp', (string) $userId, 5, 900);
    if (!$limit['allowed']) {
        StructuredLogger::security('email_otp_rate_limited', ['user_id' => $userId]);
        return $this->get('renderer')->render($response, 'verifyEmail.php', [
            'message' => 'Too many failed OTP attempts. Please try again in 15 minutes.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    if (!$csrf->validate('verifyemail-form')) {
        return $this->get('renderer')->render($response, 'verifyEmail.php', [
            'message' => 'Invalid Token, Refresh page',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $data = (array) ($request->getParsedBody() ?? []);
    $otpCode = trim((string) ($data['otp_code'] ?? ''));
    if ($otpCode === '') {
        return $this->get('renderer')->render($response, 'verifyEmail.php', [
            'message' => 'OTP Required',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $db = Database::getInstance();
    User::constructStatic($db);
    $emailData = User::fetchEmailOTP($userId, 0);

    if ($emailData &&
        (int) ($emailData['isVerified'] ?? 1) === 0 &&
        strtotime((string) $emailData['expire_on']) >= time() &&
        hash_equals((string) $emailData['code'], $otpCode)) {
        if (User::verifyEmail($userId, $emailData['otp_id'])) {
            $rateLimiter->reset('verify_email_otp', (string) $userId);
            $_SESSION['isEmailVerified'] = 1;
            return (new Psr7Response())->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
        }
    }

    return $this->get('renderer')->render($response, 'verifyEmail.php', [
        'message' => 'Incorrect or expired OTP.',
        'route' => $routeParser,
        'csrf' => $csrf,
    ]);
})->setName('verifyEmail');

$app->get('/profile', function (Request $request, Response $response) use ($app, $csrf) {
    return $this->get('renderer')->render($response, 'profile.php', [
        'route' => $app->getRouteCollector()->getRouteParser(),
        'csrf' => $csrf,
    ]);
})->setName('profile')->add($authMiddleware);

$app->post('/profile', function (Request $request, Response $response) use ($app, $csrf) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    if (!$csrf->validate('profiledetails-form')) {
        return $this->get('renderer')->render($response, 'profile.php', [
            'message' => 'Invalid Token, Refresh page',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $data = (array) ($request->getParsedBody() ?? []);
    $fullName = trim((string) ($data['profile_full_name'] ?? ''));
    $address = trim((string) ($data['profile_address'] ?? ''));

    if ($fullName === '' || $address === '' || strlen($fullName) > 120 || strlen($address) > 255) {
        return $this->get('renderer')->render($response, 'profile.php', [
            'message' => 'Valid full name and address are required.',
            'route' => $routeParser,
            'csrf' => $csrf,
        ]);
    }

    $db = Database::getInstance();
    User::constructStatic($db);
    if (User::updateUserDetails($_SESSION['userId'], $fullName, $address)) {
        $_SESSION['full_name'] = $fullName;
        $_SESSION['address'] = $address;
        $message = 'Profile updated.';
    } else {
        $message = 'Error while submitting profile data.';
    }

    return $this->get('renderer')->render($response, 'profile.php', [
        'message' => $message,
        'route' => $routeParser,
        'csrf' => $csrf,
    ]);
})->setName('updateProfile')->add($authMiddleware);

// Converted from GET to CSRF-protected POST with DB auth_token revocation and cookie expiry
$app->post('/logout', function (Request $request, Response $response) use ($app, $csrf) {
    $routeParser = $app->getRouteCollector()->getRouteParser();
    if (!$csrf->validate('logout-form')) {
        return $response->withHeader('Location', $routeParser->urlFor('home'))->withStatus(302);
    }

    if (!empty($_SESSION['isLoggedIn']) && !empty($_SESSION['userId'])) {
        try {
            $db = Database::getInstance();
            User::constructStatic($db);
            if (!empty($_SESSION['session_uid'])) {
                User::revokeSession($_SESSION['session_uid'], $_SESSION['userId']);
            }
        } catch (Throwable $e) {
            // Ensure local session destruction even on DB hiccup
        }
    }

    SecurityBootstrap::destroySession();
    return $response->withStatus(302)->withHeader('Location', $routeParser->urlFor('home'));
})->setName('logout');
