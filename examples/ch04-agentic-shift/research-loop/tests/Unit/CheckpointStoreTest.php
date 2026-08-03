<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Unit;

use AgenticAi\Ch04\ResearchLoop\Anthropic\ContentBlocks;
use AgenticAi\Ch04\ResearchLoop\Checkpoint;
use AgenticAi\Ch04\ResearchLoop\CheckpointStore;
use AgenticAi\Ch04\ResearchLoop\Exception\MalformedCheckpointException;
use AgenticAi\Tests\Ch04\ResearchLoop\TempDir;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../TempDir.php';

/**
 * Port of `tests/checkpoint.test.ts`, plus the malformed-file cases the
 * TypeScript version does not need (it trusts `JSON.parse`; PHPStan level 9
 * does not).
 */
final class CheckpointStoreTest extends TestCase
{
    private TempDir $temp;

    private string $dir;

    private CheckpointStore $store;

    protected function setUp(): void
    {
        $this->temp = new TempDir();
        $this->dir = $this->temp->make(static::class . $this->name());
        $this->store = new CheckpointStore($this->dir);
    }

    protected function tearDown(): void
    {
        $this->temp->remove($this->dir);
    }

    public function testItReturnsAFreshCheckpointForAnUnknownThread(): void
    {
        $checkpoint = $this->store->load('new-thread');

        self::assertSame('new-thread', $checkpoint->threadId);
        self::assertSame([], $checkpoint->messages());
        self::assertSame(0, $checkpoint->iter());
    }

    public function testItReturnsThePersistedCheckpointWhenAFileExists(): void
    {
        $saved = new Checkpoint('existing', [['role' => 'user', 'content' => 'hello']], 3);
        $this->store->save($saved);

        self::assertSame($saved->toArray(), $this->store->load('existing')->toArray());
    }

    public function testItRoundTripsAMultiEntryTranscriptIntact(): void
    {
        $checkpoint = new Checkpoint('roundtrip', [
            ['role' => 'user', 'content' => 'q1'],
            ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => 'a1']]],
            ['role' => 'user', 'content' => 'q2'],
        ], 2);
        $this->store->save($checkpoint);

        self::assertSame($checkpoint->toArray(), $this->store->load('roundtrip')->toArray());
    }

    public function testItKeysFilesByThreadId(): void
    {
        $this->store->save(new Checkpoint('alpha', [], 1));
        $this->store->save(new Checkpoint('beta', [], 9));

        self::assertSame(1, $this->store->load('alpha')->iter());
        self::assertSame(9, $this->store->load('beta')->iter());
    }

    public function testItWritesValidJsonToDisk(): void
    {
        $checkpoint = new Checkpoint('disk-test');
        $this->store->save($checkpoint);

        $raw = file_get_contents($this->dir . DIRECTORY_SEPARATOR . 'disk-test.json');

        self::assertIsString($raw);
        self::assertSame($checkpoint->toArray(), json_decode($raw, true, 512, JSON_THROW_ON_ERROR));
    }

    public function testItOverwritesAnExistingCheckpointWithUpdatedState(): void
    {
        $this->store->save(new Checkpoint('overwrite-me'));
        $this->store->save(new Checkpoint('overwrite-me', [['role' => 'user', 'content' => 'x']], 1));

        $reloaded = $this->store->load('overwrite-me');

        self::assertSame(1, $reloaded->iter());
        self::assertCount(1, $reloaded->messages());
    }

    public function testItCreatesTheCheckpointDirectoryIfItDoesNotExist(): void
    {
        $nested = new CheckpointStore($this->dir . '/deep/nested');
        $nested->save(new Checkpoint('mkdir-test'));

        self::assertSame(0, $nested->load('mkdir-test')->iter());
    }

    #[DataProvider('provideIterations')]
    public function testItStoresIterFaithfullyAcrossASaveLoadCycle(int $iter): void
    {
        $this->store->save(new Checkpoint("iter-{$iter}", [], $iter));

        self::assertSame($iter, $this->store->load("iter-{$iter}")->iter());
    }

    public function testItRejectsAFileThatIsNotValidJson(): void
    {
        file_put_contents($this->dir . '/broken.json', '{not json');

        $this->expectException(MalformedCheckpointException::class);
        $this->store->load('broken');
    }

    public function testItRejectsAMessageWithoutARole(): void
    {
        file_put_contents($this->dir . '/bad.json', '{"threadId":"bad","messages":[{"content":"x"}],"iter":0}');

        $this->expectException(MalformedCheckpointException::class);
        $this->store->load('bad');
    }

    public function testItReportsACachedAnswerOnlyWhenTheLastTurnIsTerminal(): void
    {
        $done = new Checkpoint('done');
        $done->appendUserGoal('Question');
        $done->appendAssistant(new ContentBlocks([['type' => 'text', 'text' => 'Cached answer text.']]));
        $this->store->save($done);

        self::assertSame('Cached answer text.', $this->store->load('done')->cachedAnswer());
    }

    /** @return iterable<string, array{int}> */
    public static function provideIterations(): iterable
    {
        yield 'fresh' => [0];
        yield 'one super-step' => [1];
        yield 'mid-session' => [5];
        yield 'at the ceiling' => [6];
    }
}
