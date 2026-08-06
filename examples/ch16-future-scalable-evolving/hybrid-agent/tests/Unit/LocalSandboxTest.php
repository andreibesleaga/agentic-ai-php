<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Unit;

use AgenticAi\Ch16\HybridAgent\LocalSandbox;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * `LocalSandbox` behaviour — including the parts that are deliberately unsafe.
 *
 * The TypeScript suite's `sandbox.test.ts` pins the *Kubernetes* implementation's
 * host-shell-escape fix, and that implementation is out of scope for this port
 * (see the README). So these cases pin what `LocalSandbox` actually promises: a
 * working directory, a timeout, failures as values — and **no isolation at all**,
 * which is the point the book makes about it.
 *
 * Every command runs `PHP_BINARY`, never a shell utility that might be missing
 * on the machine running the suite.
 */
final class LocalSandboxTest extends TestCase
{
    #[Test]
    public function it_captures_stdout_and_a_zero_exit_code(): void
    {
        $sandbox = new LocalSandbox();

        try {
            $result = $sandbox->exec($this->php('echo "hello";'));
        } finally {
            $sandbox->close();
        }

        self::assertSame(0, $result->exitCode);
        self::assertSame('hello', trim($result->stdout));
        self::assertSame(0, $result->tokensUsed);
    }

    #[Test]
    public function a_failing_command_returns_a_result_instead_of_raising(): void
    {
        $sandbox = new LocalSandbox();

        try {
            $result = $sandbox->exec($this->php('fwrite(STDERR, "boom"); exit(3);'));
        } finally {
            $sandbox->close();
        }

        self::assertSame(3, $result->exitCode);
        self::assertStringContainsString('boom', $result->stderr);
        self::assertSame('', $result->stdout);
    }

    #[Test]
    public function commands_run_inside_a_throwaway_directory_which_close_removes(): void
    {
        $sandbox = new LocalSandbox();

        try {
            $reported = trim($sandbox->exec($this->php('echo getcwd();'))->stdout);
        } finally {
            $sandbox->close();
        }

        self::assertNotSame('', $reported);
        self::assertStringStartsWith(LocalSandbox::DIRECTORY_PREFIX, basename($reported));
        self::assertNotSame(realpath(getcwd() ?: '.'), $reported, 'the command ran in the repository, not the sandbox');
        self::assertDirectoryDoesNotExist($reported, 'close() left the sandbox directory behind');

        $sandbox->close(); // idempotent
    }

    #[Test]
    public function files_written_by_a_command_are_removed_with_the_directory(): void
    {
        $sandbox = new LocalSandbox();
        $directory = trim($sandbox->exec($this->php('file_put_contents("out.txt", "x"); echo getcwd();'))->stdout);

        self::assertFileExists($directory . '/out.txt');

        $sandbox->close();

        self::assertDirectoryDoesNotExist($directory);
    }

    #[Test]
    public function a_hanging_command_times_out_into_a_failed_result(): void
    {
        $sandbox = new LocalSandbox(0.5);

        try {
            $result = $sandbox->exec($this->php('sleep(30);'));
        } finally {
            $sandbox->close();
        }

        self::assertSame(1, $result->exitCode);
        self::assertStringContainsString('timed out', $result->stderr);
    }

    /**
     * This is the teaching point, not a bug.
     *
     * The command reaches `/bin/sh` as a string, so `&&` chains two processes
     * and the whole thing runs with the caller's own privileges. The book uses
     * this class as an example of what *not* to ship; the isolation story is a
     * pod per execution.
     */
    #[Test]
    public function the_shell_is_unhardened_on_purpose(): void
    {
        $sandbox = new LocalSandbox();

        try {
            $result = $sandbox->exec(
                $this->php('echo "first\n";') . ' && ' . $this->php('echo "second\n";'),
            );
        } finally {
            $sandbox->close();
        }

        self::assertSame(0, $result->exitCode);
        self::assertSame(['first', 'second'], preg_split('/\s+/', trim($result->stdout)));
    }

    /** A shell command that runs one line of PHP with this interpreter. */
    private function php(string $snippet): string
    {
        return escapeshellarg(\PHP_BINARY) . ' -r ' . escapeshellarg($snippet);
    }
}
