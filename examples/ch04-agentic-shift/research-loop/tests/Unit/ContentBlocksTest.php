<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Unit;

use AgenticAi\Ch04\ResearchLoop\Anthropic\ContentBlocks;
use AgenticAi\Ch04\ResearchLoop\Exception\MalformedResponseException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The narrowing boundary. The TypeScript original has no equivalent — the SDK
 * hands it typed blocks — so these cases are PHP-specific and exist because
 * PHPStan level 9 forbids letting a `mixed` reach the loop.
 */
final class ContentBlocksTest extends TestCase
{
    public function testItJoinsEveryTextBlock(): void
    {
        $blocks = new ContentBlocks([
            ['type' => 'text', 'text' => 'first'],
            ['type' => 'text', 'text' => 'second'],
        ]);

        self::assertSame("first\nsecond", $blocks->text());
    }

    public function testItIgnoresNonTextBlocksWhenReadingTheAnswer(): void
    {
        $blocks = new ContentBlocks([
            ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'web_search', 'input' => ['query' => 'abc']],
            ['type' => 'text', 'text' => 'the answer'],
        ]);

        self::assertSame('the answer', $blocks->text());
    }

    public function testItReturnsAnEmptyStringWhenThereIsNoText(): void
    {
        self::assertSame('', (new ContentBlocks([]))->text());
    }

    public function testItTypesEveryToolUseBlock(): void
    {
        $blocks = new ContentBlocks([
            ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'web_search', 'input' => ['query' => 'one']],
            ['type' => 'tool_use', 'id' => 'tu_2', 'name' => 'web_search', 'input' => ['query' => 'two']],
        ]);

        $uses = $blocks->toolUses();

        self::assertCount(2, $uses);
        self::assertSame('tu_2', $uses[1]->id);
        self::assertSame(['query' => 'two'], $uses[1]->input);
    }

    public function testItDetectsAPendingToolUse(): void
    {
        $blocks = new ContentBlocks([['type' => 'tool_use', 'id' => 'x', 'name' => 'web_search', 'input' => []]]);

        self::assertTrue($blocks->hasToolUse());
    }

    public function testItReportsNoToolUseForAPlainAnswer(): void
    {
        self::assertFalse((new ContentBlocks([['type' => 'text', 'text' => 'done']]))->hasToolUse());
    }

    public function testItKeepsBlocksVerbatimSoTheCheckpointStaysWireCompatible(): void
    {
        $raw = [['type' => 'text', 'text' => 'hello', 'citations' => null]];

        self::assertSame($raw, (new ContentBlocks($raw))->blocks);
    }

    #[DataProvider('provideMalformedContent')]
    public function testItRejectsMalformedContent(mixed $raw): void
    {
        $this->expectException(MalformedResponseException::class);

        (new ContentBlocks($raw))->toolUses();
    }

    /** @return iterable<string, array{mixed}> */
    public static function provideMalformedContent(): iterable
    {
        yield 'content is null' => [null];
        yield 'content is a string' => ['not blocks'];
        yield 'a block is a scalar' => [['nope']];
        yield 'tool_use without an id' => [[['type' => 'tool_use', 'name' => 'web_search', 'input' => []]]];
        yield 'tool_use without a name' => [[['type' => 'tool_use', 'id' => 'tu', 'input' => []]]];
        yield 'tool_use with scalar input' => [[['type' => 'tool_use', 'id' => 'tu', 'name' => 'w', 'input' => 7]]];
    }
}
