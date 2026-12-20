<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch10\ArchetypeArena;

use AgenticAi\Ch10\ArchetypeArena\OpenRouterLlm;
use PHPUnit\Framework\TestCase;

/** The OpenRouter address can be replaced from the environment; unset, it is unchanged. */
final class BaseUrlTest extends TestCase
{
    private string|false $previous;

    protected function setUp(): void
    {
        $this->previous = getenv('OPENROUTER_BASE_URL');
        unset($_ENV['OPENROUTER_BASE_URL'], $_SERVER['OPENROUTER_BASE_URL']);
    }

    protected function tearDown(): void
    {
        putenv($this->previous === false ? 'OPENROUTER_BASE_URL' : "OPENROUTER_BASE_URL={$this->previous}");
        unset($_ENV['OPENROUTER_BASE_URL'], $_SERVER['OPENROUTER_BASE_URL']);
    }

    public function testTheDefaultIsUnchangedWhenTheVariableIsUnset(): void
    {
        putenv('OPENROUTER_BASE_URL');

        self::assertSame('https://openrouter.ai/api/v1', OpenRouterLlm::baseUrl());
    }

    public function testAnEmptyValueCountsAsUnset(): void
    {
        putenv('OPENROUTER_BASE_URL=');

        self::assertSame('https://openrouter.ai/api/v1', OpenRouterLlm::baseUrl());
    }

    public function testTheVariableIsRead(): void
    {
        putenv('OPENROUTER_BASE_URL=http://localhost:11434/v1');

        self::assertSame('http://localhost:11434/v1', OpenRouterLlm::baseUrl());
    }

    public function testTheVariableIsReadFromTheLoadedEnvironmentToo(): void
    {
        putenv('OPENROUTER_BASE_URL');
        $_ENV['OPENROUTER_BASE_URL'] = 'http://localhost:11434/v1';

        self::assertSame('http://localhost:11434/v1', OpenRouterLlm::baseUrl());
    }

    public function testHttpsAndPlainHttpToThisMachineAreAccepted(): void
    {
        putenv('OPENROUTER_BASE_URL=https://gateway.example.org/v1');
        self::assertSame('https://gateway.example.org/v1', OpenRouterLlm::baseUrl());
        putenv('OPENROUTER_BASE_URL=http://127.0.0.1:11434/v1');
        self::assertSame('http://127.0.0.1:11434/v1', OpenRouterLlm::baseUrl());
    }

    public function testPlainHttpToAnotherHostIsRefused(): void
    {
        putenv('OPENROUTER_BASE_URL=http://gateway.example.org/v1');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('OPENROUTER_BASE_URL must use https, or http to localhost only');
        OpenRouterLlm::baseUrl();
    }
}
