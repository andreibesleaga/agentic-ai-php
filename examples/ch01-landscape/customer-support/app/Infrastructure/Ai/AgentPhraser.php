<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Ai\Agents\BillingAgent;
use App\Ai\Agents\TechnicalAgent;
use App\Ai\Agents\TriageAgent;
use App\Domain\Support\Phraser;
use App\Domain\Support\SupportDomain;
use Laravel\Ai\Contracts\Agent;
use Throwable;

/**
 * The live implementation of the wording seam: one laravel/ai prompt per turn,
 * against the specialist agent that owns the routed domain.
 *
 * The model receives facts the application already computed and no decision to
 * make, so the worst case — a `null` back — costs prose and nothing else.
 */
final readonly class AgentPhraser implements Phraser
{
    public function __construct(
        private BillingAgent $billing,
        private TechnicalAgent $technical,
        private TriageAgent $triage,
        private ?string $model = null,
    ) {
    }

    public function phrase(SupportDomain $domain, string $facts): ?string
    {
        try {
            $text = trim($this->agentFor($domain)->prompt($facts, model: $this->model)->text);
        } catch (Throwable) {
            // Arm three of the §7.1 offline-fallback seam. The broad catch is
            // deliberate: an expired key, a dropped connection, a quota or a
            // rate limit must all degrade to the templated wording rather than
            // crash the turn or leak a provider error into the transcript.
            return null;
        }

        return $text === '' ? null : $text;
    }

    private function agentFor(SupportDomain $domain): Agent
    {
        return match ($domain) {
            SupportDomain::Billing => $this->billing,
            SupportDomain::Technical => $this->technical,
            SupportDomain::Triage => $this->triage,
        };
    }
}
