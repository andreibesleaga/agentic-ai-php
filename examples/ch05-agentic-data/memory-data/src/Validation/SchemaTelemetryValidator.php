<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * The **declarative** telemetry lane: the same {@see Rule}/{@see RuleChecker}
 * kernel the LLM edge uses, pointed at the telemetry contract.
 *
 * This is the zod-shaped answer — the contract is data, so it can also be
 * printed, diffed or shipped as documentation. It is not the lane the hot path
 * runs (that is {@see FastTelemetryValidator}); it exists so the cheap lane has
 * something independent to be checked against.
 */
final class SchemaTelemetryValidator implements TelemetryValidator
{
    private readonly RuleChecker $checker;

    public function __construct()
    {
        $this->checker = new RuleChecker();
    }

    public function check(mixed $raw): array
    {
        if (!is_array($raw)) {
            return ['(root): expected an object'];
        }

        $errors = $this->apply($this->eventRules(), $raw, '');

        $metrics = $raw['metrics'] ?? null;
        if (!is_array($metrics)) {
            $errors[] = 'metrics: expected an object';

            return $errors;
        }

        return [...$errors, ...$this->apply($this->metricRules(), $metrics, 'metrics.')];
    }

    /** @return list<Rule> */
    public function eventRules(): array
    {
        return [
            new Rule('eventId', RuleType::Uuid),
            new Rule('agentId', RuleType::Text),
            new Rule('workflowId', RuleType::Text),
            new Rule('timestamp', RuleType::Number),
            new Rule('eventType', RuleType::Enum, allowed: EventType::wireValues()),
        ];
    }

    /** @return list<Rule> */
    public function metricRules(): array
    {
        return array_map(
            static fn (string $field): Rule => new Rule($field, RuleType::Number),
            ['cpuUsagePercent', 'memoryConsumedKb', 'tokensGenerated', 'latencyMs'],
        );
    }

    /**
     * @param list<Rule>          $rules
     * @param array<mixed, mixed> $values
     *
     * @return list<string>
     */
    private function apply(array $rules, array $values, string $prefix): array
    {
        $errors = [];
        foreach ($rules as $rule) {
            $violation = $this->checker->violation($rule, $values[$rule->field] ?? null);
            if ($violation !== null) {
                $errors[] = $prefix . $rule->field . ': ' . $violation;
            }
        }

        return $errors;
    }
}
