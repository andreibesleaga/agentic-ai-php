<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\E2E;

use AgenticAi\Ch13\PersonalAgent\AgentResult;
use AgenticAi\Ch13\PersonalAgent\Channel;
use AgenticAi\Ch13\PersonalAgent\ChannelMessage;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmClientFactory;
use AgenticAi\Ch13\PersonalAgent\Llm\OfflineLlmClient;
use AgenticAi\Ch13\PersonalAgent\McpFsClient;
use AgenticAi\Ch13\PersonalAgent\MonotonicClock;
use AgenticAi\Ch13\PersonalAgent\Orchestrator;
use AgenticAi\Ch13\PersonalAgent\PairingGate;
use AgenticAi\Ch13\PersonalAgent\PairingManager;
use AgenticAi\Ch13\PersonalAgent\RunConfig;
use AgenticAi\Ch13\PersonalAgent\Span;
use AgenticAi\Ch13\PersonalAgent\Telemetry;
use AgenticAi\Ch13\PersonalAgent\ToolDispatcher;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\TempWorkspace;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/TempWorkspace.php';

/**
 * The whole agent with a real model behind it: real Anthropic call, real MCP
 * server subprocess, real sandbox.
 *
 * Excluded by default (`phpunit.xml` excludes the `live` group). Run it with:
 *
 *     ANTHROPIC_API_KEY=… php vendor/bin/phpunit --group live --testsuite ch13
 *
 * Shape only. The assertion is "the model read the file and did not fall back
 * to the scripted trace", never a particular sentence — a model's exact wording
 * is not a contract, and a test that pretends otherwise fails on a good day.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") a live test assembles the example's
 * whole object graph; the limit is enforced without exception on src/ and bin/.
 */
#[Group('live')]
final class LiveSmokeTest extends TestCase
{
    private const string CANARY = 'The passphrase is opalescent-ferret.';

    private const string PROMPT = 'Read notes.md and quote the passphrase it contains, verbatim.';

    #[Test]
    public function a_real_model_answers_from_the_sandboxed_file(): void
    {
        $result = $this->ask($this->apiKeyOrSkip());

        self::assertTrue($result->isOk(), 'the run failed: ' . $result->reply());
        self::assertStringContainsString('opalescent-ferret', $result->reply());
        self::assertStringNotContainsString(
            OfflineLlmClient::OFFLINE_PREFIX,
            $result->reply(),
            'the live path did not execute',
        );
        self::assertContains('tool.read_text_file', array_map(
            static fn (Span $span): string => $span->name,
            $result->trace(),
        ));
    }

    private function ask(string $apiKey): AgentResult
    {
        $workspace = TempWorkspace::make();
        $workspace->file('notes.md', self::CANARY);

        $pairing = new PairingManager($workspace->outer . '/pairing.json');
        $pairing->ensureCliApproved();

        $files = McpFsClient::connect($workspace->root);

        try {
            return (new Orchestrator(
                (new LlmClientFactory([LlmClientFactory::API_KEY_VAR => $apiKey]))->make(),
                new PairingGate($pairing),
                new ToolDispatcher($files),
                RunConfig::forModel(LlmClientFactory::DEFAULT_MODEL),
            ))->run($this->message(), new Telemetry(new MonotonicClock(), \STDERR));
        } finally {
            $files->disconnect();
            $workspace->cleanup();
        }
    }

    private function message(): ChannelMessage
    {
        return new ChannelMessage(
            fromId: PairingManager::CLI_FROM_ID,
            channel: Channel::Cli,
            sessionId: 'live-1',
            text: self::PROMPT,
        );
    }

    private function apiKeyOrSkip(): string
    {
        $key = getenv(LlmClientFactory::API_KEY_VAR);
        if (!is_string($key) || $key === '') {
            self::markTestSkipped('Set ANTHROPIC_API_KEY to run this live smoke test.');
        }

        return $key;
    }
}
