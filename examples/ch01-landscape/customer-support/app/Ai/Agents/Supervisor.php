<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

/**
 * The supervisor agent — laravel/ai's flagship capability, used for the one
 * thing this chapter is about.
 *
 * `tools()` returns three *agents*, not three tool objects. laravel/ai wraps
 * each in an `AgentTool` (see `Laravel\Ai\Providers\Concerns\GeneratesText`),
 * so from the model's point of view "delegate this ticket to Billing" is an
 * ordinary tool call, and from ours the sub-agent runs with its own
 * instructions and its own tools. That is the entire supervisor pattern in
 * eight lines, and it is why §5b of the porting plan put Laravel on this
 * chapter rather than on a protocol chapter.
 *
 * The instructions are the TypeScript original's triage prompt, re-pointed at
 * this port's three domains (it had four; see the README).
 */
final class Supervisor implements Agent, HasTools
{
    use Promptable;

    public const string INSTRUCTIONS = <<<'TXT'
        You are a customer support triage agent for a consumer electronics company.

        Your job is to classify the customer's message into exactly one of these domains:
        - "billing" - refund requests, payment issues, order disputes, returns
        - "technical" - device issues, broken screens, hardware failures, replacement requests, technician visits, on-site repair appointments
        - "triage" - warranty status inquiries, coverage questions, general product info

        Delegate the message to exactly one matching specialist tool, then reply to the
        customer with that specialist's answer and nothing else. Do not answer yourself,
        and do not call more than one specialist.
        TXT;

    public function __construct(
        private readonly BillingAgent $billing,
        private readonly TechnicalAgent $technical,
        private readonly TriageAgent $triage,
    ) {
    }

    public function instructions(): string
    {
        return self::INSTRUCTIONS;
    }

    /**
     * The dispatch table, as sub-agents-as-tools.
     *
     * @return list<Agent>
     */
    public function tools(): iterable
    {
        return [$this->billing, $this->technical, $this->triage];
    }
}
