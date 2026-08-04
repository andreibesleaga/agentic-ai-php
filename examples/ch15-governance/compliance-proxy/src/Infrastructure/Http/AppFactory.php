<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Factory\AppFactory as SlimAppFactory;
use Slim\Middleware\ErrorMiddleware;
use Throwable;

/**
 * Builds the Slim application: two routes, two middleware concerns.
 *
 * Kept separate from the composition root so the integration tests can build the
 * *real* app and drive it with in-process PSR-7 requests — no socket, no port,
 * no readiness polling. That is the PHP equivalent of Fastify's `app.inject()`
 * and FastAPI's `TestClient`.
 */
final class AppFactory
{
    /** @return App<ContainerInterface|null> */
    public static function create(CompletionsController $completions): App
    {
        $app = SlimAppFactory::create();

        $app->addRoutingMiddleware();
        self::installErrorHandler($app);

        // Added last, so it wraps the error middleware too and every response —
        // including a 500 — carries the security headers.
        $app->add(new SecurityHeadersMiddleware());

        $app->get('/health', static fn (
            ServerRequestInterface $request,
            ResponseInterface $response,
        ): ResponseInterface => JsonResponder::write($response, 200, ['status' => 'ok']));

        $app->post('/v1/chat/completions', $completions);

        return $app;
    }

    /**
     * Never leak a stack trace to a caller: `displayErrorDetails` stays false and
     * every unexpected failure gets the same body. An error message is a map of
     * the inside of the process, and this process holds a provider key.
     *
     * @param App<ContainerInterface|null> $app
     */
    private static function installErrorHandler(App $app): ErrorMiddleware
    {
        $middleware = $app->addErrorMiddleware(false, false, false);
        $middleware->setDefaultErrorHandler(
            static function (ServerRequestInterface $request, Throwable $exception) use ($app): ResponseInterface {
                unset($request, $exception);

                return JsonResponder::error(
                    $app->getResponseFactory()->createResponse(),
                    500,
                    'InternalError',
                    'Internal server error',
                );
            },
        );

        return $middleware;
    }
}
