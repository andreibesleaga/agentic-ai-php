<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Support;

use AgenticAi\Ch13\PersonalAgent\AgentResult;
use AgenticAi\Ch13\PersonalAgent\BudgetOptions;
use AgenticAi\Ch13\PersonalAgent\Channel;
use AgenticAi\Ch13\PersonalAgent\ChannelMessage;
use AgenticAi\Ch13\PersonalAgent\FileReader;
use AgenticAi\Ch13\PersonalAgent\ImageMime;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmCallResult;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmClient;
use AgenticAi\Ch13\PersonalAgent\Llm\TextBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\ToolUseBlock;
use AgenticAi\Ch13\PersonalAgent\Orchestrator;
use AgenticAi\Ch13\PersonalAgent\PairingGate;
use AgenticAi\Ch13\PersonalAgent\PairingManager;
use AgenticAi\Ch13\PersonalAgent\RunConfig;
use AgenticAi\Ch13\PersonalAgent\Span;
use AgenticAi\Ch13\PersonalAgent\Telemetry;
use AgenticAi\Ch13\PersonalAgent\ToolDispatcher;
use AgenticAi\Ch13\PersonalAgent\Usage;

/**
 * One wired-up orchestrator with every collaborator under the test's control:
 * a scripted model, an in-memory filesystem, a real pairing file in a temp
 * directory, and a clock that only moves when a test moves it.
 *
 * Shared by the three orchestrator suites so each of them stays about one
 * §13.10.1 criterion rather than about wiring.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") a harness that assembles the example's
 * whole object graph exceeds a *production* coupling budget by construction; the limit is
 * enforced without exception on src/ and bin/.
 */
final class OrchestratorHarness
{
    public readonly TempWorkspace $workspace;

    public readonly FixedClock $clock;

    /** @var resource */
    private $spans;

    public function __construct(
        private readonly bool $approved = true,
        private readonly BudgetOptions $budget = new BudgetOptions(),
    ) {
        $this->workspace = TempWorkspace::make();
        $this->clock = new FixedClock();

        $spans = fopen('php://memory', 'w+');
        if ($spans === false) {
            throw new \RuntimeException('Could not open an in-memory span stream.');
        }
        $this->spans = $spans;
    }

    public function run(LlmClient $llm, FileReader $files, ?ChannelMessage $message = null): AgentResult
    {
        $pairing = new PairingManager(
            $this->workspace->root . '/pairing.json',
            new SequentialCodeGenerator(),
        );
        if ($this->approved) {
            $pairing->approve(Channel::Telegram, 'user-1');
        }

        return (new Orchestrator(
            $llm,
            new PairingGate($pairing),
            new ToolDispatcher($files),
            RunConfig::forModel('claude-haiku-4-5', $this->budget, $this->clock),
        ))->run($message ?? self::message(), new Telemetry($this->clock, $this->spans));
    }

    public function cleanup(): void
    {
        $this->workspace->cleanup();
    }

    /** The span names a run recorded, in closing order. */
    public static function spanNames(AgentResult $result): array
    {
        return array_map(static fn (Span $span): string => $span->name, $result->trace());
    }

    public static function message(?string $imageBase64 = null, ?ImageMime $mime = null): ChannelMessage
    {
        return new ChannelMessage(
            fromId: 'user-1',
            channel: Channel::Telegram,
            sessionId: 'session-1',
            text: "what's in notes.md?",
            imageBase64: $imageBase64,
            imageMime: $mime,
        );
    }

    /** A turn in which the model asks to read one path. */
    public static function toolUse(string $id, string $path): LlmCallResult
    {
        return new LlmCallResult(
            [new ToolUseBlock($id, 'read_text_file', ['path' => $path])],
            LlmCallResult::STOP_TOOL_USE,
            new Usage(inputTokens: 20, outputTokens: 10),
        );
    }

    /** A turn in which the model answers and stops. */
    public static function answer(string $text): LlmCallResult
    {
        return new LlmCallResult(
            [new TextBlock($text)],
            LlmCallResult::STOP_END_TURN,
            new Usage(inputTokens: 30, outputTokens: 15),
        );
    }
}
