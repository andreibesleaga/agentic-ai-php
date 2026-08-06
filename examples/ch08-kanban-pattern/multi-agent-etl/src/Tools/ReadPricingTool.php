<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Tools;

use AgenticAi\Ch08\MultiAgentEtl\EtlException;

use function file_get_contents;
use function is_readable;

use NeuronAI\Tools\Tool;

/**
 * Extraction Beta's tool: the historical approved pricing table, as CSV.
 *
 * The TypeScript original scrapes `samples/historical_pricing.xlsx` with
 * `@kaibanjs/tools`' `Firecrawl`, which needs a Firecrawl API key and a public
 * URL. This port reads `samples/historical_pricing.csv` — the same three rows
 * plus one decoy vendor — off the local disk, so the pipeline has no paid
 * dependency and no network dependency.
 */
final class ReadPricingTool extends Tool
{
    private const string NAME = 'read_pricing_records';

    public function __construct(private readonly string $path)
    {
        parent::__construct(
            name: self::NAME,
            description: 'Read the historical approved vendor pricing records as CSV.',
        );
    }

    public function __invoke(): string
    {
        if (!is_readable($this->path)) {
            throw new EtlException("Pricing fixture is not readable: {$this->path}");
        }

        $contents = file_get_contents($this->path);
        if ($contents === false) {
            throw new EtlException("Could not read the pricing fixture: {$this->path}");
        }

        return $contents;
    }
}
