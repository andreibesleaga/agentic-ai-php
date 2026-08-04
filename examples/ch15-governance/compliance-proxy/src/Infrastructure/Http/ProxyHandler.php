<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreaker;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\Config;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Slim\Psr7\Factory\RequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * The only place in the proxy that opens a socket.
 *
 * Three jobs: build the upstream URL, refuse to relay anything that is not JSON
 * (see {@see UpstreamBodyReader}), and tell the circuit breaker how the call
 * went. Note the order — the body is judged *before* the breaker is told, so a
 * 200 carrying an HTML error page counts as a failure, which is what you want
 * when a provider starts serving a captive portal.
 *
 * The PSR-18 client is injected, so the tests drive this class through a mocked
 * handler: no sockets, no patched globals.
 */
final readonly class ProxyHandler
{
    private RequestFactory $requestFactory;
    private StreamFactory $streamFactory;

    public function __construct(
        private Config $config,
        private CircuitBreaker $circuitBreaker,
        private bool $transparencyHeaders,
        private ClientInterface $httpClient,
    ) {
        $this->requestFactory = new RequestFactory();
        $this->streamFactory = new StreamFactory();
    }

    public function forward(string $requestBody, string $model): UpstreamResponse
    {
        try {
            $response = $this->httpClient->sendRequest($this->buildRequest($requestBody));
            $body = UpstreamBodyReader::read($response);
        } catch (BadGatewayException $exception) {
            // The call itself succeeded but the payload is unusable, which still
            // counts against the breaker.
            $this->circuitBreaker->recordFailure();

            throw $exception;
        } catch (ClientExceptionInterface $exception) {
            $this->circuitBreaker->recordFailure();

            throw new BadGatewayException('Upstream request failed', 0, $exception);
        }

        $this->recordOutcome($response->getStatusCode());

        return new UpstreamResponse($response->getStatusCode(), $this->transparencyHeadersFor($model), $body);
    }

    private function buildRequest(string $requestBody): RequestInterface
    {
        return $this->requestFactory
            ->createRequest('POST', $this->config->upstream->chatCompletionsUrl())
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Authorization', 'Bearer ' . $this->config->upstream->apiKey)
            ->withBody($this->streamFactory->createStream($requestBody));
    }

    private function recordOutcome(int $status): void
    {
        if (UpstreamBodyReader::isSuccessful($status)) {
            $this->circuitBreaker->recordSuccess();

            return;
        }

        $this->circuitBreaker->recordFailure();
    }

    /**
     * EU AI Act transparency: say which model produced the answer.
     *
     * @return array<string, string>
     */
    private function transparencyHeadersFor(string $model): array
    {
        if (!$this->transparencyHeaders) {
            return [];
        }

        return [
            'X-AI-Provider' => $this->config->upstream->providerName(),
            'X-AI-Model' => $model,
            'X-AI-Generated' => 'true',
            'X-Compliance-Proxy' => 'compliance-proxy/1.0',
        ];
    }
}
