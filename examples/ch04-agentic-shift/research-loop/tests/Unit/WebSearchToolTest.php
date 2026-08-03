<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Unit;

use AgenticAi\Ch04\ResearchLoop\Exception\InvalidToolInputException;
use AgenticAi\Ch04\ResearchLoop\WebSearchInput;
use AgenticAi\Ch04\ResearchLoop\WebSearchTool;
use PHPUnit\Framework\TestCase;

/**
 * Port of the `WEB_SEARCH_TOOL` and `webSearch` blocks in `tests/tools.test.ts`.
 * The tool is constructed with zero simulated latency so the suite never sleeps.
 */
final class WebSearchToolTest extends TestCase
{
    private WebSearchTool $tool;

    protected function setUp(): void
    {
        $this->tool = new WebSearchTool(latencyMicroseconds: 0);
    }

    public function testTheDefinitionCarriesTheToolName(): void
    {
        self::assertSame('web_search', $this->tool->definition()['name']);
    }

    public function testTheDefinitionCarriesANonEmptyDescription(): void
    {
        $description = $this->tool->definition()['description'];

        self::assertIsString($description);
        self::assertNotSame('', $description);
    }

    public function testTheInputSchemaIsAnObject(): void
    {
        self::assertSame('object', $this->tool->definition()['input_schema']['type']);
    }

    public function testTheInputSchemaRequiresQuery(): void
    {
        self::assertContains('query', $this->tool->definition()['input_schema']['required']);
    }

    public function testTheInputSchemaTypesQueryAsAString(): void
    {
        self::assertSame('string', $this->tool->definition()['input_schema']['properties']['query']['type']);
    }

    public function testItValidatesRawModelArgumentsIntoATypedInput(): void
    {
        self::assertEquals(new WebSearchInput('EU AI Act'), $this->tool->validate(['query' => 'EU AI Act']));
    }

    public function testItRejectsAToolCallWithNoQueryField(): void
    {
        $this->expectException(InvalidToolInputException::class);

        $this->tool->validate([]);
    }

    public function testItRejectsANonStringQuery(): void
    {
        $this->expectException(InvalidToolInputException::class);

        $this->tool->validate(['query' => 42]);
    }

    public function testItIgnoresUnknownKeysTheWayZodStripsThem(): void
    {
        self::assertSame('hello there', $this->tool->validate(['query' => 'hello there', 'extra' => true])->query);
    }

    public function testItReturnsANonEmptyResultContainingTheQuery(): void
    {
        $result = $this->tool->search(new WebSearchInput('ReAct prompting'));

        self::assertStringContainsString('ReAct prompting', $result);
    }

    public function testItReturnsAUrlInTheResult(): void
    {
        self::assertMatchesRegularExpression('#https?://#', $this->tool->search(new WebSearchInput('actor model')));
    }

    public function testItReturnsDistinctResultsForDistinctQueries(): void
    {
        self::assertNotSame(
            $this->tool->search(new WebSearchInput('query one here')),
            $this->tool->search(new WebSearchInput('query two here')),
        );
    }
}
