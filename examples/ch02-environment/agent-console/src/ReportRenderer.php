<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * Turns an {@see EnvironmentReport} into the text the console prints.
 *
 * Kept apart from {@see EnvironmentChecker} for the usual reason: deciding what
 * is true and deciding how it looks are two different reasons to change, and
 * splitting them is what lets the check tests assert on statuses instead of on
 * column widths.
 */
final readonly class ReportRenderer
{
    public const string HEADING = 'Chapter 2 Practitioner Environment (PHP)';

    public function render(EnvironmentReport $report): string
    {
        $lines = [self::HEADING, ''];
        foreach ($this->checkLines($report) as $line) {
            $lines[] = $line;
        }

        $lines[] = '';
        $lines[] = "Ollama host: {$report->models->ollamaHost}";
        $lines[] = "Chat model: {$report->models->chatModel}";
        $lines[] = "Autocomplete model: {$report->models->autocompleteModel}";
        $lines[] = 'Next steps:';
        foreach ($report->nextSteps as $index => $step) {
            $lines[] = sprintf('  %d. %s', $index + 1, $step);
        }

        return implode("\n", $lines);
    }

    /** @return list<string> one aligned `name status detail` line per check */
    private function checkLines(EnvironmentReport $report): array
    {
        $width = 0;
        foreach ($report->checks as $check) {
            $width = max($width, strlen($check->name));
        }

        $lines = [];
        foreach ($report->checks as $check) {
            $lines[] = sprintf(
                '%s  %-11s %s',
                str_pad($check->name, $width),
                $check->status->value,
                $check->detail,
            );
        }

        return $lines;
    }
}
