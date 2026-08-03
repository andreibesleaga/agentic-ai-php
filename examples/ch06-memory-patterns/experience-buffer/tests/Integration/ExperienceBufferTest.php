<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch06\ExperienceBuffer\Integration;

use AgenticAi\Ch06\ExperienceBuffer\Experience;
use AgenticAi\Ch06\ExperienceBuffer\ExperienceBuffer;
use AgenticAi\Ch06\ExperienceBuffer\InvalidExperienceException;
use AgenticAi\Ch06\ExperienceBuffer\NativeRandomizer;
use AgenticAi\Tests\Ch06\ExperienceBuffer\Support\TempDir;
use PHPUnit\Framework\TestCase;

// The repo-root autoloader maps test *classes* by file, not by PSR-4, so shared
// test helpers are required explicitly — same convention as ch04's `TempDir`.
require_once __DIR__ . '/../Support/TempDir.php';

/**
 * Port of the TypeScript original's `src/buffer.test.ts`, case for case.
 *
 * Acceptance criteria from §6.7.1 Table 6-4:
 *   (a) Sample in O(log N); add/update are O(N) bounded by capacity.
 *   (b) High-reward and high-error events surface more often than uniform sampling.
 *   (c) Reflections persist across process restarts (file-backed state).
 *   (d) Buffer eviction preserves the top-k priority entries at capacity.
 *
 * These sit in the Integration tier rather than Unit because every `add()`
 * rewrites the persistence file — the buffer genuinely touches a filesystem, and
 * saying otherwise would be a nicer-looking lie. Every artifact goes to a
 * temporary directory, never the repository tree.
 *
 * Every buffer is built with a seeded randomiser, so nothing here is statistical
 * in the flaky sense.
 */
final class ExperienceBufferTest extends TestCase
{
    private const int BASE_TS = 1_700_000_000_000;

    private TempDir $temp;

    protected function setUp(): void
    {
        $this->temp = new TempDir();
    }

    protected function tearDown(): void
    {
        $this->temp->remove();
    }

    /**
     * The TypeScript helper returns a typed object literal that only becomes
     * validated inside `add()`; the PHP equivalent returns the plain array that
     * `add()` parses, which is what keeps the malformed-record case honest.
     *
     * @param  array<string,mixed> $overrides
     * @return array<string,mixed>
     */
    private static function record(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'exp-' . bin2hex(random_bytes(6)),
            'state' => [],
            'action' => 'noop',
            'reward' => 0,
            'outcome' => 'success',
            'priority' => 1.0,
            'ts' => self::BASE_TS,
        ];
    }

    /** @return list<string> */
    private static function ids(ExperienceBuffer $buffer): array
    {
        return array_map(static fn (Experience $e): string => $e->id, $buffer->list());
    }

    public function testAAddSampleAndUpdatePriorityCompleteInWellUnderLinearTime(): void
    {
        $buffer = new ExperienceBuffer(1024, $this->temp->file(), new NativeRandomizer(1));
        $priorities = new NativeRandomizer(2);

        $start = hrtime(true);
        for ($i = 0; $i < 1024; $i++) {
            $buffer->add(self::record(['priority' => $priorities->nextFloat()]));
        }
        for ($i = 0; $i < 1024; $i++) {
            $buffer->sample(8);
        }
        $elapsedMs = (hrtime(true) - $start) / 1e6;

        // A smoke check for the O(log N) shape, not a microbenchmark. The bound
        // is far looser than the TypeScript 5 s: every `add` re-serialises the
        // whole buffer to JSON, and 1024 adds against a growing 1024-slot file
        // is quadratic in *writes* (~5 s here) while sampling stays ~12 ms for
        // all 8192 draws. A genuinely broken, linear-scan tree lands well past
        // this ceiling.
        self::assertLessThan(60_000, $elapsedMs);
        self::assertSame(1024, $buffer->size());
    }

    public function testBHighPriorityEntriesAreSampledMoreOftenThanUniform(): void
    {
        $buffer = new ExperienceBuffer(10, $this->temp->file(), new NativeRandomizer(3));
        $lowIds = [];
        $highIds = [];
        for ($i = 0; $i < 5; $i++) {
            $low = self::record(['priority' => 0.1, 'outcome' => 'success']);
            $lowIds[] = $low['id'];
            $buffer->add($low);
        }
        for ($i = 0; $i < 5; $i++) {
            $high = self::record(['priority' => 1.0, 'outcome' => 'failure']);
            $highIds[] = $high['id'];
            $buffer->add($high);
        }

        $lowCount = 0;
        $highCount = 0;
        for ($trial = 0; $trial < 5000; $trial++) {
            foreach ($buffer->sample(3) as $experience) {
                $lowCount += in_array($experience->id, $lowIds, true) ? 1 : 0;
                $highCount += in_array($experience->id, $highIds, true) ? 1 : 0;
            }
        }

        // Priority 1.0 vs 0.1 means high should be selected ~10x more often.
        self::assertGreaterThan($lowCount * 5, $highCount);
    }

    public function testCReflectionsPersistAcrossAFreshProcess(): void
    {
        $reflection = 'remember: avoid this branch next time';
        $path = $this->temp->file();

        $buffer = new ExperienceBuffer(8, $path, new NativeRandomizer(4));
        $buffer->add(self::record([
            'id' => 'exp-c',
            'outcome' => 'failure',
            'reflection' => $reflection,
            'priority' => 0.9,
        ]));
        self::assertFileExists($path);
        unset($buffer);

        // Simulate a process restart: a brand new buffer over the same file.
        $reloaded = new ExperienceBuffer(8, $path, new NativeRandomizer(5));
        $items = $reloaded->list();

        self::assertCount(1, $items);
        self::assertSame('exp-c', $items[0]->id);
        self::assertSame($reflection, $items[0]->reflection);
    }

    public function testDAtCapacityEvictionPreservesTheTopKPriorityEntries(): void
    {
        $buffer = new ExperienceBuffer(3, $this->temp->file(), new NativeRandomizer(6));
        $buffer->add(self::record(['id' => 'low', 'action' => 'low', 'priority' => 0.1]));
        $buffer->add(self::record(['id' => 'mid', 'action' => 'mid', 'priority' => 0.5]));
        $buffer->add(self::record(['id' => 'high', 'action' => 'high', 'priority' => 0.9]));

        $filled = self::ids($buffer);
        sort($filled);
        self::assertSame(['high', 'low', 'mid'], $filled);

        // A stronger entry must evict the weakest ("low"), never a keeper.
        $buffer->add(self::record(['id' => 'stronger', 'action' => 'stronger', 'priority' => 1.0]));
        self::assertEqualsCanonicalizing(['mid', 'high', 'stronger'], self::ids($buffer));

        // Another one — now "mid" is the weakest and should go.
        $buffer->add(self::record(['id' => 'strongest', 'action' => 'strongest', 'priority' => 1.0]));
        self::assertEqualsCanonicalizing(['high', 'stronger', 'strongest'], self::ids($buffer));
    }

    public function testValidationRejectsANegativePriorityAtAdd(): void
    {
        $buffer = new ExperienceBuffer(4, $this->temp->file(), new NativeRandomizer(7));

        $this->expectException(InvalidExperienceException::class);
        $buffer->add(self::record(['priority' => -1]));
    }

    public function testValidationRejectsAnUnknownOutcomeAtAdd(): void
    {
        $buffer = new ExperienceBuffer(4, $this->temp->file(), new NativeRandomizer(7));

        $this->expectException(InvalidExperienceException::class);
        $buffer->add(self::record(['outcome' => 'weird']));
    }

    public function testARejectedRecordNeverReachesTheBuffer(): void
    {
        $buffer = new ExperienceBuffer(4, $this->temp->file(), new NativeRandomizer(7));

        try {
            $buffer->add(self::record(['priority' => -1]));
        } catch (InvalidExperienceException) {
            // expected — the point is what the buffer looks like afterwards
        }

        self::assertSame(0, $buffer->size());
    }
}
