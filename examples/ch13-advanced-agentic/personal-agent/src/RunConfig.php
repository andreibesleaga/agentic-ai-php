<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use AgenticAi\Ch13\PersonalAgent\Llm\LlmProfile;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmTool;

/**
 * Everything that *shapes* a run rather than performs one: which model under
 * what instructions offering which tools, the three caps, and the clock those
 * caps are measured against. The manuscript §13.10.5 calls this `runConfig`.
 *
 * The two literals below are the load-bearing ones. They are the TypeScript
 * original's, character for character, because they are printed in the book —
 * and because a system prompt is a security control here, not a stylistic
 * choice: it tells the model the directory is the whole world, which is the
 * half of the boundary that lives in language rather than in code.
 */
final readonly class RunConfig
{
    public const string SYSTEM_PROMPT =
        'You are a helpful local personal assistant. The user grants you read-only ' .
        'access to a single sandboxed directory through the `read_text_file` tool. ' .
        'Refuse to discuss anything outside that directory. Quote file contents ' .
        'verbatim when the user asks for them, and cite the file path you read.';

    public function __construct(
        public LlmProfile $profile,
        public BudgetOptions $budget = new BudgetOptions(),
        public MillisecondClock $clock = new MonotonicClock(),
    ) {
    }

    /** The standard wiring: the §13.10 prompt, the one read tool, the given model. */
    public static function forModel(
        string $model,
        BudgetOptions $budget = new BudgetOptions(),
        MillisecondClock $clock = new MonotonicClock(),
    ): self {
        return new self(
            new LlmProfile($model, self::SYSTEM_PROMPT, [self::readTextFileTool()]),
            $budget,
            $clock,
        );
    }

    /**
     * The single tool the model is offered.
     *
     * The MCP server next door publishes three — read, list and write — and the
     * agent is handed exactly one of them. That is not an oversight: the server
     * is a general capability with a boundary, and this is the *policy* about
     * how much of it this particular agent gets. Widening the policy is one
     * entry in this array; widening the boundary would be a code change in
     * {@see Sandbox}, which is where it should be hard.
     */
    public static function readTextFileTool(): LlmTool
    {
        return new LlmTool(
            name: FsCapabilities::READ_TOOL,
            description: "Read a UTF-8 text file inside the agent's allowed directory. Paths " .
                'outside the allowed directory will be rejected by the sandbox.',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'path' => [
                        'type' => 'string',
                        'description' => "Path relative to the allowed directory (e.g. 'notes.md' or 'subdir/file.txt').",
                    ],
                ],
                'required' => ['path'],
            ],
        );
    }

    /** A fresh budget for one run, wound to this config's caps and clock. */
    public function newBudget(): Budget
    {
        return new Budget($this->clock, $this->budget);
    }
}
