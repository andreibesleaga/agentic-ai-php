<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support;

/**
 * Which model call fails, and how. One entry per call: `ok` or a fault name.
 *
 * The seeded generator is the same linear congruential step in every language
 * of the companion code, so a seed means the same schedule everywhere:
 * `state = (1103515245 * state + 12345) mod 2^31`, `u = state / 2^31`.
 */
final readonly class FaultSchedule
{
    public const string OK = 'ok';

    /** @var list<string> */
    public const array FAULTS = [
        'call_error',
        'timeout',
        'rate_limit',
        'truncated',
        'invalid_json',
        'wrong_shape',
        'empty',
        'noisy',
    ];

    private const int MODULUS = 2_147_483_648;

    /**
     * @param  list<string> $faults the fault names to draw from
     * @return list<string>
     */
    public static function seeded(int $seed, int $length, float $rate, array $faults = self::FAULTS): array
    {
        $state = $seed;
        $schedule = [];
        for ($step = 0; $step < $length; $step++) {
            $state = (1_103_515_245 * $state + 12_345) % self::MODULUS;
            $schedule[] = $state / self::MODULUS >= $rate ? self::OK : $faults[$state % count($faults)];
        }

        return $schedule;
    }
}
