<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Unit;

use AgenticAi\Ch16\HybridAgent\Config;
use AgenticAi\Ch16\HybridAgent\OpenRouterPlanner;
use AgenticAi\Ch16\HybridAgent\RunLimits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The environment is read in exactly one place, and it is read from a map that
 * the caller supplies — so this suite never touches `putenv()` or `$_ENV`.
 */
final class ConfigTest extends TestCase
{
    #[Test]
    public function an_empty_environment_yields_the_offline_defaults(): void
    {
        $config = Config::fromEnvironment([]);

        self::assertNull($config->planner->apiKey);
        self::assertSame(OpenRouterPlanner::DEFAULT_MODEL, $config->planner->model);
        self::assertSame('https://openrouter.ai/api/v1', $config->planner->baseUrl);
        self::assertSame(Config::DEFAULT_MCP_ENDPOINT, $config->mcpEndpoint);
        self::assertSame(Config::DEFAULT_REFLECTIONS_PATH, $config->reflectionsPath);
        self::assertSame(RunLimits::DEFAULT_TOKEN_BUDGET, $config->limits->budgetTokens);
        self::assertSame(RunLimits::DEFAULT_MAX_ITER, $config->limits->maxIter);
    }

    #[Test]
    public function every_variable_can_be_overridden(): void
    {
        $config = Config::fromEnvironment([
            'OPENROUTER_API_KEY' => 'sk-or-test',
            'OPENROUTER_MODEL' => 'openai/gpt-5',
            'MCP_ENDPOINT' => 'http://mcp.internal:9000/mcp',
            'REFLECTIONS_PATH' => '/var/log/reflections.jsonl',
            'TOKEN_BUDGET' => '1500',
            'MAX_ITER' => '3',
        ]);

        self::assertSame('sk-or-test', $config->planner->apiKey);
        self::assertSame('openai/gpt-5', $config->planner->model);
        self::assertSame('http://mcp.internal:9000/mcp', $config->mcpEndpoint);
        self::assertSame('/var/log/reflections.jsonl', $config->reflectionsPath);
        self::assertSame(1_500, $config->limits->budgetTokens);
        self::assertSame(3, $config->limits->maxIter);
    }

    #[Test]
    public function the_provider_address_can_be_replaced_from_the_environment(): void
    {
        $config = Config::fromEnvironment(['OPENROUTER_BASE_URL' => 'http://localhost:11434/v1']);

        self::assertSame('http://localhost:11434/v1', $config->planner->baseUrl);
        self::assertSame('https://openrouter.ai/api/v1', Config::fromEnvironment(['OPENROUTER_BASE_URL' => ''])->planner->baseUrl);
    }

    #[Test]
    public function https_and_plain_http_to_this_machine_are_accepted(): void
    {
        foreach (['https://gateway.example.org/v1', 'http://127.0.0.1:11434/v1', 'http://[::1]:11434/v1', 'http://localhost:11434/v1'] as $url) {
            self::assertSame($url, Config::fromEnvironment(['OPENROUTER_BASE_URL' => $url])->planner->baseUrl);
        }
    }

    #[Test]
    public function plain_http_to_another_host_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('OPENROUTER_BASE_URL must use https, or http to localhost only');
        Config::fromEnvironment(['OPENROUTER_BASE_URL' => 'http://gateway.example.org/v1']);
    }

    #[Test]
    public function an_empty_string_is_treated_as_unset(): void
    {
        $config = Config::fromEnvironment(['OPENROUTER_API_KEY' => '', 'MCP_ENDPOINT' => '']);

        self::assertNull($config->planner->apiKey);
        self::assertSame(Config::DEFAULT_MCP_ENDPOINT, $config->mcpEndpoint);
    }

    /**
     * The TypeScript's `Math.max(1, parseInt(raw, 10) || fallback)` clamp,
     * reproduced case for case: unparseable and zero fall back, negatives clamp
     * to 1, and a real number wins.
     */
    #[Test]
    #[DataProvider('clampCases')]
    public function the_iteration_cap_is_clamped_like_the_typescript(string $raw, int $expected): void
    {
        self::assertSame($expected, Config::fromEnvironment(['MAX_ITER' => $raw])->limits->maxIter);
    }

    /** @return iterable<string, array{string, int}> */
    public static function clampCases(): iterable
    {
        yield 'a plain number wins' => ['7', 7];
        yield 'unparseable falls back' => ['not-a-number', RunLimits::DEFAULT_MAX_ITER];
        yield 'zero falls back' => ['0', RunLimits::DEFAULT_MAX_ITER];
        yield 'negative clamps to one' => ['-4', 1];
    }
}
