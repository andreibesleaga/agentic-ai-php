<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\Channel;
use AgenticAi\Ch13\PersonalAgent\ChannelMessage;
use AgenticAi\Ch13\PersonalAgent\CliChannel;
use AgenticAi\Ch13\PersonalAgent\MessageHandler;
use AgenticAi\Ch13\PersonalAgent\PairingManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The channel adapter over in-memory streams — no terminal, no subprocess.
 *
 * What is being pinned is the *shape* the adapter produces: the orchestrator
 * must not be able to tell a piped line from a Telegram DM, which is the
 * property that makes a second channel a wiring change rather than a rewrite.
 */
final class CliChannelTest extends TestCase
{
    #[Test]
    public function it_answers_one_line_and_writes_the_reply_to_stdout(): void
    {
        [$transcript] = $this->drive("hello\n", new EchoHandler());

        self::assertSame("handled: hello\n", $transcript);
    }

    #[Test]
    public function it_answers_every_line_in_order_until_end_of_input(): void
    {
        [$transcript] = $this->drive("one\ntwo\nthree\n", new EchoHandler());

        self::assertSame("handled: one\nhandled: two\nhandled: three\n", $transcript);
    }

    #[Test]
    public function it_skips_blank_lines_without_bothering_the_agent(): void
    {
        [$transcript, $handler] = $this->drive("\n   \nreal\n", new EchoHandler());

        self::assertSame("handled: real\n", $transcript);
        self::assertCount(1, $handler->seen);
    }

    #[Test]
    public function it_trims_the_line_before_handing_it_over(): void
    {
        [, $handler] = $this->drive("  padded  \n", new EchoHandler());

        self::assertSame('padded', $handler->seen[0]->text);
    }

    #[Test]
    public function it_handles_a_last_line_with_no_trailing_newline(): void
    {
        [$transcript] = $this->drive('no newline', new EchoHandler());

        self::assertSame("handled: no newline\n", $transcript);
    }

    #[Test]
    public function the_message_it_builds_is_the_one_the_orchestrator_expects(): void
    {
        [, $handler] = $this->drive("hi\n", new EchoHandler());
        $message = $handler->seen[0];

        self::assertSame(PairingManager::CLI_FROM_ID, $message->fromId);
        self::assertSame(Channel::Cli, $message->channel);
        self::assertSame(CliChannel::SESSION_ID, $message->sessionId);
        self::assertFalse($message->hasImage());
    }

    #[Test]
    public function it_prompts_only_when_a_human_is_watching(): void
    {
        [$piped] = $this->drive("hi\n", new EchoHandler());
        [$interactive] = $this->drive("hi\n", new EchoHandler(), interactive: true);

        self::assertStringNotContainsString(CliChannel::PROMPT, $piped);
        self::assertSame(
            CliChannel::PROMPT . "handled: hi\n" . CliChannel::PROMPT,
            $interactive,
        );
    }

    #[Test]
    public function empty_input_produces_no_output_at_all(): void
    {
        [$transcript, $handler] = $this->drive('', new EchoHandler());

        self::assertSame('', $transcript);
        self::assertSame([], $handler->seen);
    }

    /** @return array{0: string, 1: EchoHandler} */
    private function drive(string $input, EchoHandler $handler, bool $interactive = false): array
    {
        $in = fopen('php://memory', 'w+');
        $out = fopen('php://memory', 'w+');
        self::assertIsResource($in);
        self::assertIsResource($out);

        fwrite($in, $input);
        rewind($in);

        (new CliChannel($in, $out, $interactive))->run($handler);

        rewind($out);

        return [(string) stream_get_contents($out), $handler];
    }
}

/** Records what it was given and answers predictably. */
final class EchoHandler implements MessageHandler
{
    /** @var list<ChannelMessage> */
    public array $seen = [];

    public function handle(ChannelMessage $message): string
    {
        $this->seen[] = $message;

        return 'handled: ' . $message->text;
    }
}
