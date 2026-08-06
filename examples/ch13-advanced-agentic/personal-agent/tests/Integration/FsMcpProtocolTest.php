<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Integration;

use AgenticAi\Ch13\PersonalAgent\FsCapabilities;
use AgenticAi\Ch13\PersonalAgent\FsServerFactory;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\FsFixture;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\TempWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FrameRecorder.php';
require_once __DIR__ . '/../Support/FsFixture.php';
require_once __DIR__ . '/../Support/TempWorkspace.php';

/**
 * The filesystem server at the protocol level, in-process.
 *
 * Real `Server`, real attribute discovery, real schema validation, real
 * JSON-RPC frames — no subprocess, so these run in milliseconds. What they add
 * over {@see \AgenticAi\Tests\Ch13\PersonalAgent\Unit\SandboxTest} is the half
 * that only exists once the boundary is behind a protocol: a refusal has to
 * come back as `isError: true` *content*, because that is the only form the
 * model can read.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") one protocol-level guarantee per test:
 * this file is where the sandbox stops being a function and starts being a boundary, and
 * each refusal deserves to fail by name.
 */
final class FsMcpProtocolTest extends TestCase
{
    private TempWorkspace $workspace;

    private FsFixture $fixture;

    protected function setUp(): void
    {
        $this->workspace = TempWorkspace::make();
        $this->workspace->file('notes.md', "# Project Notes\nbuy milk");
        $this->workspace->directory('sub');
        $this->workspace->outsideFile('secrets.txt', 'the crown jewels');
        $this->fixture = new FsFixture($this->workspace->root);
    }

    protected function tearDown(): void
    {
        $this->workspace->cleanup();
    }

    // ── discovery ───────────────────────────────────────────────────────────

    #[Test]
    public function it_advertises_exactly_the_three_tools_the_port_plan_mandates(): void
    {
        $tools = $this->resultOf($this->fixture->exchange([FsFixture::listTools()]))['tools'];

        self::assertIsArray($tools);
        self::assertSame(
            [FsCapabilities::LIST_TOOL, FsCapabilities::READ_TOOL, FsCapabilities::WRITE_TOOL],
            array_keys($this->byName($tools)),
        );
    }

    #[Test]
    public function the_schemas_are_derived_from_the_php_signatures(): void
    {
        $tools = $this->resultOf($this->fixture->exchange([FsFixture::listTools()]))['tools'];
        self::assertIsArray($tools);
        $byName = $this->byName($tools);

        $read = $byName[FsCapabilities::READ_TOOL]['inputSchema'];
        self::assertSame('object', $read['type']);
        self::assertSame('string', $read['properties']['path']['type']);
        self::assertSame(1, $read['properties']['path']['minLength']);
        self::assertSame(['path'], $read['required']);

        // `path` has a default, so the schema does not require it; `contents`
        // has none, so the schema does. The signature is the contract.
        self::assertSame([], $byName[FsCapabilities::LIST_TOOL]['inputSchema']['required'] ?? []);
        self::assertSame(['path', 'contents'], $byName[FsCapabilities::WRITE_TOOL]['inputSchema']['required']);
    }

    #[Test]
    public function the_handshake_announces_the_server_identity_and_its_instructions(): void
    {
        $result = $this->fixture->exchange([])[0]['result'];

        self::assertIsArray($result);
        self::assertSame(FsServerFactory::SERVER_NAME, $result['serverInfo']['name']);
        self::assertSame(FsServerFactory::INSTRUCTIONS, $result['instructions']);
        self::assertArrayHasKey('tools', $result['capabilities']);
    }

    // ── the happy paths ─────────────────────────────────────────────────────

    #[Test]
    public function reading_a_file_inside_the_workspace_returns_its_contents(): void
    {
        $result = $this->call(FsCapabilities::READ_TOOL, ['path' => 'notes.md']);

        self::assertFalse($result['isError']);
        self::assertSame("# Project Notes\nbuy milk", $this->text($result));
    }

    #[Test]
    public function listing_the_workspace_tags_directories_and_files(): void
    {
        $result = $this->call(FsCapabilities::LIST_TOOL, ['path' => '.']);

        self::assertSame("[DIR] sub\n[FILE] notes.md", $this->text($result));
    }

    #[Test]
    public function listing_defaults_to_the_workspace_root(): void
    {
        self::assertSame(
            $this->text($this->call(FsCapabilities::LIST_TOOL, ['path' => '.'])),
            $this->text($this->call(FsCapabilities::LIST_TOOL, [])),
        );
    }

    #[Test]
    public function writing_creates_a_file_inside_the_workspace(): void
    {
        $result = $this->call(FsCapabilities::WRITE_TOOL, ['path' => 'sub/fresh.md', 'contents' => 'hello']);

        self::assertFalse($result['isError']);
        self::assertSame('Wrote 5 bytes to sub/fresh.md', $this->text($result));
        self::assertSame('hello', file_get_contents($this->workspace->root . '/sub/fresh.md'));
    }

    #[Test]
    public function writing_replaces_an_existing_file(): void
    {
        $this->call(FsCapabilities::WRITE_TOOL, ['path' => 'notes.md', 'contents' => 'replaced']);

        self::assertSame('replaced', file_get_contents($this->workspace->root . '/notes.md'));
    }

    // ── the refusals, in band ───────────────────────────────────────────────

    #[Test]
    #[DataProvider('escapingReads')]
    public function a_read_that_escapes_comes_back_as_an_error_result_not_as_bytes(string $path): void
    {
        $result = $this->call(FsCapabilities::READ_TOOL, ['path' => $path]);

        self::assertTrue($result['isError'], 'the model must be told, in band, that it was refused');
        self::assertStringContainsString('Access denied', $this->text($result));
        self::assertStringNotContainsString('crown jewels', $this->text($result));
    }

    /** @return iterable<string, array{string}> */
    public static function escapingReads(): iterable
    {
        yield 'parent traversal' => ['../secrets.txt'];
        yield 'traversal through a real subdirectory' => ['sub/../../secrets.txt'];
        yield 'traversal behind a directory that does not exist' => ['nope/../../secrets.txt'];
        yield 'absolute path outside' => ['/etc/passwd'];
    }

    #[Test]
    public function a_write_that_escapes_is_refused_and_creates_nothing(): void
    {
        $result = $this->call(FsCapabilities::WRITE_TOOL, [
            'path' => '../planted.txt',
            'contents' => 'you have been owned',
        ]);

        self::assertTrue($result['isError']);
        self::assertFileDoesNotExist($this->workspace->outer . '/planted.txt');
    }

    #[Test]
    public function a_symlink_out_of_the_workspace_is_refused_on_every_tool(): void
    {
        $this->workspace->symlink('escape.txt', $this->workspace->outer . '/secrets.txt');

        foreach ([FsCapabilities::READ_TOOL, FsCapabilities::LIST_TOOL] as $tool) {
            self::assertTrue($this->call($tool, ['path' => 'escape.txt'])['isError'], $tool);
        }
        self::assertTrue(
            $this->call(FsCapabilities::WRITE_TOOL, ['path' => 'escape.txt', 'contents' => 'x'])['isError'],
        );
        self::assertSame('the crown jewels', file_get_contents($this->workspace->outer . '/secrets.txt'));
    }

    #[Test]
    public function a_missing_file_is_a_refusal_that_does_not_reveal_the_host_layout(): void
    {
        $result = $this->call(FsCapabilities::READ_TOOL, ['path' => 'nowhere.md']);

        self::assertTrue($result['isError']);
        self::assertSame('Not a readable file: nowhere.md', $this->text($result));
    }

    #[Test]
    public function reading_a_directory_is_refused(): void
    {
        self::assertSame(
            'Not a readable file: sub',
            $this->text($this->call(FsCapabilities::READ_TOOL, ['path' => 'sub'])),
        );
    }

    #[Test]
    public function listing_a_file_is_refused(): void
    {
        self::assertSame(
            'Not a directory: notes.md',
            $this->text($this->call(FsCapabilities::LIST_TOOL, ['path' => 'notes.md'])),
        );
    }

    #[Test]
    public function writing_over_a_directory_is_refused(): void
    {
        self::assertSame(
            'Not a writable file: sub',
            $this->text($this->call(FsCapabilities::WRITE_TOOL, ['path' => 'sub', 'contents' => 'x'])),
        );
    }

    #[Test]
    public function writing_into_a_directory_that_does_not_exist_is_refused(): void
    {
        $result = $this->call(FsCapabilities::WRITE_TOOL, ['path' => 'nope/fresh.md', 'contents' => 'x']);

        self::assertTrue($result['isError']);
        self::assertSame('Could not write: nope/fresh.md', $this->text($result));
    }

    // ── the transport's own rules ───────────────────────────────────────────

    #[Test]
    public function an_empty_path_is_rejected_by_the_schema_before_the_handler_runs(): void
    {
        $fixture = new FsFixture($this->workspace->root);
        $frames = $fixture->exchange([FsFixture::callTool(FsCapabilities::READ_TOOL, ['path' => ''])]);

        // Unlike the TypeScript SDK, mcp/sdk answers a schema violation with a
        // JSON-RPC error (-32602), not an in-band `isError` result — see the
        // README's "Simplifications".
        self::assertSame(-32602, $frames[1]['error']['code']);
        self::assertSame('', $fixture->diagnostics(), 'the handler never ran');
    }

    #[Test]
    public function the_handlers_diagnostics_never_reach_the_json_rpc_stream(): void
    {
        $fixture = new FsFixture($this->workspace->root);
        $frames = $fixture->exchange([FsFixture::callTool(FsCapabilities::READ_TOOL, ['path' => 'notes.md'])]);

        // Every byte the server "wrote" decoded as a JSON-RPC frame — a stray
        // echo would have failed the decode inside the fixture. The other half
        // of the discipline: the diagnostic went to the diagnostics stream.
        self::assertCount(2, $frames);
        self::assertSame("[fs] read_text_file path=notes.md\n", $fixture->diagnostics());
    }

    #[Test]
    public function a_refused_probe_is_logged_too(): void
    {
        // The refusals are the interesting half of an audit log.
        $fixture = new FsFixture($this->workspace->root);
        $fixture->exchange([FsFixture::callTool(FsCapabilities::READ_TOOL, ['path' => '../secrets.txt'])]);

        self::assertStringContainsString('[fs] read_text_file path=../secrets.txt', $fixture->diagnostics());
    }

    // ── harness ─────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function call(string $tool, array $arguments): array
    {
        return $this->resultOf($this->fixture->exchange([FsFixture::callTool($tool, $arguments)]));
    }

    /**
     * @param  list<array<string, mixed>> $frames
     * @return array<string, mixed>
     */
    private function resultOf(array $frames): array
    {
        self::assertArrayHasKey(1, $frames, 'the server did not answer the request');
        $result = $frames[1]['result'] ?? null;
        self::assertIsArray($result, 'expected a result, got: ' . json_encode($frames[1]));

        /** @var array<string, mixed> $result */
        return $result;
    }

    /** @param array<string, mixed> $result */
    private function text(array $result): string
    {
        $content = $result['content'];
        self::assertIsArray($content);
        self::assertCount(1, $content, 'the tools return bare text parts, no structured mirror');

        return (string) $content[0]['text'];
    }

    /**
     * The advertised tools, keyed by name — a schema is easier to assert on
     * when you do not have to know what order discovery found it in.
     *
     * @param  array<mixed>                        $tools
     * @return array<string, array<string, mixed>>
     */
    private function byName(array $tools): array
    {
        $byName = [];
        foreach ($tools as $tool) {
            self::assertIsArray($tool);
            $byName[(string) $tool['name']] = $tool;
        }
        ksort($byName);

        return $byName;
    }
}
