<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * Binds the long-lived collaborators to one message, and gives each message its
 * own {@see Telemetry} — a trace belongs to a run, not to the agent.
 *
 * It is also the single place that decides what a refusal looks like, by
 * delegating to {@see AgentResult::reply()}. Add a second channel and the
 * wording cannot drift between them, because there is only one wording.
 */
final class AgentMessageHandler implements MessageHandler
{
    /** @var resource */
    private $traceOutput;

    /** @param resource $traceOutput where span lines go — STDERR in production */
    public function __construct(
        private readonly Orchestrator $orchestrator,
        private readonly MillisecondClock $clock,
        $traceOutput,
    ) {
        $this->traceOutput = $traceOutput;
    }

    public function handle(ChannelMessage $message): string
    {
        return $this->orchestrator
            ->run($message, new Telemetry($this->clock, $this->traceOutput))
            ->reply();
    }
}
