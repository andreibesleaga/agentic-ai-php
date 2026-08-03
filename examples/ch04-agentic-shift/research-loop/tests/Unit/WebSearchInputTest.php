<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Unit;

use AgenticAi\Ch04\ResearchLoop\Exception\InvalidToolInputException;
use AgenticAi\Ch04\ResearchLoop\WebSearchInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The ACI boundary as a type — port of the `WebSearchInput schema` block in
 * `tests/tools.test.ts`.
 */
final class WebSearchInputTest extends TestCase
{
    public function testItAcceptsAValidQueryOfThreeOrMoreCharacters(): void
    {
        self::assertSame('EU AI Act', (new WebSearchInput('EU AI Act'))->query);
    }

    public function testItAcceptsTheMinimumLengthQuery(): void
    {
        self::assertSame('abc', (new WebSearchInput('abc'))->query);
    }

    public function testItRejectsAQueryShorterThanThreeCharacters(): void
    {
        $this->expectException(InvalidToolInputException::class);
        $this->expectExceptionMessageMatches('/at least 3 characters/');

        new WebSearchInput('ab');
    }

    public function testItRejectsAnEmptyQuery(): void
    {
        $this->expectException(InvalidToolInputException::class);

        new WebSearchInput('');
    }

    #[DataProvider('provideTooShortQueries')]
    public function testItRejectsEveryQueryBelowTheMinimumLength(string $query): void
    {
        $this->expectException(InvalidToolInputException::class);

        new WebSearchInput($query);
    }

    public function testItCountsCharactersNotBytes(): void
    {
        // Three multibyte characters are three characters, not nine bytes.
        self::assertSame('日本語', (new WebSearchInput('日本語'))->query);
    }

    public function testTheMinimumLengthMatchesTheTypeScriptSchema(): void
    {
        self::assertSame(3, WebSearchInput::MIN_QUERY_LENGTH);
    }

    /** @return iterable<string, array{string}> */
    public static function provideTooShortQueries(): iterable
    {
        yield 'empty' => [''];
        yield 'one character' => ['a'];
        yield 'two characters' => ['ab'];
        yield 'two multibyte characters' => ['日本'];
    }
}
