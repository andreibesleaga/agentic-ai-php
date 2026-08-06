<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use AgenticAi\Ch13\PersonalAgent\Exception\FsToolException;

/**
 * The single filesystem capability {@see Orchestrator} needs.
 *
 * Deliberately one method wide. The orchestrator offers the model exactly one
 * tool — `read_text_file` — so this is the whole of its authority over the
 * host, stated in a place a reader can check in two seconds. The MCP client
 * behind it can do more; the orchestrator cannot reach it.
 */
interface FileReader
{
    /**
     * @throws FsToolException when the server refuses — a sandbox rejection, a missing file
     */
    public function readTextFile(string $path): string;
}
