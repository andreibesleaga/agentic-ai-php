<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\BadGatewayException;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\UpstreamBodyReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ResponseFactory;

/**
 * "JSON or nothing."
 *
 * A success carrying HTML is a `502`, because a captive portal's login page
 * relayed as a completion becomes model input. A *failure* carrying HTML keeps
 * its status but loses its body, because an upstream error page can name
 * internal hosts — relaying it would make the proxy an information-disclosure
 * channel.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") "JSON or nothing" has one
 * case per upstream misbehaviour, and each is a separate security property.
 */
final class UpstreamBodyReaderTest extends TestCase
{
    #[Test]
    public function it_relays_a_json_success_body(): void
    {
        self::assertSame(
            ['ok' => true],
            UpstreamBodyReader::read(self::response(200, 'application/json', '{"ok":true}')),
        );
    }

    #[Test]
    public function it_refuses_a_body_over_the_cap_without_relaying_it(): void
    {
        $this->expectException(BadGatewayException::class);
        $this->expectExceptionMessage('Upstream response is too large');

        UpstreamBodyReader::read(self::response(
            200,
            'application/json',
            '{"x":"' . str_repeat('a', UpstreamBodyReader::MAX_BODY_BYTES) . '"}',
        ));
    }

    #[Test]
    public function it_refuses_a_declared_length_over_the_cap_before_reading(): void
    {
        $response = self::response(200, 'application/json', '{"ok":true}')
            ->withHeader('Content-Length', (string) (UpstreamBodyReader::MAX_BODY_BYTES + 1));

        $this->expectException(BadGatewayException::class);

        UpstreamBodyReader::read($response);
    }

    #[Test]
    #[DataProvider('jsonContentTypes')]
    public function it_recognises_every_json_content_type(string $contentType): void
    {
        self::assertSame(
            ['ok' => true],
            UpstreamBodyReader::read(self::response(200, $contentType, '{"ok":true}')),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function jsonContentTypes(): iterable
    {
        yield 'plain' => ['application/json'];
        yield 'with charset' => ['application/json; charset=utf-8'];
        yield 'uppercase' => ['APPLICATION/JSON'];
        yield 'structured suffix' => ['application/problem+json'];
    }

    #[Test]
    public function a_successful_html_response_is_refused_rather_than_relayed(): void
    {
        $this->expectException(BadGatewayException::class);
        $this->expectExceptionMessage('Upstream returned unexpected non-JSON content type "text/html"');

        UpstreamBodyReader::read(self::response(200, 'text/html', '<!DOCTYPE html><html></html>'));
    }

    #[Test]
    public function a_successful_response_with_no_content_type_is_refused_by_name(): void
    {
        $this->expectException(BadGatewayException::class);
        $this->expectExceptionMessage('Upstream returned unexpected non-JSON content type "unknown"');

        UpstreamBodyReader::read(self::response(200, '', 'surprise'));
    }

    #[Test]
    public function a_successful_but_empty_body_is_refused(): void
    {
        $this->expectException(BadGatewayException::class);
        $this->expectExceptionMessage('Upstream returned an empty response body');

        UpstreamBodyReader::read(self::response(200, 'application/json', '   '));
    }

    #[Test]
    public function a_success_carrying_broken_json_is_refused(): void
    {
        $this->expectException(BadGatewayException::class);
        $this->expectExceptionMessage('Upstream returned invalid JSON');

        UpstreamBodyReader::read(self::response(200, 'application/json', '{oops'));
    }

    #[Test]
    public function a_json_error_body_is_relayed_as_it_stands(): void
    {
        // The agent needs to see a provider's own structured error to decide
        // whether to retry.
        self::assertSame(
            ['error' => 'bad gateway'],
            UpstreamBodyReader::read(self::response(502, 'application/json', '{"error":"bad gateway"}')),
        );
    }

    #[Test]
    public function an_html_error_page_keeps_its_status_but_loses_its_body(): void
    {
        self::assertSame(
            [
                'error' => 'UpstreamError',
                'message' => 'Upstream returned status 404 with non-JSON content type "text/html"',
            ],
            UpstreamBodyReader::read(self::response(404, 'text/html', '<html>Not Found</html>')),
        );
    }

    #[Test]
    public function an_empty_error_body_is_reported_as_empty(): void
    {
        self::assertSame(
            [
                'error' => 'UpstreamError',
                'message' => 'Upstream returned status 500 with an empty response body',
            ],
            UpstreamBodyReader::read(self::response(500, 'application/json', '')),
        );
    }

    #[Test]
    public function an_error_body_with_no_content_type_is_reported_as_having_none(): void
    {
        self::assertSame(
            [
                'error' => 'UpstreamError',
                'message' => 'Upstream returned status 503 without a JSON response body',
            ],
            UpstreamBodyReader::read(self::response(503, '', 'service unavailable')),
        );
    }

    #[Test]
    #[DataProvider('statusCodes')]
    public function only_the_two_hundreds_count_as_success(int $status, bool $successful): void
    {
        self::assertSame($successful, UpstreamBodyReader::isSuccessful($status));
    }

    /** @return iterable<string, array{int, bool}> */
    public static function statusCodes(): iterable
    {
        yield '200' => [200, true];
        yield '204' => [204, true];
        yield '299' => [299, true];
        yield '300' => [300, false];
        yield '404' => [404, false];
        yield '500' => [500, false];
        yield '199' => [199, false];
    }

    #[Test]
    public function a_refusal_to_relay_is_always_a_502(): void
    {
        self::assertSame(502, BadGatewayException::STATUS_CODE);
        self::assertSame('BadGateway', BadGatewayException::ERROR_CODE);
    }

    private static function response(int $status, string $contentType, string $body): ResponseInterface
    {
        $response = (new ResponseFactory())->createResponse($status);
        if ($contentType !== '') {
            $response = $response->withHeader('Content-Type', $contentType);
        }
        $response->getBody()->write($body);

        return $response;
    }
}
