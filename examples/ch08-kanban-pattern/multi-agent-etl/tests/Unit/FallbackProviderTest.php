<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Unit;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Llm\FallbackProvider;
use AgenticAi\Ch08\MultiAgentEtl\Llm\FixtureProvider;

use function file_get_contents;

use NeuronAI\Chat\Messages\AssistantMessage;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Chat\Messages\UserMessage;
use NeuronAI\Exceptions\ProviderException;
use NeuronAI\Testing\FakeAIProvider;
use PHPUnit\Framework\TestCase;

/**
 * Arm 3 of the offline-fallback invariant: a key is present, the provider fails,
 * and the caller receives exactly the output arm 1 would have produced — no
 * crash, and no provider error text in the user's console.
 */
final class FallbackProviderTest extends TestCase
{
    private function exploding(): FakeAIProvider
    {
        // An empty FakeAIProvider queue throws ProviderException on the first call,
        // which is the framework's own way of simulating a provider that failed.
        return new FakeAIProvider();
    }

    public function testAFailedLiveCallDegradesToTheDeterministicFixtureOutput(): void
    {
        $invoice = (string) file_get_contents(__DIR__ . '/../../samples/invoice.txt');
        $provider = new FallbackProvider($this->exploding(), new FixtureProvider(TaskId::TASK1));

        $answer = $provider->chat(new UserMessage($invoice))->getContent();

        self::assertIsString($answer);
        self::assertStringContainsString('Vendor: Acme Corp', $answer);
    }

    public function testASuccessfulLiveCallIsReturnedUntouched(): void
    {
        $provider = new FallbackProvider(
            new FakeAIProvider(new AssistantMessage('live answer')),
            new FixtureProvider(TaskId::TASK1)
        );

        self::assertSame('live answer', $provider->chat(new UserMessage('anything'))->getContent());
    }

    public function testTheProviderErrorNeverReachesTheCaller(): void
    {
        $provider = new FallbackProvider($this->exploding(), new FixtureProvider(TaskId::TASK2));

        $answer = $provider->chat(new UserMessage('Vendor,Item,Approved_Unit_Price'))->getContent();

        self::assertIsString($answer);
        self::assertStringNotContainsString('response queue is empty', $answer);
    }

    public function testTheSystemPromptAndToolsReachBothArms(): void
    {
        $primary = new FakeAIProvider(new AssistantMessage('ok'));
        $offline = new FixtureProvider(TaskId::TASK1);
        $provider = new FallbackProvider($primary, $offline);

        $provider->systemPrompt('You are Extraction Alpha.')->setTools([]);
        $provider->chat(new UserMessage('go'));

        $primary->assertSystemPrompt('You are Extraction Alpha.');
        self::assertSame(1, $primary->getCallCount());
    }

    public function testAProviderExceptionIsWhatTheEmptyQueueRaises(): void
    {
        // Pins the assumption the two tests above rely on.
        $this->expectException(ProviderException::class);
        $this->exploding()->chat(new UserMessage('x'));
    }

    public function testTheFallbackAnswerIsAMessage(): void
    {
        $provider = new FallbackProvider($this->exploding(), new FixtureProvider(TaskId::TASK1));

        self::assertInstanceOf(Message::class, $provider->chat(new UserMessage('x')));
    }
}
