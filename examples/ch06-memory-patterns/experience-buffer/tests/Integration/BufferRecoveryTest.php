<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch06\ExperienceBuffer\Integration;

use AgenticAi\Ch06\ExperienceBuffer\CorruptBufferFileException;
use AgenticAi\Ch06\ExperienceBuffer\Experience;
use AgenticAi\Ch06\ExperienceBuffer\ExperienceBuffer;
use AgenticAi\Ch06\ExperienceBuffer\InvalidExperienceException;
use AgenticAi\Ch06\ExperienceBuffer\NativeRandomizer;
use AgenticAi\Tests\Ch06\ExperienceBuffer\Support\SequenceRandomizer;
use AgenticAi\Tests\Ch06\ExperienceBuffer\Support\TempDir;
use PHPUnit\Framework\TestCase;

// See ExperienceBufferTest for why the helpers are required rather than autoloaded.
require_once __DIR__ . '/../Support/TempDir.php';
require_once __DIR__ . '/../Support/SequenceRandomizer.php';

/**
 * What the buffer does when its file is missing or corrupt, what `sample()`
 * does at its edges, and which slots a scripted sequence of draws selects.
 *
 * None of this is in the TypeScript suite, which trusts Zod and `JSON.parse` to
 * fail on their own. Writing the schema by hand means owning those cases.
 */
final class BufferRecoveryTest extends TestCase
{
    private TempDir $temp;

    protected function setUp(): void
    {
        $this->temp = new TempDir('ch06-recover-');
    }

    protected function tearDown(): void
    {
        $this->temp->remove();
    }

    /**
     * @param  array<string,mixed> $overrides
     * @return array<string,mixed>
     */
    private static function record(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'exp-1',
            'state' => [],
            'action' => 'noop',
            'reward' => 0,
            'outcome' => 'success',
            'priority' => 1.0,
            'ts' => 1_700_000_000_000,
        ];
    }

    public function testAMissingFileIsSimplyAnEmptyBuffer(): void
    {
        $buffer = new ExperienceBuffer(4, $this->temp->file('never-written.json'), new NativeRandomizer(1));

        self::assertSame(0, $buffer->size());
    }

    public function testAFileThatIsNotJsonIsReportedAsCorrupt(): void
    {
        $path = $this->temp->file();
        file_put_contents($path, '{not json');

        $this->expectException(CorruptBufferFileException::class);
        $this->expectExceptionMessage('not valid JSON');

        new ExperienceBuffer(4, $path, new NativeRandomizer(1));
    }

    public function testAFileHoldingAScalarIsReportedAsCorrupt(): void
    {
        $path = $this->temp->file();
        file_put_contents($path, '42');

        $this->expectException(CorruptBufferFileException::class);
        $this->expectExceptionMessage('must hold a JSON array');

        new ExperienceBuffer(4, $path, new NativeRandomizer(1));
    }

    public function testAMalformedRecordOnDiskIsRejectedOnLoad(): void
    {
        $path = $this->temp->file();
        file_put_contents($path, json_encode([self::record(['priority' => -5])], JSON_THROW_ON_ERROR));

        $this->expectException(InvalidExperienceException::class);

        new ExperienceBuffer(4, $path, new NativeRandomizer(1));
    }

    public function testUpdatePriorityRewritesTheRecordAndTheFile(): void
    {
        $path = $this->temp->file();
        $buffer = new ExperienceBuffer(4, $path, new NativeRandomizer(1));
        $buffer->add(self::record(['id' => 'a', 'priority' => 0.1]));

        $buffer->updatePriority('a', 0.9);

        self::assertSame(0.9, $buffer->list()[0]->priority);
        self::assertSame(0.9, (new ExperienceBuffer(4, $path, new NativeRandomizer(1)))->list()[0]->priority);
    }

    public function testUpdatePriorityIgnoresAnUnknownId(): void
    {
        $buffer = new ExperienceBuffer(4, $this->temp->file(), new NativeRandomizer(1));
        $buffer->add(self::record(['id' => 'a', 'priority' => 0.1]));

        $buffer->updatePriority('nope', 0.9);

        self::assertSame(0.1, $buffer->list()[0]->priority);
    }

    public function testSamplingAnEmptyBufferReturnsNothing(): void
    {
        $buffer = new ExperienceBuffer(4, $this->temp->file(), new NativeRandomizer(1));

        self::assertSame([], $buffer->sample(3));
    }

    public function testANonPositiveSampleSizeReturnsNothingRatherThanDividingByZero(): void
    {
        // PHP-only guard: TypeScript's `total / 0` is Infinity and skips the loop.
        $buffer = new ExperienceBuffer(4, $this->temp->file(), new NativeRandomizer(1));
        $buffer->add(self::record());

        self::assertSame([], $buffer->sample(0));
        self::assertSame([], $buffer->sample(-3));
    }

    public function testAScriptedDrawSelectsExactlyTheExpectedSlots(): void
    {
        // Four equal-priority records: the stratified draw puts one target in
        // each quarter of the total mass, so the result is fully determined —
        // an exact assertion the TypeScript suite cannot make, because it calls
        // Math.random() inline.
        $buffer = new ExperienceBuffer(
            4,
            $this->temp->file(),
            new SequenceRandomizer([0.0, 0.5, 0.99, 0.25]),
        );
        foreach (['a', 'b', 'c', 'd'] as $id) {
            $buffer->add(self::record(['id' => $id, 'priority' => 1.0]));
        }

        $drawn = array_map(static fn (Experience $e): string => $e->id, $buffer->sample(4));

        self::assertSame(['a', 'b', 'c', 'd'], $drawn);
    }
}
