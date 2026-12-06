<?php
require __DIR__ . '/api/autoload/init.php';
require_once __DIR__ . '/api/classes/SecurityBootstrap.php';
require_once __DIR__ . '/api/classes/AuthorizationGate.php';
require_once __DIR__ . '/api/classes/ErrorHandler.php';
require_once __DIR__ . '/api/classes/RateLimiter.php';
require_once __DIR__ . '/api/classes/QueryCache.php';
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/files/include/php-csrf.php';

SecurityBootstrap::startSecureSession();

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Factory\AppFactory;
use Slim\Psr7\Response as Psr7Response;
use Slim\Views\PhpRenderer;
use DI\Container;

$csrf = new CSRF(
    'csrf-hashes',
    'token',
    5 * 60,
    64
);

$rateLimiter = new RateLimiter();
$queryCache = new QueryCache();

define('app', true);

$container = new Container();
$container->set('renderer', function () use ($csrf) {
    $phpView = new PhpRenderer('pages', ['csrf' => $csrf]);
    $phpView->setLayout('layout.php');
    return $phpView;
});

AppFactory::setContainer($container);

$app = AppFactory::create();
$basePath = Config::appBasePath();
if ($basePath !== '') {
    $app->setBasePath($basePath);
}

$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

// Global OWASP Security Headers middleware
$app->add(function (Request $request, RequestHandler $handler) {
    $response = $handler->handle($request);
    return SecurityBootstrap::applyHeadersToResponse($response);
});

// Authorization middleware (re-validates user record in DB on every request)
$authMiddleware = function (Request $request, RequestHandler $handler) use ($app) {
    $loadUser = function ($userId) {
        $db = Database::getInstance();
        User::constructStatic($db);
        return User::fetchUser($userId);
    };
    $redirect = function ($route) use ($app) {
        $response = new Psr7Response();
        return $response
            ->withHeader('Location', $app->getRouteCollector()->getRouteParser()->urlFor($route))
            ->withStatus(302);
    };
    return dispatchAuthorized($request, $handler, $_SESSION, $loadUser, $redirect);
};

// Gate live Razorpay checkout unless explicitly enabled in PAYMENT_SANDBOX_MODE
$paymentModeGateMiddleware = function (Request $request, RequestHandler $handler) {
    if (!Config::paymentSandboxMode()) {
        $response = new Psr7Response();
        $response->getBody()->write('Payments are disabled. Enable PAYMENT_SANDBOX_MODE=true for sandbox checkout.');
        return $response
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withStatus(503);
    }
    return $handler->handle($request);
};

$app->get('/', function (Request $request, Response $response) use ($app, $csrf) {
    if (isset($_SESSION['isLoggedIn']) && $_SESSION['isLoggedIn'] === true && !empty($_SESSION['userId'])) {
        try {
            $db = Database::getInstance();
            User::constructStatic($db);
            $user = User::fetchUser($_SESSION['userId']);
        } catch (Throwable $e) {
            $user = false;
        }
        if (!is_array($user) || (int) ($user['isActive'] ?? 0) !== 1) {
            $_SESSION['isActive'] = 0;
            $renderer = new PhpRenderer('pages');
            return $renderer->render($response, 'disabled.php');
        }
        $_SESSION['isActive'] = 1;
        $_SESSION['isEmailVerified'] = (int) ($user['isEmailVerified'] ?? 0);
        $_SESSION['isKYC'] = (int) ($user['isKYC'] ?? 0);

        if ($_SESSION['isEmailVerified'] !== 1) {
            return (new Psr7Response())
                ->withHeader('Location', $app->getRouteCollector()->getRouteParser()->urlFor('verifyEmailForm'))
                ->withStatus(302);
        }
        if ($_SESSION['isKYC'] !== 1) {
            return (new Psr7Response())
                ->withHeader('Location', $app->getRouteCollector()->getRouteParser()->urlFor('ekyc'))
                ->withStatus(302);
        }
        return $this->get('renderer')->render($response, 'listing.php', [
            'route' => $app->getRouteCollector()->getRouteParser(),
            'csrf' => $csrf,
        ]);
    }

    $renderer = new PhpRenderer('pages');
    return $renderer->render($response, 'landing.php', [
        'route' => $app->getRouteCollector()->getRouteParser(),
        'csrf' => $csrf,
    ]);
})->setName('home');

$app->get('/index.php', function (Request $request, Response $response) use ($app) {
    return $response
        ->withStatus(302)
        ->withHeader('Location', $app->getRouteCollector()->getRouteParser()->urlFor('home'));
});

// Lightweight health check for Docker / load balancers (returns zero internal info)
$app->get('/healthz', function (Request $request, Response $response) {
    $payload = ['status' => 'ok', 'service' => 'cyb3rc1ph3r-marketplace'];
    $response->getBody()->write(json_encode($payload));
    return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
})->setName('healthz');

require_once __DIR__ . '/routes/user.php';
require_once __DIR__ . '/routes/property.php';

$errorMiddleware = $app->addErrorMiddleware(false, true, false);
ErrorHandler::registerSlimHandler($app, $errorMiddleware);

$app->run();
