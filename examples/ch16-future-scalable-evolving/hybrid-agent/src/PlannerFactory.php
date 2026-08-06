<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Chooses which arm of the {@see Planner} seam a run uses.
 *
 * This is the only place that turns a key into a provider client. Everything
 * below it is handed a planner and cannot tell which one it got — which is what
 * makes the offline path the default rather than a special case.
 */
final class PlannerFactory
{
    public static function fromSettings(PlannerSettings $settings): Planner
    {
        $offline = new OfflinePlanner();
        if ($settings->apiKey === null) {
            return $offline;
        }

        $sdk = \OpenAI::factory()
            ->withApiKey($settings->apiKey)
            ->withBaseUri(OpenRouterPlanner::OPENROUTER_BASE_URL)
            ->make();

        return new OpenRouterPlanner($sdk, $offline, $settings->model);
    }
}
