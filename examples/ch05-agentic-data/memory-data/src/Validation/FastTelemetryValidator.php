<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * The **imperative** telemetry lane — the one the hot path actually runs.
 *
 * Valibot's pitch in the TypeScript original is "under 1 KB, no object graph,
 * cheap enough for thousands of events per second". The honest PHP analogue of
 * that pitch is *no validation machinery at all*: guard clauses written out
 * longhand, no rule objects constructed, no schema walked, nothing allocated
 * when the event is valid — which it almost always is.
 *
 * Written independently of {@see SchemaTelemetryValidator} on purpose. If the
 * two ever disagree, `TelemetryLaneParityTest` fails, and one of them is wrong.
 */
final class FastTelemetryValidator implements TelemetryValidator
{
    private const array METRIC_FIELDS = [
        'cpuUsagePercent',
        'memoryConsumedKb',
        'tokensGenerated',
        'latencyMs',
    ];

    public function check(mixed $raw): array
    {
        if (!is_array($raw)) {
            return ['(root): expected an object'];
        }

        $errors = $this->checkEnvelope($raw);

        $metrics = $raw['metrics'] ?? null;
        if (!is_array($metrics)) {
            $errors[] = 'metrics: expected an object';

            return $errors;
        }

        return [...$errors, ...$this->checkMetrics($metrics)];
    }

    /**
     * @param array<mixed, mixed> $raw
     *
     * @return list<string>
     */
    private function checkEnvelope(array $raw): array
    {
        $errors = [];
        if (!$this->isUuid($raw['eventId'] ?? null)) {
            $errors[] = 'eventId: expected a UUID string';
        }
        if (!is_string($raw['agentId'] ?? null)) {
            $errors[] = 'agentId: expected a string';
        }
        if (!is_string($raw['workflowId'] ?? null)) {
            $errors[] = 'workflowId: expected a string';
        }
        if (!$this->isNumber($raw['timestamp'] ?? null)) {
            $errors[] = 'timestamp: expected a number';
        }
        if (!$this->isEventType($raw['eventType'] ?? null)) {
            $errors[] = 'eventType: expected one of ' . implode(', ', EventType::wireValues());
        }

        return $errors;
    }

    /**
     * @param array<mixed, mixed> $metrics
     *
     * @return list<string>
     */
    private function checkMetrics(array $metrics): array
    {
        $errors = [];
        foreach (self::METRIC_FIELDS as $field) {
            if (!$this->isNumber($metrics[$field] ?? null)) {
                $errors[] = 'metrics.' . $field . ': expected a number';
            }
        }

        return $errors;
    }

    private function isNumber(mixed $value): bool
    {
        // `is_bool` first: PHP would treat `true` as 1, and a token counter of
        // `true` is a producer bug, not a value worth coercing.
        return !is_bool($value) && (is_int($value) || is_float($value));
    }

    private function isUuid(mixed $value): bool
    {
        return is_string($value) && preg_match(RuleChecker::UUID_PATTERN, $value) === 1;
    }

    private function isEventType(mixed $value): bool
    {
        return is_string($value) && EventType::tryFrom($value) !== null;
    }
}
