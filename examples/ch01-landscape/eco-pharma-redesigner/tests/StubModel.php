<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner;

use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GenerateRequest;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\StructuredModel;
use AgenticAi\Ch01\EcoPharmaRedesigner\Schema;

/**
 * A stub model that records what each agent asked for and returns whatever the
 * test queued — the PHP twin of the TypeScript original's
 * `mock.module('ai', ...)`, but injected rather than monkey-patched.
 */
final class StubModel implements StructuredModel
{
    /** @var list<GenerateRequest> */
    private array $requests = [];

    /** @param array<string, array<string, mixed>> $bySchema keyed by Schema::value */
    public function __construct(private readonly array $bySchema, private readonly bool $live = false)
    {
    }

    public function isLive(): bool
    {
        return $this->live;
    }

    public function generate(GenerateRequest $request): array
    {
        $this->requests[] = $request;

        return $this->bySchema[$request->schema->value] ?? [];
    }

    /** @return list<GenerateRequest> */
    public function requests(): array
    {
        return $this->requests;
    }

    public function promptFor(Schema $schema): string
    {
        foreach ($this->requests as $request) {
            if ($request->schema === $schema) {
                return $request->prompt;
            }
        }

        return '';
    }
}
