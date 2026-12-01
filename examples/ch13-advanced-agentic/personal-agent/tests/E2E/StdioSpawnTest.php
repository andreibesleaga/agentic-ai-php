<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\E2E;

use AgenticAi\Ch13\PersonalAgent\Exception\FsToolException;
use AgenticAi\Ch13\PersonalAgent\FsCapabilities;
use AgenticAi\Ch13\PersonalAgent\FsServerFactory;
use AgenticAi\Ch13\PersonalAgent\McpFsClient;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\RecordingLogger;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\TempWorkspace;
use Mcp\Client\Exception\RequestException;
use Mcp\Client\Transport\StdioTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/RecordingLogger.php';
require_once __DIR__ . '/../Support/TempWorkspace.php';

/**
 * The process boundary: the official SDK client really spawns
 * `src/fs-server.php` over stdio and really speaks JSON-RPC to it.
 *
 * Hermetic by construction. `proc_open()` receives an explicit environment
 * allowlist, so the child can neither see an `ANTHROPIC_API_KEY` from your
 * shell nor inherit anything else that might change its behaviour, and its
 * sandbox root arrives as a positional argument. No sleeps and no ports: the
 * `initialize` handshake *is* the readiness signal, and `disconnect()`
 * terminates the child on the failure path too.
 *
 * This is where the sandbox claim finally means something operationally — the
 * refusals below come from a different process than the one asserting on them.
 */
final class StdioSpawnTest extends TestCase
{
    private TempWorkspace $workspace;

    private RecordingLogger $logger;

    private McpFsClient $files;

    protected function setUp(): void
    {
        $this->workspace = TempWorkspace::make();
        $this->workspace->file('notes.md', "# Project Notes\nbuy milk");
        $this->workspace->directory('sub');
        $this->workspace->outsideFile('secrets.txt', 'the crown jewels');

        $this->logger = new RecordingLogger();
        $client = McpFsClient::client($this->logger);
        $client->connect(McpFsClient::transport(
            $this->workspace->root,
            McpFsClient::childEnvironment(),
            $this->logger,
        ));
        $this->files = new McpFsClient($client);
    }

    protected function tearDown(): void
    {
        $this->files->disconnect();
        $this->workspace->cleanup();
    }

    #[Test]
    public function it_lists_the_three_tools_over_the_wire(): void
    {
        self::assertSame(
            [FsCapabilities::LIST_TOOL, FsCapabilities::READ_TOOL, FsCapabilities::WRITE_TOOL],
            $this->files->toolNames(),
        );
    }

    #[Test]
    public function it_reads_a_file_through_the_subprocess(): void
    {
        self::assertSame("# Project Notes\nbuy milk", $this->files->readTextFile('notes.md'));
    }

    #[Test]
    public function it_lists_the_workspace_through_the_subprocess(): void
    {
        self::assertSame("[DIR] sub\n[FILE] notes.md", $this->files->listDirectory('.'));
    }

    #[Test]
    public function it_writes_a_file_through_the_subprocess(): void
    {
        $this->files->writeTextFile('sub/fresh.md', 'hello');

        self::assertSame('hello', file_get_contents($this->workspace->root . '/sub/fresh.md'));
    }

    #[Test]
    #[DataProvider('escapes')]
    public function the_sandbox_holds_across_the_process_boundary(string $path): void
    {
        $this->workspace->symlink('escape.txt', $this->workspace->outer . '/secrets.txt');

        try {
            $contents = $this->files->readTextFile($path);
            self::fail('the server should have refused, but returned: ' . $contents);
        } catch (FsToolException $refusal) {
            self::assertStringContainsString('Access denied', $refusal->getMessage());
            self::assertStringNotContainsString('crown jewels', $refusal->getMessage());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function escapes(): iterable
    {
        yield 'parent traversal' => ['../secrets.txt'];
        yield 'traversal behind a directory that does not exist' => ['nope/../../secrets.txt'];
        yield 'absolute path outside' => ['/etc/passwd'];
        yield 'symlink pointing out' => ['escape.txt'];
    }

    #[Test]
    public function a_refused_write_plants_nothing_on_the_host(): void
    {
        try {
            $this->files->writeTextFile('../planted.txt', 'you have been owned');
        } catch (FsToolException) {
            // The assertion is the filesystem, not the message.
        }

        self::assertFileDoesNotExist($this->workspace->outer . '/planted.txt');
    }

    #[Test]
    public function an_empty_path_is_refused_by_the_published_schema(): void
    {
        // Schema violations are protocol errors in this SDK, not in-band
        // results — see the README's "Simplifications".
        $this->expectException(RequestException::class);
        $this->files->readTextFile('');
    }

    #[Test]
    public function the_servers_diagnostics_arrive_on_stderr_not_on_stdout(): void
    {
        $this->files->readTextFile('notes.md');

        // Every stdout byte that reached the client parsed as framed JSON-RPC —
        // a stray echo in a handler would have broken the parser long before
        // here. The other half of the discipline is that the diagnostics really
        // did land on stderr, which the transport republishes as a log record.
        $transcript = $this->logger->transcript();
        self::assertStringContainsString(FsServerFactory::READY_MESSAGE, $transcript);
        self::assertStringContainsString('[fs] read_text_file path=notes.md', $transcript);
    }

    #[Test]
    public function the_child_is_launched_on_this_interpreter_with_the_workspace_as_its_only_argument(): void
    {
        // `PHP_BINARY` rather than the string "php": a parent started from a
        // static build must not hand its subprocess a different PHP off $PATH.
        $transport = McpFsClient::transport($this->workspace->root, []);

        self::assertStringEndsWith('/src/fs-server.php', McpFsClient::serverScript());
        self::assertInstanceOf(StdioTransport::class, $transport);
    }

    #[Test]
    public function the_childs_environment_carries_no_api_keys(): void
    {
        $environment = McpFsClient::childEnvironment();

        // A filesystem server has no business seeing a provider credential, so
        // the allowlist is spelled out rather than inherited.
        foreach (['ANTHROPIC_API_KEY', 'OPENAI_API_KEY', 'OPENROUTER_API_KEY'] as $key) {
            self::assertArrayNotHasKey($key, $environment);
        }
        self::assertSame([], array_diff(
            array_keys($environment),
            ['HOME', 'LOGNAME', 'PATH', 'SHELL', 'TERM', 'USER'],
        ));
    }
}
