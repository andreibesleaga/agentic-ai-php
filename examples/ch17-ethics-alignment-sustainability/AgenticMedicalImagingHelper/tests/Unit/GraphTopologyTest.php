<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Unit;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\ClinicalContextReader;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\GraphTopology;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\MedicalImagingAgent;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FakeGeminiClient;
use PHPUnit\Framework\TestCase;

/**
 * The graph is meant to be inspectable, so its description is data — and this is
 * the test that keeps the description honest.
 *
 * NeuronAI derives the real edges by reflecting on each node's `__invoke`
 * signature. {@see GraphTopology} states them in plain arrays. If the two ever
 * disagree, the published diagram is lying about the system, which is precisely
 * the failure Chapter 17 is about.
 *
 * @SuppressWarnings("PHPMD.UnusedFormalParameter") — the anonymous context
 * reader below always returns null; the signature is what satisfies the port.
 */
final class GraphTopologyTest extends TestCase
{
    private function agent(): MedicalImagingAgent
    {
        $contexts = new class () implements ClinicalContextReader {
            public function read(?string $path): ?string
            {
                return null;
            }
        };

        return new MedicalImagingAgent(new FakeGeminiClient(), $contexts);
    }

    public function testTheNodeNamesMatchTheOtherTwoPorts(): void
    {
        self::assertSame(
            ['fan_out_images', 'analyze_image', 'aggregate_series', 'analyze_evolution'],
            GraphTopology::nodeNames(),
        );
    }

    public function testTheDeclaredNodesAreExactlyTheNodesTheWorkflowRegisters(): void
    {
        $registered = array_map(static fn (object $node): string => $node::class, $this->agent()->nodes());

        self::assertSame(array_values(GraphTopology::NODES), $registered);
    }

    public function testEveryEdgeReferencesADeclaredNodeOrATerminal(): void
    {
        $known = [...GraphTopology::nodeNames(), GraphTopology::START, GraphTopology::END];

        foreach (GraphTopology::EDGES as $edge) {
            self::assertContains($edge['from'], $known, "unknown edge source {$edge['from']}");
            self::assertContains($edge['to'], $known, "unknown edge target {$edge['to']}");
        }
    }

    public function testTheGraphRunsStartToEndWithoutABreak(): void
    {
        $chain = array_map(
            static fn (array $edge): string => $edge['from'] . '->' . $edge['to'],
            GraphTopology::EDGES,
        );

        self::assertSame([
            'START->fan_out_images',
            'fan_out_images->analyze_image',
            'analyze_image->aggregate_series',
            'aggregate_series->analyze_evolution',
            'analyze_evolution->END',
        ], $chain);
    }

    public function testExactlyOneEdgeFansOutAndExactlyOneFansIn(): void
    {
        $kinds = array_count_values(array_column(GraphTopology::EDGES, 'kind'));

        self::assertSame(1, $kinds['fan-out']);
        self::assertSame(1, $kinds['fan-in']);
    }

    public function testTheMermaidExportShowsTheFanOutAndFanIn(): void
    {
        $mermaid = GraphTopology::toMermaid();

        self::assertStringStartsWith("graph TD\n", $mermaid);
        self::assertStringContainsString('fan_out_images -->|fan-out| analyze_image', $mermaid);
        self::assertStringContainsString('analyze_image -->|fan-in| aggregate_series', $mermaid);
        self::assertStringContainsString('START --> fan_out_images', $mermaid);
        self::assertStringContainsString('analyze_evolution --> END', $mermaid);
    }

    public function testEveryDeclaredNodeClassExists(): void
    {
        foreach (GraphTopology::NODES as $name => $class) {
            self::assertTrue(class_exists($class), "{$name} names a missing class");
        }
    }
}
