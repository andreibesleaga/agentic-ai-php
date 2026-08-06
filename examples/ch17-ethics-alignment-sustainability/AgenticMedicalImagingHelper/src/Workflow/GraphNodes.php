<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Application\AggregateSeries;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Application\AnalyzeEvolution;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Application\AnalyzeImage;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\ClinicalContextReader;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\GeminiClient;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes\AggregateSeriesNode;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes\AnalyzeEvolutionNode;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes\AnalyzeImageNode;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow\Nodes\FanOutImagesNode;
use NeuronAI\Workflow\NodeInterface;

/**
 * Wraps each use case in the node that declares its edge.
 *
 * A node in NeuronAI exists to *declare an edge* — the framework reads the
 * `__invoke` signature and wires the graph from it — so the nodes are thin and
 * the interesting code stays in `Application/`. Building them in one place keeps
 * that mapping visible, and keeps {@see MedicalImagingAgent} down to "seed the
 * state, run, read the state back".
 */
final readonly class GraphNodes
{
    public function __construct(
        private GeminiClient $client,
        private ClinicalContextReader $contexts,
    ) {
    }

    /**
     * In the order {@see GraphTopology::NODES} lists them.
     *
     * @return list<NodeInterface>
     */
    public function all(): array
    {
        return [
            new FanOutImagesNode(),
            new AnalyzeImageNode(new AnalyzeImage($this->client)),
            new AggregateSeriesNode(new AggregateSeries($this->client, $this->contexts)),
            new AnalyzeEvolutionNode(new AnalyzeEvolution($this->client)),
        ];
    }
}
