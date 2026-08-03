<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * The finished report: an ordered list of checks, the resolved local-model
 * settings, and the suggested next steps. A pure value — building it touches
 * nothing, and {@see ReportRenderer} turns it into text.
 */
final readonly class EnvironmentReport
{
    /**
     * @param list<CheckResult> $checks in the order they should be printed
     * @param list<string>      $nextSteps
     */
    public function __construct(
        public array $checks,
        public LocalModels $models,
        public array $nextSteps,
    ) {
    }

    /** The named check, or null when the report does not contain one. */
    public function check(string $name): ?CheckResult
    {
        foreach ($this->checks as $check) {
            if ($check->name === $name) {
                return $check;
            }
        }

        return null;
    }
}
