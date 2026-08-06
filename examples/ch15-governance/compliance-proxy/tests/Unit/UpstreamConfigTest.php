<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\UpstreamConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * URL normalisation is what makes switching between OpenAI and OpenRouter a
 * one-line environment change, and `providerName()` is what the EU AI Act
 * transparency header reports.
 */
final class UpstreamConfigTest extends TestCase
{
    #[Test]
    #[DataProvider('completionsUrls')]
    public function it_normalises_the_upstream_base_url(string $url, string $expected): void
    {
        self::assertSame($expected, (new UpstreamConfig($url, 'k'))->chatCompletionsUrl());
    }

    /** @return iterable<string, array{string, string}> */
    public static function completionsUrls(): iterable
    {
        yield 'bare host' => ['https://api.openai.com', 'https://api.openai.com/v1/chat/completions'];
        yield 'trailing slash' => ['https://api.openai.com/', 'https://api.openai.com/v1/chat/completions'];
        yield 'base ending in /v1' => [
            'https://openrouter.ai/api/v1',
            'https://openrouter.ai/api/v1/chat/completions',
        ];
        yield 'base with a path' => [
            'https://openrouter.ai/api',
            'https://openrouter.ai/api/v1/chat/completions',
        ];
        yield 'already a completions URL' => [
            'https://gateway.example/v1/chat/completions',
            'https://gateway.example/v1/chat/completions',
        ];
        yield 'explicit port' => ['http://localhost:11434', 'http://localhost:11434/v1/chat/completions'];
    }

    #[Test]
    #[DataProvider('providerNames')]
    public function it_derives_the_provider_name_the_transparency_header_reports(
        string $url,
        string $expected,
    ): void {
        self::assertSame($expected, (new UpstreamConfig($url, 'k'))->providerName());
    }

    /** @return iterable<string, array{string, string}> */
    public static function providerNames(): iterable
    {
        yield 'openai' => ['https://api.openai.com', 'openai'];
        yield 'openrouter' => ['https://openrouter.ai/api', 'openrouter'];
        yield 'local stub' => ['http://localhost:11434', 'localhost'];
        yield 'unknown suffix' => ['https://gateway.example', 'gateway.example'];
    }

    #[Test]
    public function it_reports_the_scheme_and_host_the_posture_check_reasons_about(): void
    {
        $upstream = new UpstreamConfig('https://api.openai.com/v1', 'k');

        self::assertSame('https', $upstream->scheme());
        self::assertSame('api.openai.com', $upstream->host());
    }

    #[Test]
    public function a_url_with_no_scheme_or_host_reports_neither(): void
    {
        $upstream = new UpstreamConfig('/relative/path', 'k');

        self::assertSame('', $upstream->scheme());
        self::assertSame('', $upstream->host());
    }

    #[Test]
    public function a_query_string_on_the_base_url_survives_normalisation(): void
    {
        self::assertSame(
            'https://gateway.example/v1/chat/completions?tenant=eu',
            (new UpstreamConfig('https://gateway.example?tenant=eu', 'k'))->chatCompletionsUrl(),
        );
    }
}
