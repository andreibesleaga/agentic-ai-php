<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use AgenticAi\Ch15\ComplianceProxy\Application\RequestPipeline;
use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use AgenticAi\Ch15\ComplianceProxy\Domain\JwtClaims;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The `POST /v1/chat/completions` route: the guard sequence, in order.
 *
 * A deliberately thin adapter. It decodes bytes into typed objects, applies the
 * transport-level guards Fastify got from plugins (body cap, JWT, rate limit),
 * hands the request to {@see RequestPipeline}, and turns the result back into a
 * response. Every *policy* decision happens inside the pipeline — nothing here
 * votes on whether a request is compliant.
 */
final readonly class CompletionsController
{
    /** 1 MB, as in the TypeScript `bodyLimit`: an oversized prompt is a denial-of-service vector long before it is a policy question. */
    public const int MAX_BODY_BYTES = 1_048_576;

    public function __construct(
        private RequestPipeline $pipeline,
        private ProxyHandler $proxyHandler,
        private JwtAuthenticator $authenticator,
        private SlidingWindowRateLimiter $rateLimiter,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $raw = (string) $request->getBody();
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            return JsonResponder::error($response, 413, 'PayloadTooLarge', 'Request payload exceeds 1 MB');
        }

        $claims = $this->authenticator->authenticate($request->getHeaderLine('Authorization'));
        if ($claims === null) {
            return JsonResponder::error($response, 401, 'Unauthorized', 'Invalid or missing JWT token');
        }

        $retryAfterMs = $this->rateLimiter->check($claims->subject);
        if ($retryAfterMs !== null) {
            return JsonResponder::rateLimited($response, $retryAfterMs);
        }

        return $this->judge($response, $claims, $raw);
    }

    private function judge(ResponseInterface $response, JwtClaims $claims, string $raw): ResponseInterface
    {
        try {
            $body = ChatRequestMapper::fromJson($raw);
        } catch (MalformedDataException) {
            return JsonResponder::error($response, 400, 'BadRequest', 'Body is not a valid chat completion request');
        }

        // A request with no `max_tokens` gets its role's limit, so the limit
        // always applies. This happens before the audit record: the text
        // forwarded upstream and the text the audit log hashes are the same
        // string, so the record provably describes what the upstream saw.
        $ceiling = $this->pipeline->tokenCeiling($claims);
        if ($body->maxTokens === null && $ceiling !== null) {
            $raw = ChatRequestMapper::withMaxTokens($raw, $ceiling);
            $body = ChatRequestMapper::fromJson($raw);
        }

        $result = $this->pipeline->process($claims, $body, $raw);
        if ($result->isBlocked()) {
            return JsonResponder::blocked($response, $result);
        }

        return $this->forward($response, $raw, $body->model);
    }

    private function forward(ResponseInterface $response, string $raw, string $model): ResponseInterface
    {
        try {
            $upstream = $this->proxyHandler->forward($raw, $model);
        } catch (BadGatewayException $exception) {
            return JsonResponder::error(
                $response,
                BadGatewayException::STATUS_CODE,
                BadGatewayException::ERROR_CODE,
                $exception->getMessage(),
            );
        }

        return JsonResponder::upstream($response, $upstream);
    }
}
