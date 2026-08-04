<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Unit;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskResultInterpolator;
use AgenticAi\Ch08\MultiAgentEtl\Tasks\EtlTasks;
use PHPUnit\Framework\TestCase;

/**
 * `{taskResult:taskN}` is KaibanJS' result-passing syntax and it is printed in the
 * book, so the port keeps the placeholder shape byte for byte.
 */
final class TaskResultInterpolatorTest extends TestCase
{
    private TaskResultInterpolator $interpolator;

    protected function setUp(): void
    {
        $this->interpolator = new TaskResultInterpolator();
    }

    public function testItQuotesAFinishedTaskResultIntoTheNextPrompt(): void
    {
        $prompt = $this->interpolator->interpolate(
            EtlTasks::validationAndLoad()->description,
            ['task3' => '{"grand_total":1500.0}']
        );

        self::assertStringContainsString('{"grand_total":1500.0}', $prompt);
        self::assertStringNotContainsString('{taskResult:task3}', $prompt);
    }

    public function testItResolvesEveryPlaceholderInADescription(): void
    {
        $prompt = $this->interpolator->interpolate(
            EtlTasks::transformation()->description,
            ['task1' => 'INVOICE-SUMMARY', 'task2' => 'PRICING-ROWS']
        );

        self::assertStringContainsString('INVOICE-SUMMARY', $prompt);
        self::assertStringContainsString('PRICING-ROWS', $prompt);
    }

    public function testAnUnresolvedPlaceholderSurvivesInsteadOfVanishing(): void
    {
        // A broken wiring must be visible in the prompt, not silently blanked.
        $prompt = $this->interpolator->interpolate('Take {taskResult:task9}.', ['task1' => 'x']);

        self::assertSame('Take {taskResult:task9}.', $prompt);
    }
}
