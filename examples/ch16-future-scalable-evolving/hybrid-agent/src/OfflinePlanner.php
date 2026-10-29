<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Arm 1 of the offline-fallback seam: the deterministic planner.
 *
 * Always the same two-step plan — one typed MCP tool call plus one sandboxed
 * command — so a keyless run exercises *both* dispatch arms of the orchestrator
 * rather than half of it.
 *
 * Token usage is estimated as `ceil(chars / 4)`, the industry rule of thumb.
 * No clock, no randomness: budget assertions stay stable across machines.
 */
final readonly class OfflinePlanner implements Planner
{
    /** How many orders the offline plan asks for — small enough to read in a terminal. */
    public const int OFFLINE_LIMIT = 3;

    private const int CHARS_PER_TOKEN = 4;

    /**
     * @SuppressWarnings("PHPMD.UnusedFormalParameter") `$prior` is part of the
     * {@see Planner} contract; a deterministic planner ignores it on purpose.
     */
    public function propose(string $goal, array $prior): PlanProposal
    {
        $candidate = [
            'steps' => [
                [
                    'kind' => StepKind::Tool->value,
                    'tool' => OrdersCapabilities::TOOL_NAME,
                    'args' => [
                        'customerId' => OrdersSeeder::DEMO_CUSTOMER_ID,
                        'limit' => self::OFFLINE_LIMIT,
                    ],
                ],
                ['kind' => StepKind::Exec->value, 'command' => 'echo done'],
            ],
        ];

        return new PlanProposal((int) ceil(strlen($goal) / self::CHARS_PER_TOKEN), $candidate);
    }

    public function isLive(): bool
    {
        return false;
    }
}
