<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * The single seam between every archetype and the model. Keeping it this thin
 * is what makes offline determinism trivial: `MockLlm` is a plain ordered
 * queue of canned strings.
 *
 * Structured outputs are JSON-in-text, parsed and validated by hand-written
 * validators at the boundary (see `Agent::ask()`), not native tool-calling —
 * one less API surface, and the mock stays a string queue.
 */
interface Llm
{
    public function complete(LlmRequest $request): LlmResponse;

    public function isLive(): bool;
}
