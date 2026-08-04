<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The three response headers `@fastify/helmet` contributes that matter to an
 * API with no HTML surface: no MIME sniffing, and no caching of a response that
 * may contain regulated content.
 *
 * HSTS is deliberately absent — this process does not terminate TLS, so
 * promising a browser that it always will would be a claim the reverse proxy in
 * front of it has to keep. The README's production notes say where it belongs.
 */
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    /** @var array<string, string> */
    private const array HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control' => 'no-store',
        'Pragma' => 'no-cache',
    ];

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        foreach (self::HEADERS as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
