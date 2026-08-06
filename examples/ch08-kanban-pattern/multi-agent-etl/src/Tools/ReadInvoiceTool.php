<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Tools;

use AgenticAi\Ch08\MultiAgentEtl\EtlException;

use function file_get_contents;
use function is_readable;

use NeuronAI\Tools\Tool;

/**
 * Extraction Alpha's tool: the invoice, as text.
 *
 * The TypeScript original hands its agent `@kaibanjs/tools`' `PdfSearch`, which
 * fetches `samples/batch_001.pdf` over HTTP and embeds it for semantic search.
 * This port reads `samples/invoice.txt` — the same invoice, already extracted —
 * off the local disk. No network, no PDF parser, no embedding model: the chapter
 * is about the board, and a fixture keeps the demo runnable with no keys at all.
 *
 * It takes no parameters, exactly like the TypeScript tool, whose file path is
 * fixed at construction time.
 */
final class ReadInvoiceTool extends Tool
{
    private const string NAME = 'read_invoice';

    public function __construct(private readonly string $path)
    {
        parent::__construct(
            name: self::NAME,
            description: 'Read the full text of the invoice document awaiting extraction.',
        );
    }

    public function __invoke(): string
    {
        if (!is_readable($this->path)) {
            throw new EtlException("Invoice fixture is not readable: {$this->path}");
        }

        $contents = file_get_contents($this->path);
        if ($contents === false) {
            throw new EtlException("Could not read the invoice fixture: {$this->path}");
        }

        return $contents;
    }
}
