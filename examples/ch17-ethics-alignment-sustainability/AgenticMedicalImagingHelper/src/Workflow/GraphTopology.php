<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes\AggregateSeriesNode;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes\AnalyzeEvolutionNode;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes\AnalyzeImageNode;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes\FanOutImagesNode;

/**
 * The graph, as data.
 *
 * NeuronAI wires edges by reflecting on each node's `__invoke` signature, which
 * is concise to write and invisible to read. Chapter 17's argument is that a
 * system making decisions about people has to be inspectable, so the topology is
 * also stated here in plain arrays and asserted against the wiring in the tests
 * — if a node's signature changes, the two stop agreeing and the suite says so.
 *
 * The node names are the Python port's, so the three replicas describe the same
 * graph:
 *
 *     START ──▶ fan_out_images ──┬─▶ analyze_image (branch 1)
 *                                ├─▶ analyze_image (branch 2)   … one per image
 *                                └─▶ analyze_image (branch N)
 *                                          │  (all branches complete)
 *                                          ▼
 *                                   aggregate_series
 *                                          │
 *                                          ▼
 *                                   analyze_evolution ──▶ END
 */
final readonly class GraphTopology
{
    public const string START = 'START';
    public const string END = 'END';

    /**
     * Node name → the class that implements it.
     *
     * @var array<string, class-string>
     */
    public const array NODES = [
        'fan_out_images' => FanOutImagesNode::class,
        'analyze_image' => AnalyzeImageNode::class,
        'aggregate_series' => AggregateSeriesNode::class,
        'analyze_evolution' => AnalyzeEvolutionNode::class,
    ];

    /**
     * Directed edges, in traversal order. `analyze_image` is entered once per
     * image and left once, when every branch has completed — the fan-out and the
     * fan-in are the same pair of edges.
     *
     * @var list<array{from: string, to: string, kind: string}>
     */
    public const array EDGES = [
        ['from' => self::START, 'to' => 'fan_out_images', 'kind' => 'sequential'],
        ['from' => 'fan_out_images', 'to' => 'analyze_image', 'kind' => 'fan-out'],
        ['from' => 'analyze_image', 'to' => 'aggregate_series', 'kind' => 'fan-in'],
        ['from' => 'aggregate_series', 'to' => 'analyze_evolution', 'kind' => 'sequential'],
        ['from' => 'analyze_evolution', 'to' => self::END, 'kind' => 'sequential'],
    ];

    /** @return list<string> */
    public static function nodeNames(): array
    {
        return array_keys(self::NODES);
    }

    /** The same graph as a Mermaid diagram, for a README or a bug report. */
    public static function toMermaid(): string
    {
        $lines = ['graph TD'];
        foreach (self::EDGES as $edge) {
            $arrow = $edge['kind'] === 'sequential' ? '-->' : '-->|' . $edge['kind'] . '|';
            $lines[] = "    {$edge['from']} {$arrow} {$edge['to']}";
        }

        return implode("\n", $lines) . "\n";
    }
}
