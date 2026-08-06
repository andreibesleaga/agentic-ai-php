<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModelFactory;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;

/**
 * The composition root, and nothing else.
 *
 * It reads the arguments, decides between the demo and the real command, builds
 * the vision model once, and hands both to {@see RunAnalyze}. Every decision
 * worth testing lives below it — which is why this class takes its console, its
 * clock and its model factory as arguments rather than reaching for `STDOUT`,
 * the wall clock or `getenv()` itself.
 */
final readonly class Application
{
    public function __construct(
        private Console $console,
        private IsoTimestamp $clock,
        private VisionModelFactory $models,
        private ArgumentParser $parser = new ArgumentParser(),
    ) {
    }

    /** @param list<string> $args the arguments after the script name */
    public function run(array $args): ExitCode
    {
        if ($args === []) {
            return (new DemoRunner($this->console, $this->clock))->run($this->demoWorkspace());
        }

        if (in_array($args[0], ['-h', '--help', 'help'], true)) {
            $this->console->out(ArgumentParser::USAGE . "\n");

            return ExitCode::Ok;
        }

        if ($args[0] !== 'analyze') {
            $this->console->err("Unknown command: {$args[0]}\n" . ArgumentParser::USAGE . "\n");

            return ExitCode::InputUnreadable;
        }

        return $this->analyze(array_slice($args, 1));
    }

    /** @param list<string> $args */
    private function analyze(array $args): ExitCode
    {
        try {
            $command = $this->parser->parse($args);
        } catch (UsageException $error) {
            $this->console->err("{$error->getMessage()}\n" . ArgumentParser::USAGE . "\n");

            return ExitCode::InputUnreadable;
        }

        return (new RunAnalyze($this->console, new AnalysisPipeline($this->clock)))->run(
            $command->inputDir,
            $command->outputDir,
            $command->options,
            $this->models->make(),
        );
    }

    /** A fresh temp directory per demo run, so two runs never share reports. */
    private function demoWorkspace(): string
    {
        $workspace = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'medical-imaging-demo-' . bin2hex(random_bytes(6));
        mkdir($workspace, 0o777, true);

        return $workspace;
    }
}
