<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch06\ExperienceBuffer\Integration;

use AgenticAi\Ch06\ExperienceBuffer\Experience;
use AgenticAi\Ch06\ExperienceBuffer\ExperienceBuffer;
use AgenticAi\Ch06\ExperienceBuffer\NativeRandomizer;
use AgenticAi\Tests\Ch06\ExperienceBuffer\Support\TempDir;
use PHPUnit\Framework\TestCase;

// See ExperienceBufferTest for why the helpers are required rather than autoloaded.
require_once __DIR__ . '/../Support/TempDir.php';

/**
 * The persistence format itself.
 *
 * This is a cross-language contract — a `buffer.json` written here must be
 * readable by the TypeScript and Python versions and vice versa — so it is
 * asserted rather than assumed. Corruption handling and sampling edges live in
 * BufferRecoveryTest.
 */
final class BufferPersistenceTest extends TestCase
{
    private TempDir $temp;

    protected function setUp(): void
    {
        $this->temp = new TempDir('ch06-persist-');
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

    public function testTheFileHoldsOneSlotPerCapacityWithNullHoles(): void
    {
        $path = $this->temp->file();
        $buffer = new ExperienceBuffer(3, $path, new NativeRandomizer(1));
        $buffer->add(self::record());

        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($decoded);
        self::assertCount(3, $decoded);
        self::assertIsArray($decoded[0]);
        self::assertNull($decoded[1]);
        self::assertNull($decoded[2]);
    }

    public function testTheFileUsesTwoSpaceIndentationLikeJsonStringify(): void
    {
        $path = $this->temp->file();
        (new ExperienceBuffer(1, $path, new NativeRandomizer(1)))->add(self::record());

        // `JSON.stringify(items, null, 2)`; PHP's JSON_PRETTY_PRINT would give four.
        self::assertStringContainsString("[\n  {\n    \"id\": \"exp-1\"", (string) file_get_contents($path));
    }

    public function testAReloadedBufferPreservesSlotPositionsAndPriorities(): void
    {
        $path = $this->temp->file();
        $buffer = new ExperienceBuffer(4, $path, new NativeRandomizer(1));
        $buffer->add(self::record(['id' => 'a', 'priority' => 0.25]));
        $buffer->add(self::record(['id' => 'b', 'priority' => 0.75]));

        $reloaded = new ExperienceBuffer(4, $path, new NativeRandomizer(1));

        self::assertSame(2, $reloaded->size());
        self::assertSame(['a', 'b'], array_map(static fn (Experience $e): string => $e->id, $reloaded->list()));
        self::assertSame(0.75, $reloaded->list()[1]->priority);
    }

    public function testASmallerCapacityIgnoresSlotsBeyondItsSize(): void
    {
        $path = $this->temp->file();
        $wide = new ExperienceBuffer(4, $path, new NativeRandomizer(1));
        $wide->add(self::record(['id' => 'a']));
        $wide->add(self::record(['id' => 'b']));
        $wide->add(self::record(['id' => 'c']));

        $narrow = new ExperienceBuffer(2, $path, new NativeRandomizer(1));

        self::assertSame(['a', 'b'], array_map(static fn (Experience $e): string => $e->id, $narrow->list()));
    }
}
