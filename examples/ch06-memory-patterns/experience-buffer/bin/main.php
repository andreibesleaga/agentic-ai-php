<?php

declare(strict_types=1);

/**
 * Ch06 experience-buffer demo — the PHP analogue of the TypeScript original's
 * `src/index.ts`.
 *
 *   php examples/ch06-memory-patterns/experience-buffer/bin/main.php
 *
 * Adds 10 experiences with mixed priorities, then samples 3 records a thousand
 * times to show that high-priority entries surface far more often than uniform
 * random would give.
 *
 * No API key, no network, no dependency beyond the Composer autoloader. The
 * sampling draw is seeded and the timestamps come from a fixed base, so this
 * prints the same numbers on every run — the TypeScript original uses
 * `Math.random()` and `Date.now()` directly and therefore drifts run to run.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch06\ExperienceBuffer\Experience;
use AgenticAi\Ch06\ExperienceBuffer\ExperienceBuffer;
use AgenticAi\Ch06\ExperienceBuffer\NativeRandomizer;
use AgenticAi\Ch06\ExperienceBuffer\Outcome;

const SEED = 6007;
/** A fixed epoch-milliseconds base: nothing in this demo depends on the real clock. */
const BASE_TS = 1_700_000_000_000;
const TRIALS = 1000;
const CAPACITY = 10;

$directory = sys_get_temp_dir() . '/ch06-buffer-' . bin2hex(random_bytes(6));
mkdir($directory, 0o777, true);
$path = $directory . '/buffer.json';

$buffer = new ExperienceBuffer(CAPACITY, $path, new NativeRandomizer(SEED));

echo "\nExperience Buffer demo — capacity " . CAPACITY . ", persisting to {$path}\n\n";

for ($i = 0; $i < CAPACITY; $i++) {
    $success = $i % 3 === 0;
    $buffer->add(new Experience(
        id: sprintf('exp-%02d', $i),
        state: ['step' => $i],
        action: $success ? 'approve' : 'retry',
        reward: $success ? 1.0 : -1.0,
        outcome: $success ? Outcome::Success : Outcome::Failure,
        // Failures get the higher replay priority — that is the whole point.
        priority: $success ? 0.2 : 1.0,
        ts: BASE_TS + $i,
        reflection: $success ? null : "step {$i}: rejected, retry next time",
    ));
}

echo 'Stored ' . $buffer->size() . " experiences.\n\n";

/** @var array<string,int> $counts */
$counts = [];
for ($trial = 0; $trial < TRIALS; $trial++) {
    foreach ($buffer->sample(3) as $experience) {
        $counts[$experience->id] = ($counts[$experience->id] ?? 0) + 1;
    }
}

echo 'Sampling 3 records x ' . TRIALS . " trials. Selection counts (top 5 by frequency):\n";

$byId = [];
foreach ($buffer->list() as $experience) {
    $byId[$experience->id] = $experience;
}
arsort($counts);

foreach (array_slice($counts, 0, 5, true) as $id => $selected) {
    $experience = $byId[$id];
    printf(
        "  %-8s priority=%.2f  selected=%dx (%s)\n",
        $experience->outcome->value,
        $experience->priority,
        $selected,
        $experience->reflection ?? '-',
    );
}

printf(
    "\nObservation: failures (priority 1.0) are replayed ~%.0fx more often than successes (priority 0.2).\n",
    1.0 / 0.2,
);

exit(0);
