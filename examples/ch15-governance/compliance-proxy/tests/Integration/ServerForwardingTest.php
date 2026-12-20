<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Integration;

use AgenticAi\Tests\Ch15\ComplianceProxy\Support\Fixtures;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\ProxyHarness;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\StubUpstream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of the relay half of `tests/integration/server.test.ts`: what reaches the
 * upstream, what comes back, and what the audit log then holds.
 *
 * The TypeScript suite's `http.createServer` mock upstream becomes an injected
 * PSR-18 stub, so no socket is opened and nothing polls for readiness.
 */
final class ServerForwardingTest extends TestCase
{
    use ProxySuite;

    #[Test]
    public function a_compliant_request_reaches_the_upstream_and_the_answer_comes_back(): void
    {
        $response = $this->proxy->prompt('Hello');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            'Hello from mock!',
            ProxyHarness::decode($response)['choices'][0]['message']['content'],
        );
        self::assertCount(1, $this->proxy->upstream->requests);
    }

    #[Test]
    public function a_forwarded_answer_carries_the_eu_ai_act_transparency_headers(): void
    {
        $response = $this->proxy->prompt('Hello');

        self::assertSame('localhost', $response->getHeaderLine('X-AI-Provider'));
        self::assertSame('gpt-4o', $response->getHeaderLine('X-AI-Model'));
        self::assertSame('true', $response->getHeaderLine('X-AI-Generated'));
        self::assertSame('compliance-proxy/1.0', $response->getHeaderLine('X-Compliance-Proxy'));
    }

    #[Test]
    public function fields_the_proxy_does_not_police_travel_upstream_untouched(): void
    {
        // Parsing only what we police is what keeps the proxy from becoming a
        // schema that has to track the provider's API.
        $this->proxy->postJson([...Fixtures::chatBody(), 'temperature' => 0.2, 'stream' => false]);

        /** @var array<string, mixed> $forwarded */
        $forwarded = json_decode($this->proxy->upstream->lastRequestBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(0.2, $forwarded['temperature']);
        self::assertFalse($forwarded['stream']);
    }

    #[Test]
    public function a_request_without_max_tokens_is_forwarded_with_the_role_limit(): void
    {
        $this->proxy->postJson(Fixtures::chatBody());

        /** @var array<string, mixed> $forwarded */
        $forwarded = json_decode($this->proxy->upstream->lastRequestBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(4096, $forwarded['max_tokens']);
    }

    #[Test]
    public function a_max_tokens_within_the_role_limit_is_forwarded_as_sent(): void
    {
        $this->proxy->postJson([...Fixtures::chatBody(), 'max_tokens' => 100]);

        /** @var array<string, mixed> $forwarded */
        $forwarded = json_decode($this->proxy->upstream->lastRequestBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(100, $forwarded['max_tokens']);
    }

    #[Test]
    public function an_upstream_serving_html_instead_of_json_becomes_a_502(): void
    {
        $this->proxy->upstream->respondWith(StubUpstream::raw(200, 'text/html', '<!DOCTYPE html><html></html>'));

        $response = $this->proxy->prompt('Hello');

        self::assertSame(502, $response->getStatusCode());
        self::assertSame([
            'error' => 'BadGateway',
            'message' => 'Upstream returned unexpected non-JSON content type "text/html"',
        ], ProxyHarness::decode($response));
    }

    #[Test]
    public function an_unreachable_upstream_becomes_a_502_without_leaking_the_transport_error(): void
    {
        $this->proxy->upstream->respondWith(StubUpstream::unreachable('connection refused to 10.0.0.7'));

        $response = $this->proxy->prompt('Hello');

        self::assertSame(502, $response->getStatusCode());
        self::assertSame([
            'error' => 'BadGateway',
            'message' => 'Upstream request failed',
        ], ProxyHarness::decode($response));
    }

    #[Test]
    public function it_writes_an_audit_record_when_it_forwards(): void
    {
        $this->proxy->prompt('Hello');

        $entry = $this->proxy->auditEntries()[0];

        self::assertSame('forwarded', $entry['action']);
        self::assertSame('agent-001', $entry['agentId']);
        self::assertSame('gpt-4o', $entry['model']);
        self::assertNotSame('', $entry['entryHash']);
    }

    #[Test]
    public function successive_requests_are_chained_in_the_audit_log(): void
    {
        $this->proxy->prompt('Hello');
        $this->proxy->prompt('Send to john@example.com');

        $entries = $this->proxy->auditEntries();

        self::assertCount(2, $entries);
        self::assertSame($entries[0]['entryHash'], $entries[1]['previousHash']);
    }

    #[Test]
    public function the_body_that_was_hashed_is_the_body_the_upstream_saw(): void
    {
        // This is what makes the record evidence rather than a debug aid: it
        // provably describes the bytes that left the building.
        $this->proxy->prompt('Hello');

        self::assertSame(
            hash('sha256', $this->proxy->upstream->lastRequestBody()),
            $this->proxy->auditEntries()[0]['requestHash'],
        );
    }
}
