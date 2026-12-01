<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use AgenticAi\Ch13\PersonalAgent\Exception\PersonalAgentError;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Mcp\Server\Exception\ToolCallException;

/**
 * The filesystem MCP server's three tools — and the reason this example ships
 * its own server rather than depending on a published one: the sandbox rule the
 * chapter is teaching lives here, in one screen, and is unit-tested.
 *
 * **The PHP signature is the contract.** `mcp/sdk` reflects these methods,
 * folds the parameter types and the `#[Schema]` attributes into JSON Schema,
 * publishes that in `tools/list`, and validates every `tools/call` against it
 * before a body below ever runs — the counterpart of the TypeScript original's
 * Zod shapes and of the Python port's `Annotated` parameters.
 *
 * Two rules the transport imposes, both visible below:
 *
 *   1. diagnostics go to STDERR ({@see Diagnostics}) — STDOUT is JSON-RPC only;
 *   2. failures come back **in-band** as `isError: true`, which in this SDK
 *      means throwing {@see ToolCallException} specifically. Any other
 *      exception escapes as a protocol-level error the model never sees, and a
 *      model that cannot read the refusal cannot apologise for it.
 *
 * A refusal therefore reaches the model as text, never as bytes and never as a
 * crash. That is the whole security posture in one sentence.
 */
final readonly class FsCapabilities
{
    public const string READ_TOOL = 'read_text_file';

    public const string LIST_TOOL = 'list_directory';

    public const string WRITE_TOOL = 'write_text_file';

    /** The workspace root itself, the default argument of `list_directory`. */
    public const string CURRENT_DIRECTORY = '.';

    public function __construct(
        private Sandbox $sandbox,
        private Diagnostics $diagnostics,
    ) {
    }

    /**
     * @throws ToolCallException when the path escapes the sandbox or is not a readable file
     */
    #[McpTool(
        name: self::READ_TOOL,
        description: "Read a UTF-8 text file inside the agent's allowed directory. Paths outside the allowed directory will be rejected by the sandbox.",
    )]
    public function readTextFile(
        #[Schema(minLength: 1, description: "Path relative to the allowed directory (e.g. 'notes.md' or 'subdir/file.txt').")]
        string $path,
    ): CallToolResult {
        $target = $this->allow(self::READ_TOOL, $path);
        if (!is_file($target)) {
            throw new ToolCallException(sprintf('Not a readable file: %s', $path));
        }

        $contents = file_get_contents($target);
        if ($contents === false) {
            throw new ToolCallException(sprintf('Could not read: %s', $path));
        }

        return self::text($contents);
    }

    /**
     * @throws ToolCallException when the path escapes the sandbox or is not a directory
     */
    #[McpTool(
        name: self::LIST_TOOL,
        description: "List the entries of a directory inside the agent's allowed directory.",
    )]
    public function listDirectory(
        #[Schema(minLength: 1, description: "Path relative to the allowed directory; '.' is the allowed directory itself.")]
        string $path = self::CURRENT_DIRECTORY,
    ): CallToolResult {
        $target = $this->allow(self::LIST_TOOL, $path);
        if (!is_dir($target)) {
            throw new ToolCallException(sprintf('Not a directory: %s', $path));
        }

        return self::text(implode("\n", $this->entries($target)));
    }

    /**
     * The one tool that mutates. It is bound by exactly the same containment
     * check as the two read tools, which is the point of routing every path
     * through {@see Sandbox::resolve()} rather than trusting each handler to
     * remember: a new file can only ever appear inside the workspace, and only
     * where a directory already exists to hold it.
     *
     * @throws ToolCallException when the path escapes the sandbox or cannot be written
     */
    #[McpTool(
        name: self::WRITE_TOOL,
        description: "Write a UTF-8 text file inside the agent's allowed directory, replacing it if it exists. Paths outside the allowed directory will be rejected by the sandbox.",
    )]
    public function writeTextFile(
        #[Schema(minLength: 1, description: "Path relative to the allowed directory (e.g. 'notes.md' or 'subdir/file.txt').")]
        string $path,
        #[Schema(description: 'The full UTF-8 contents to write.')]
        string $contents,
    ): CallToolResult {
        $target = $this->allow(self::WRITE_TOOL, $path);
        if (is_dir($target)) {
            throw new ToolCallException(sprintf('Not a writable file: %s', $path));
        }

        $written = @file_put_contents($target, $contents);
        if ($written === false) {
            throw new ToolCallException(sprintf('Could not write: %s', $path));
        }

        return self::text(sprintf('Wrote %d bytes to %s', $written, $path));
    }

    /**
     * The gate every tool passes through: log the attempt, then contain it.
     *
     * The diagnostic is written *before* the check so a rejected probe is still
     * visible to whoever is watching STDERR — the refusals are the interesting
     * half of the log.
     */
    private function allow(string $tool, string $path): string
    {
        $this->diagnostics->write(sprintf('[fs] %s path=%s', $tool, $path));

        try {
            return $this->sandbox->resolve($path);
        } catch (PersonalAgentError $violation) {
            // Re-thrown as the SDK's own type so the host reports `isError: true`
            // and the model reads the refusal, rather than the session dying.
            throw new ToolCallException($violation->getMessage(), previous: $violation);
        }
    }

    /**
     * Directory entries, sorted, tagged. Same rendering as the Python port, so
     * a model prompt tuned against one server reads the same on the other.
     *
     * @return list<string>
     */
    private function entries(string $directory): array
    {
        $names = scandir($directory);
        if ($names === false) {
            throw new ToolCallException(sprintf('Could not list: %s', $directory));
        }

        $listed = [];
        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $listed[] = sprintf('[%s] %s', is_dir($directory . '/' . $name) ? 'DIR' : 'FILE', $name);
        }
        sort($listed);

        return $listed;
    }

    /**
     * Bare text content parts, no `structuredContent`. Returning a
     * `CallToolResult` rather than a string is what suppresses the SDK's
     * automatic structured mirror, matching the TypeScript original's payload
     * and the Python port's `structured_output=False`.
     */
    private static function text(string $body): CallToolResult
    {
        return CallToolResult::success([new TextContent($body)]);
    }
}
