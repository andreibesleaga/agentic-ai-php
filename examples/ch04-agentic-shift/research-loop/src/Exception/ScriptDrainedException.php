<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Exception;

/**
 * A {@see \AgenticAi\Ch04\ResearchLoop\Anthropic\ScriptedClient} ran off the end
 * of its canned queue. A test (or demo) that makes more model calls than it
 * scripted should fail loudly, never silently.
 */
final class ScriptDrainedException extends \RuntimeException implements ResearchLoopError
{
}
