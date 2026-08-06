<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * The CLI channel adapter — and, in this port, the only one.
 *
 * The manuscript calls a second channel "structurally identical"; this is it,
 * and being identical is the load-bearing property: it produces the same
 * {@see ChannelMessage} a Telegram adapter would, so the orchestrator cannot
 * tell them apart and the whole agent is exercisable end to end with no
 * external token. (The TypeScript original's grammY adapter is deliberately not
 * ported — see the README's "Simplifications".)
 *
 * Both streams are constructor arguments, so a test drives the channel with
 * in-memory streams and asserts on the transcript. Replies go to STDOUT; the
 * telemetry spans that accompany them go to STDERR, which is the same split the
 * MCP transport insists on one process further down.
 */
final class CliChannel
{
    public const string PROMPT = '> ';

    public const string SESSION_ID = 'cli-1';

    /** @var resource */
    private $input;

    /** @var resource */
    private $output;

    /**
     * @param resource $input
     * @param resource $output
     * @param bool     $interactive prompt only when a human is watching; a
     *                              prompt in piped output is noise in a transcript
     */
    public function __construct($input, $output, private readonly bool $interactive = false)
    {
        $this->input = $input;
        $this->output = $output;
    }

    /** The production wiring: real stdin and stdout, prompting only on a terminal. */
    public static function forStdio(): self
    {
        return new self(\STDIN, \STDOUT, stream_isatty(\STDOUT));
    }

    /**
     * Read one prompt per line until end-of-input, answering each in turn.
     *
     * Strictly sequential, which is the whole story on this side: the
     * TypeScript original needed a promise chain because Node's `readline`
     * fired queued `line` events concurrently, and PHP's blocking read is
     * ordered by construction. End-of-input — a drained pipe, or Ctrl-D — ends
     * the loop and the caller shuts everything down.
     */
    public function run(MessageHandler $handler): void
    {
        $this->prompt();
        while (($line = fgets($this->input)) !== false) {
            $text = trim($line);
            if ($text !== '') {
                fwrite($this->output, $handler->handle($this->messageFor($text)) . "\n");
            }
            $this->prompt();
        }
    }

    private function messageFor(string $text): ChannelMessage
    {
        return new ChannelMessage(
            fromId: PairingManager::CLI_FROM_ID,
            channel: Channel::Cli,
            sessionId: self::SESSION_ID,
            text: $text,
        );
    }

    private function prompt(): void
    {
        if ($this->interactive) {
            fwrite($this->output, self::PROMPT);
        }
    }
}
