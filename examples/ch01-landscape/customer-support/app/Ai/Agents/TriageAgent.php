<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Domain\Support\SupportDomain;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\CanActAsTool;
use Laravel\Ai\Promptable;

/**
 * The front-desk generalist — port of the TypeScript `faq.workflow.ts`.
 *
 * `CanActAsTool` is the whole reason this chapter is the one built on Laravel:
 * implementing it turns this agent into a callable tool on {@see Supervisor},
 * so "the supervisor delegates to a specialist" is one line of framework rather
 * than a hand-rolled dispatch loop. The tool's name is the routing domain
 * verbatim, which is what lets `SupervisorRouter` read the route straight off
 * the tool call the model made.
 */
final class TriageAgent implements Agent, CanActAsTool
{
    use Promptable;

    public const string INSTRUCTIONS = <<<'TXT'
        You are the front-desk generalist for a consumer electronics company.
        You answer warranty status inquiries, coverage questions and general product information,
        and you hand anything else to the Billing or Technical specialist.
        Work only from the coverage facts you are given.
        Answer the customer in one or two sentences.
        TXT;

    public function name(): string
    {
        return SupportDomain::Triage->value;
    }

    public function description(): string
    {
        return 'Handles warranty status inquiries, coverage questions and general product '
            .'information. Also the fallback for anything that is neither billing nor technical.';
    }

    public function instructions(): string
    {
        return self::INSTRUCTIONS;
    }
}
