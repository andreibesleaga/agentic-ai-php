<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use AgenticAi\Ch13\PersonalAgent\Llm\ToolResultBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\ToolUseBlock;

/**
 * §13.10.1 (b): **every `tool_use` produces a `tool_result`**, whatever happens.
 *
 * That invariant is why a sandbox refusal is safe. The refusal comes back as an
 * ordinary turn carrying `isError` and the reason — text the model can read and
 * apologise for — and never as file bytes and never as an exception that ends
 * the session. Leave one `tool_use` unanswered and the next Messages API call
 * is rejected outright, so this is a protocol requirement as well as a design
 * one.
 */
final readonly class ToolDispatcher
{
    public const string UNKNOWN_TOOL_PREFIX = 'Unknown tool: ';

    public const string REJECTED_PREFIX = 'Sandbox rejected read: ';

    public function __construct(private FileReader $files)
    {
    }

    /**
     * @param list<ToolUseBlock> $toolUses
     *
     * @return list<ToolResultBlock>
     */
    public function dispatch(array $toolUses, Telemetry $telemetry): array
    {
        return array_map(fn (ToolUseBlock $use): ToolResultBlock => $this->one($use, $telemetry), $toolUses);
    }

    private function one(ToolUseBlock $use, Telemetry $telemetry): ToolResultBlock
    {
        if ($use->name !== FsCapabilities::READ_TOOL) {
            return new ToolResultBlock($use->id, self::UNKNOWN_TOOL_PREFIX . $use->name, isError: true);
        }

        $path = $use->stringArgument('path');

        try {
            $text = $telemetry->span(
                'tool.' . FsCapabilities::READ_TOOL,
                ['path' => $path],
                fn (): string => $this->files->readTextFile($path),
            );
        } catch (\Throwable $failure) {
            // Broad on purpose, and not a swallow: the failure is recorded on
            // the span above, then handed to the model as data. A tool that can
            // kill the run by throwing is a tool the model cannot recover from,
            // and "the path was refused" is precisely what it needs to hear.
            return new ToolResultBlock($use->id, self::REJECTED_PREFIX . $failure->getMessage(), isError: true);
        }

        return new ToolResultBlock($use->id, $text);
    }
}
