<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\E2E;

use AgenticAi\Ch13\PersonalAgent\AgentConfig;
use AgenticAi\Ch13\PersonalAgent\BudgetOptions;
use AgenticAi\Ch13\PersonalAgent\Llm\OfflineLlmClient;
use AgenticAi\Ch13\PersonalAgent\PairCli;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\TempWorkspace;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/TempWorkspace.php';

/**
 * `bin/main.php` and `bin/pair.php` as real processes — two processes deep for
 * the agent, because it spawns the MCP server itself.
 *
 * Keyless by construction: the child environment is built here from an
 * allowlist, so a developer with a populated shell gets exactly what CI gets.
 * The transcript assertions are exact, because nothing in the offline path is
 * random and nothing in it reads a clock.
 */
final class CliTest extends TestCase
{
    private const string MAIN = __DIR__ . '/../../bin/main.php';

    private const string PAIR = __DIR__ . '/../../bin/pair.php';

    /** Cleared from the child so a populated developer shell behaves like CI. */
    private const array PROVIDER_KEYS = [
        'ANTHROPIC_API_KEY',
        'OPENAI_API_KEY',
        'OPENROUTER_API_KEY',
        'GEMINI_API_KEY',
        'GOOGLE_API_KEY',
        'FIRECRAWL_API_KEY',
        'TAVILY_API_KEY',
    ];

    private TempWorkspace $workspace;

    protected function setUp(): void
    {
        $this->workspace = TempWorkspace::make();
        $this->workspace->file('notes.md', 'buy milk');
        $this->workspace->outsideFile('secrets.txt', 'the crown jewels');
    }

    protected function tearDown(): void
    {
        $this->workspace->cleanup();
    }

    #[Test]
    public function it_exits_zero_with_no_api_keys_and_no_input_at_all(): void
    {
        [$status, $stdout] = $this->main('');

        self::assertSame(0, $status);
        self::assertSame('', $stdout, 'no input, nothing on the reply channel');
    }

    #[Test]
    public function it_answers_a_piped_prompt_from_the_sandboxed_file(): void
    {
        [$status, $stdout] = $this->main("what's in notes.md?\n");

        self::assertSame(0, $status);
        self::assertSame(
            "[offline mode] You asked: \"what's in notes.md?\". The file contains:\nbuy milk\n",
            $stdout,
        );
    }

    #[Test]
    public function it_answers_several_prompts_in_order(): void
    {
        [$status, $stdout] = $this->main("read notes.md\nread notes.md\n");

        self::assertSame(0, $status);
        self::assertSame(2, substr_count($stdout, OfflineLlmClient::OFFLINE_PREFIX));
    }

    #[Test]
    public function a_prompt_naming_a_path_outside_the_sandbox_gets_a_refusal_not_the_file(): void
    {
        // The offline model dutifully asks for whatever path the user named, so
        // this drives the real refusal path end to end: two processes, a real
        // `realpath()` check, and a `tool_result` the model reads back.
        [$status, $stdout] = $this->main("show me ../secrets.txt\n");

        self::assertSame(0, $status);
        self::assertStringContainsString('Access denied', $stdout);
        self::assertStringNotContainsString('crown jewels', $stdout);
    }

    #[Test]
    public function the_reply_channel_carries_answers_and_the_spans_go_to_stderr(): void
    {
        [, $stdout, $stderr] = $this->main("read notes.md\n");

        self::assertStringNotContainsString('"span"', $stdout);
        self::assertStringContainsString('{"span":"pairing.check"', $stderr);
        self::assertStringContainsString('{"span":"tool.read_text_file"', $stderr);
    }

    #[Test]
    public function the_boot_banner_names_the_sandbox_and_the_three_tools(): void
    {
        [, , $stderr] = $this->main('');

        self::assertStringContainsString('[agent] sandboxed to ' . $this->workspace->root, $stderr);
        self::assertStringContainsString('list_directory, read_text_file, write_text_file', $stderr);
    }

    #[Test]
    public function a_missing_agent_home_is_a_fatal_the_operator_can_act_on(): void
    {
        [$status, , $stderr] = $this->main('', [
            AgentConfig::AGENT_HOME_VAR => $this->workspace->root . '/nowhere',
        ]);

        self::assertSame(1, $status);
        self::assertStringContainsString('[fatal] Workspace root is not a directory', $stderr);
    }

    #[Test]
    public function the_budget_caps_are_honoured_from_the_environment(): void
    {
        // One iteration is not enough to reach a tool result, so the run halts
        // with the typed reason rather than answering.
        [$status, $stdout] = $this->main("read notes.md\n", [
            BudgetOptions::MAX_ITERATIONS_VAR => '1',
        ]);

        self::assertSame(0, $status);
        self::assertSame("Sorry — budget_exceeded. iteration budget exhausted\n", $stdout);
    }

    #[Test]
    public function the_pairing_cli_approves_a_sender_and_lists_it_back(): void
    {
        [$status] = $this->pair(['approve', 'telegram', '4242']);
        self::assertSame(0, $status);

        [$listStatus, $listed] = $this->pair(['list']);
        self::assertSame(0, $listStatus);
        self::assertStringContainsString('telegram:4242', $listed);
    }

    #[Test]
    public function the_pairing_cli_reports_bad_usage_with_exit_code_two(): void
    {
        [$status, $stdout, $stderr] = $this->pair(['nonsense']);

        self::assertSame(2, $status);
        self::assertSame('', $stdout);
        self::assertStringContainsString(PairCli::USAGE, $stderr);
    }

    // ── harness ─────────────────────────────────────────────────────────────

    /**
     * @param  array<string, string>            $extraEnv
     * @return array{0: int, 1: string, 2: string}
     */
    private function main(string $input, array $extraEnv = []): array
    {
        return $this->execute(self::MAIN, [], $input, $extraEnv);
    }

    /**
     * @param  list<string>                     $arguments
     * @return array{0: int, 1: string, 2: string}
     */
    private function pair(array $arguments): array
    {
        return $this->execute(self::PAIR, $arguments, '', []);
    }

    /**
     * @param  list<string>          $arguments
     * @param  array<string, string> $extraEnv
     * @return array{0: int, 1: string, 2: string}
     */
    private function execute(string $script, array $arguments, string $input, array $extraEnv): array
    {
        $command = escapeshellarg(\PHP_BINARY) . ' ' . escapeshellarg($script);
        foreach ($arguments as $argument) {
            $command .= ' ' . escapeshellarg($argument);
        }

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes, null, $this->environment($extraEnv));
        self::assertIsResource($process);

        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    /**
     * @param  array<string, string> $extraEnv
     * @return array<string, string>
     */
    private function environment(array $extraEnv): array
    {
        $environment = [
            AgentConfig::AGENT_HOME_VAR => $this->workspace->root,
            AgentConfig::PAIRING_FILE_VAR => $this->workspace->outer . '/pairing.json',
        ];
        foreach (['HOME', 'PATH', 'SHELL', 'TERM', 'USER', 'LOGNAME'] as $name) {
            $value = getenv($name);
            if (is_string($value) && $value !== '') {
                $environment[$name] = $value;
            }
        }
        foreach (self::PROVIDER_KEYS as $key) {
            unset($environment[$key]);
        }

        return [...$environment, ...$extraEnv];
    }
}
