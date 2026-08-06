<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * §13.10.1 (a): the first thing that happens to any message, and the cheapest.
 *
 * An unapproved sender costs one file read and produces a pairing code. No
 * model call, no filesystem access, no tokens — which is the whole point of
 * putting the gate ahead of everything else rather than somewhere sensible
 * inside the loop. A stranger who finds the bot cannot spend your money.
 */
final readonly class PairingGate
{
    /** How the operator is told to approve a sender, quoted back on the channel. */
    public const string PAIR_CLI = 'php examples/ch13-advanced-agentic/personal-agent/bin/pair.php';

    public function __construct(private PairingManager $pairing)
    {
    }

    /** The refusal to return, or `null` when the sender may proceed. */
    public function check(ChannelMessage $message, Telemetry $telemetry): ?AgentResult
    {
        $attrs = ['channel' => $message->channel->value, 'fromId' => $message->fromId];

        $approved = $telemetry->span(
            'pairing.check',
            $attrs,
            fn (): bool => $this->pairing->isApproved($message->channel, $message->fromId),
        );
        if ($approved) {
            return null;
        }

        $code = $telemetry->span(
            'pairing.request',
            $attrs,
            fn (): string => $this->pairing->requestPairing($message->channel, $message->fromId),
        );

        return AgentResult::refused(FailureReason::PairingRequired, $telemetry->trace(), sprintf(
            'Pairing required. Run: %s approve %s %s  (or:  %s approve-code %s)',
            self::PAIR_CLI,
            $message->channel->value,
            $message->fromId,
            self::PAIR_CLI,
            $code,
        ));
    }
}
