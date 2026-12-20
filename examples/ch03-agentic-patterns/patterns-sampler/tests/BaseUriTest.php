<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch03\PatternsSampler;

use AgenticAi\Ch03\PatternsSampler\OpenRouterLlm;
use PHPUnit\Framework\TestCase;

/** The OpenRouter address can be replaced from the environment; unset, it is unchanged. */
final class BaseUriTest extends TestCase
{
    private string|false $previous;

    protected function setUp(): void
    {
        $this->previous = getenv('OPENROUTER_BASE_URL');
    }

    protected function tearDown(): void
    {
        putenv($this->previous === false ? 'OPENROUTER_BASE_URL' : "OPENROUTER_BASE_URL={$this->previous}");
    }

    public function testTheDefaultIsUnchangedWhenTheVariableIsUnset(): void
    {
        putenv('OPENROUTER_BASE_URL');

        self::assertSame('openrouter.ai/api/v1', OpenRouterLlm::baseUri());
    }

    public function testAnEmptyValueCountsAsUnset(): void
    {
        putenv('OPENROUTER_BASE_URL=');

        self::assertSame('openrouter.ai/api/v1', OpenRouterLlm::baseUri());
    }

    public function testTheVariableIsRead(): void
    {
        putenv('OPENROUTER_BASE_URL=http://localhost:11434/v1');

        self::assertSame('http://localhost:11434/v1', OpenRouterLlm::baseUri());
    }

    public function testHttpsAndPlainHttpToThisMachineAreAccepted(): void
    {
        putenv('OPENROUTER_BASE_URL=https://gateway.example.org/v1');
        self::assertSame('https://gateway.example.org/v1', OpenRouterLlm::baseUri());
        putenv('OPENROUTER_BASE_URL=http://127.0.0.1:11434/v1');
        self::assertSame('http://127.0.0.1:11434/v1', OpenRouterLlm::baseUri());
    }

    public function testPlainHttpToAnotherHostIsRefused(): void
    {
        putenv('OPENROUTER_BASE_URL=http://gateway.example.org/v1');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('OPENROUTER_BASE_URL must use https, or http to localhost only');
        OpenRouterLlm::baseUri();
    }
}
