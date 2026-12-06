<?php
require_once __DIR__ . '/StructuredLogger.php';
require_once __DIR__ . '/SecurityBootstrap.php';

/**
 * Centralized error & exception handler preventing stack-trace / DB credential leakage.
 */
class ErrorHandler
{
    public static function registerSlimHandler($app, $errorMiddleware)
    {
        $errorMiddleware->setDefaultErrorHandler(function (
            $request,
            Throwable $exception,
            bool $displayErrorDetails,
            bool $logErrors,
            bool $logErrorDetails
        ) use ($app) {
            $statusCode = 500;
            if (method_exists($exception, 'getCode') && $exception->getCode() >= 400 && $exception->getCode() < 600) {
                $statusCode = (int) $exception->getCode();
            }

            StructuredLogger::error('unhandled_exception', [
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
                'file' => basename($exception->getFile()),
                'line' => $exception->getLine(),
                'path' => (string) $request->getUri()->getPath(),
                'method' => $request->getMethod(),
            ]);

            $response = $app->getResponseFactory()->createResponse($statusCode);
            $response = SecurityBootstrap::applyHeadersToResponse($response);

            $accept = $request->getHeaderLine('Accept');
            if (strpos($accept, 'application/json') !== false || strpos((string) $request->getUri()->getPath(), '/api/') === 0) {
                $payload = [
                    'ok' => false,
                    'error' => $statusCode === 404 ? 'Resource not found' : 'An internal error occurred. Please retry.',
                ];
                $response->getBody()->write(json_encode($payload));
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            }

            $safeMsg = $statusCode === 404 ? 'Page not found.' : 'Something went wrong processing your request.';
            $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Error ' . $statusCode
                . '</title></head><body style="font-family:system-ui,sans-serif;padding:3rem;max-width:600px;margin:auto">'
                . '<h1>Error ' . $statusCode . '</h1><p>' . SecurityBootstrap::escape($safeMsg)
                . '</p></body></html>';
            $response->getBody()->write($html);
            return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
        });
    }
}
