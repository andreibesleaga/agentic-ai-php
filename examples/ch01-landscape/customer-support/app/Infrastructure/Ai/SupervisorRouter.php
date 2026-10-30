<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Ai\Agents\Supervisor;
use App\Domain\Support\KeywordRouter;
use App\Domain\Support\Router;
use App\Domain\Support\RoutingDecision;
use App\Domain\Support\SupportDomain;
use App\Domain\Support\Ticket;
use Throwable;

/**
 * The live classifier: prompt the laravel/ai supervisor agent and read the
 * route off the sub-agent tool it chose to call.
 *
 * This is the payoff of the whole Laravel mandate. The supervisor is not asked
 * "which domain is this?" and then trusted to answer in one word; it is given
 * three specialist *tools* and observed. `AgentTool` names each sub-agent after
 * its routing domain, so the tool call the provider reports IS the routing
 * decision — no free-text parsing, no zod-style enum validation, nothing to
 * drift.
 *
 * All three arms of the offline-fallback invariant meet in `route()`:
 *   1. no key     — this class is never bound; {@see KeywordRouter} is.
 *   2. call ok    — the delegated domain, at {@see RoutingDecision::LLM_CONFIDENCE}.
 *   3. call fails, or the model delegated to nothing we recognise — the SAME
 *      deterministic keyword route the keyless run would have produced.
 */
final readonly class SupervisorRouter implements Router
{
    public function __construct(
        private Supervisor $supervisor,
        private KeywordRouter $fallback,
        private ?string $model = null,
    ) {
    }

    public function route(Ticket $ticket): RoutingDecision
    {
        $domain = $this->delegatedDomain($ticket);

        return $domain === null
            ? $this->fallback->route($ticket)
            : RoutingDecision::byLlm($domain);
    }

    private function delegatedDomain(Ticket $ticket): ?SupportDomain
    {
        try {
            $response = $this->supervisor->prompt(
                sprintf('Customer message: "%s"', $ticket->message),
                model: $this->model,
            );
        } catch (Throwable) {
            // Arm three: never crash, never leak the provider's error text.
            return null;
        }

        foreach ($response->toolCalls as $call) {
            $domain = SupportDomain::tryFrom($call->name);

            if ($domain instanceof SupportDomain) {
                return $domain;
            }
        }

        return null;
    }
}
