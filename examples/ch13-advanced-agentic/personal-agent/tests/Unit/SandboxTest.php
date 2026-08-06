<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\Exception\InvalidWorkspaceException;
use AgenticAi\Ch13\PersonalAgent\Exception\SandboxViolation;
use AgenticAi\Ch13\PersonalAgent\Sandbox;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\TempWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/TempWorkspace.php';

/**
 * The containment rule, tested against a real filesystem — real directories,
 * real symlinks, real missing paths.
 *
 * This is the security boundary of the whole example, so the cases below are
 * chosen to be the ones that break naive implementations: `..` traversal, an
 * absolute path, a symlink that points out, and — the subtle one — a path whose
 * `..` hides behind a directory that does not exist, which defeats any check
 * built on `realpath()` alone.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") one containment rule per test: this is
 * the security boundary of the example, and a table of cases collapsed into fewer methods
 * would report "the sandbox is broken" without saying which rule broke.
 */
final class SandboxTest extends TestCase
{
    private TempWorkspace $workspace;

    private Sandbox $sandbox;

    protected function setUp(): void
    {
        $this->workspace = TempWorkspace::make();
        $this->sandbox = Sandbox::rootedAt($this->workspace->root);
    }

    protected function tearDown(): void
    {
        $this->workspace->cleanup();
    }

    // ── escapes: every one of these must be refused ─────────────────────────

    #[Test]
    #[DataProvider('escapes')]
    public function it_refuses_a_path_that_leaves_the_workspace(string $path): void
    {
        $this->workspace->outsideFile('secrets.txt');

        $this->expectException(SandboxViolation::class);
        $this->sandbox->resolve($path);
    }

    /** @return iterable<string, array{string}> */
    public static function escapes(): iterable
    {
        yield 'parent traversal' => ['../secrets.txt'];
        yield 'repeated traversal' => ['../../../../etc/passwd'];
        yield 'traversal through a real subdirectory' => ['sub/../../secrets.txt'];
        yield 'traversal hidden behind a directory that does not exist' => ['nope/../../secrets.txt'];
        yield 'absolute path outside' => ['/etc/passwd'];
        yield 'the parent directory itself' => ['..'];
        yield 'a dot-segment dressed-up traversal' => ['./sub/./../../secrets.txt'];
    }

    #[Test]
    public function it_refuses_a_symlink_inside_the_workspace_that_points_out(): void
    {
        // The classic bypass, and the one a string-prefix check waves straight
        // through: the *name* is inside the workspace, the file is not.
        $this->workspace->outsideFile('secrets.txt');
        $this->workspace->symlink('escape.txt', $this->workspace->outer . '/secrets.txt');

        $this->expectExceptionMessage(SandboxViolation::PREFIX . 'escape.txt');
        $this->sandbox->resolve('escape.txt');
    }

    #[Test]
    public function it_refuses_a_path_that_descends_through_a_symlinked_directory(): void
    {
        $this->workspace->symlink('out', $this->workspace->outer);

        $this->expectException(SandboxViolation::class);
        $this->sandbox->resolve('out/secrets.txt');
    }

    #[Test]
    public function it_refuses_a_sibling_directory_whose_name_starts_with_the_root(): void
    {
        // `/tmp/x/workspace-backup` must not pass a prefix test against
        // `/tmp/x/workspace`. The separator in the comparison is what stops it.
        mkdir($this->workspace->root . '-backup');

        $this->expectException(SandboxViolation::class);
        $this->sandbox->resolve($this->workspace->root . '-backup/notes.md');
    }

    #[Test]
    public function it_refuses_an_empty_path(): void
    {
        $this->expectExceptionMessage(SandboxViolation::EMPTY_PATH);
        $this->sandbox->resolve('');
    }

    // ── admissions: everything inside must still work ───────────────────────

    #[Test]
    public function it_anchors_a_relative_path_to_the_workspace_rather_than_the_cwd(): void
    {
        $expected = $this->workspace->file('notes.md');

        self::assertSame($expected, $this->sandbox->resolve('notes.md'));
    }

    #[Test]
    public function it_accepts_an_absolute_path_that_is_already_inside(): void
    {
        $expected = $this->workspace->file('sub/notes.md');

        self::assertSame($expected, $this->sandbox->resolve($expected));
    }

    #[Test]
    public function it_accepts_a_traversal_that_stays_inside(): void
    {
        $expected = $this->workspace->file('notes.md');
        $this->workspace->directory('sub');

        self::assertSame($expected, $this->sandbox->resolve('sub/../notes.md'));
    }

    #[Test]
    public function it_accepts_the_workspace_root_itself(): void
    {
        self::assertSame($this->workspace->root, $this->sandbox->resolve('.'));
    }

    #[Test]
    public function it_accepts_a_file_that_does_not_exist_yet_so_writes_can_create_one(): void
    {
        self::assertSame(
            $this->workspace->root . '/fresh.md',
            $this->sandbox->resolve('fresh.md'),
        );
    }

    #[Test]
    public function it_accepts_a_new_file_inside_a_directory_that_does_exist(): void
    {
        $this->workspace->directory('sub');

        self::assertSame(
            $this->workspace->root . '/sub/fresh.md',
            $this->sandbox->resolve('sub/fresh.md'),
        );
    }

    #[Test]
    public function it_accepts_a_name_that_merely_begins_with_dots(): void
    {
        // `..hidden` is a filename, not a traversal. A check that greps for
        // `..` in the string refuses it, and refusing valid filenames is how a
        // sandbox earns a reputation for being broken.
        $expected = $this->workspace->file('..hidden');

        self::assertSame($expected, $this->sandbox->resolve('..hidden'));
    }

    #[Test]
    public function it_accepts_a_symlink_that_stays_inside_the_workspace(): void
    {
        $target = $this->workspace->file('notes.md');
        $this->workspace->symlink('alias.md', $target);

        self::assertSame($target, $this->sandbox->resolve('alias.md'));
    }

    // ── the root itself ─────────────────────────────────────────────────────

    #[Test]
    public function it_resolves_the_root_so_the_boundary_does_not_move_with_the_cwd(): void
    {
        $sandbox = Sandbox::rootedAt($this->workspace->root . '/./');

        self::assertSame($this->workspace->root, $sandbox->root);
    }

    #[Test]
    public function it_refuses_to_exist_without_a_real_workspace_directory(): void
    {
        $this->expectException(InvalidWorkspaceException::class);
        Sandbox::rootedAt($this->workspace->root . '/nowhere');
    }

    #[Test]
    public function it_refuses_a_workspace_root_that_is_a_file(): void
    {
        $file = $this->workspace->file('notes.md');

        $this->expectException(InvalidWorkspaceException::class);
        Sandbox::rootedAt($file);
    }

    #[Test]
    public function the_refusal_message_names_the_requested_path_not_the_resolved_one(): void
    {
        // Leaking the resolved path would hand an attacker the host's directory
        // layout one probe at a time.
        try {
            $this->sandbox->resolve('../secrets.txt');
            self::fail('expected the sandbox to refuse');
        } catch (SandboxViolation $violation) {
            self::assertSame(SandboxViolation::PREFIX . '../secrets.txt', $violation->getMessage());
            self::assertStringNotContainsString($this->workspace->outer, $violation->getMessage());
        }
    }
}
