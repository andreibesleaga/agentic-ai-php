<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\E2E;

use AgenticAi\Ch04\ResearchLoop\Anthropic\AnthropicClient;
use AgenticAi\Ch04\ResearchLoop\Anthropic\ClientFactory;
use AgenticAi\Ch04\ResearchLoop\CheckpointStore;
use AgenticAi\Ch04\ResearchLoop\Loop;
use AgenticAi\Ch04\ResearchLoop\LoopConfig;
use AgenticAi\Ch04\ResearchLoop\RecordedTrace;
use AgenticAi\Ch04\ResearchLoop\WebSearchTool;
use AgenticAi\Tests\Ch04\ResearchLoop\TempDir;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../TempDir.php';

/**
 * One real Anthropic run. Excluded from every default run (phpunit.xml excludes
 * the `live` group) and skipped cleanly unless both RUN_LIVE_TESTS=1 and
 * ANTHROPIC_API_KEY are set. Asserts shape only — never model content.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
#[Group('live')]
final class LiveSmokeTest extends TestCase
{
    public function testItAnswersASimpleQuestionAgainstTheRealApi(): void
    {
        $key = getenv('ANTHROPIC_API_KEY') ?: '';
        if (getenv('RUN_LIVE_TESTS') !== '1' || $key === '') {
            self::markTestSkipped('Set RUN_LIVE_TESTS=1 and ANTHROPIC_API_KEY to run the live smoke test.');
        }

        $temp = new TempDir();
        $dir = $temp->make(static::class . 'live');

        try {
            $loop = new Loop(
                // Built exactly the way production builds it, so this test
                // exercises the real factory rather than a parallel wiring that
                // could drift away from it.
                new AnthropicClient((new ClientFactory())->sdk($key)),
                new CheckpointStore($dir),
                new WebSearchTool(),
                new RecordedTrace(),
            );

            $answer = $loop->run('live-smoke', 'What is 2 + 2?', new LoopConfig());

            self::assertNotSame('', trim($answer));
        } finally {
            $temp->remove($dir);
        }
    }
}
