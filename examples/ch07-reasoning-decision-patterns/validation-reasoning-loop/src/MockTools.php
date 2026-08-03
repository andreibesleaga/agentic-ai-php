<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The demo toolset. Each tool is a deterministic one-liner, so the loop can
 * show a complete execute → reflect cycle without any external service.
 *
 * `boom` exists purely to exercise the error-capture path, and an unknown tool
 * name is treated the same way — both are the kind of failure §7.11's fifth
 * primitive is there to remember.
 */
final readonly class MockTools implements ToolDispatcher
{
    /**
     * Tools a plan MUST call to clear gate 3. The TypeScript original's
     * `REQUIRED_TOOLS` (`as const`), used identically at every call site.
     *
     * @var list<string>
     */
    public const array REQUIRED_TOOLS = ['search', 'validate-evidence'];

    public function dispatch(Step $step): mixed
    {
        return match ($step->tool) {
            'search' => [
                'tool' => 'search',
                'query' => $this->argAsString($step, 'query', ''),
                'hits' => ['doc-A', 'doc-B'],
            ],
            'validate-evidence' => [
                'tool' => 'validate-evidence',
                'ok' => true,
                'citations' => $step->evidence,
            ],
            'draft' => [
                'tool' => 'draft',
                'topic' => $this->argAsString($step, 'topic', 'untitled'),
                'words' => 120,
            ],
            'execute' => [
                'tool' => 'execute',
                'target' => $this->argAsString($step, 'target', ''),
                'status' => 'applied',
            ],
            // For testing the error-capture path.
            'boom' => throw new ToolFailureException('intentional failure'),
            default => throw new ToolFailureException("unknown tool: {$step->tool}"),
        };
    }

    private function argAsString(Step $step, string $name, string $default): string
    {
        $value = $step->args[$name] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }
}
