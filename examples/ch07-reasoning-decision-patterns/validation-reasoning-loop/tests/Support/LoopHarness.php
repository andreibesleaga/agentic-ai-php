<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support;

use AgenticAi\Ch07\ValidationReasoningLoop\ExperienceBuffer;
use AgenticAi\Ch07\ValidationReasoningLoop\LoopSettings;
use AgenticAi\Ch07\ValidationReasoningLoop\MockTools;
use AgenticAi\Ch07\ValidationReasoningLoop\NativeRandomizer;
use AgenticAi\Ch07\ValidationReasoningLoop\PlanGate;
use AgenticAi\Ch07\ValidationReasoningLoop\Proposer;
use AgenticAi\Ch07\ValidationReasoningLoop\ReasoningLoop;
use AgenticAi\Ch07\ValidationReasoningLoop\ReflectionWriter;
use AgenticAi\Ch07\ValidationReasoningLoop\StepExecutor;
use AgenticAi\Ch07\ValidationReasoningLoop\ToolDispatcher;

require_once __DIR__ . '/TempDir.php';
require_once __DIR__ . '/FixedClock.php';

/**
 * Assembles a fully-deterministic loop: a temp-backed buffer with a seeded
 * randomiser, a clock that never moves, and the real gates.
 *
 * Keeping the wiring in one place is also what keeps each test class under the
 * repository's coupling limit — a loop needs seven collaborators, and repeating
 * that graph in every test would say nothing about the behaviour under test.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") — this class IS the object
 * graph, so knowing every node is its whole job. CouplingBetweenObjects is a
 * design smell rule aimed at classes that acquired dependencies by accident;
 * `bin/main.php` does exactly the same wiring and escapes the rule only because
 * it is procedural. Suppressed here, and only here, rather than pretending a
 * composition root can be decoupled from what it composes.
 */
final class LoopHarness
{
    public readonly ExperienceBuffer $buffer;

    private readonly TempDir $temp;

    public function __construct(string $name = 'buffer.json')
    {
        $this->temp = new TempDir();
        $this->buffer = new ExperienceBuffer(32, $this->temp->file($name), new NativeRandomizer(11));
    }

    public function loop(
        Proposer $proposer,
        ?ToolDispatcher $dispatcher = null,
        int $maxIterations = LoopSettings::DEFAULT_MAX_ITERATIONS,
    ): ReasoningLoop {
        $settings = new LoopSettings(
            required: MockTools::REQUIRED_TOOLS,
            maxIterations: $maxIterations,
            clock: new FixedClock(),
        );

        return new ReasoningLoop(
            $proposer,
            new PlanGate($settings),
            new StepExecutor(
                $dispatcher ?? new MockTools(),
                new ReflectionWriter($this->buffer, $settings->clock),
            ),
            $settings,
        );
    }

    public function remove(): void
    {
        $this->temp->remove();
    }
}
