<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Runs the model's command through the host shell inside a throwaway directory.
 *
 * ## SECURITY — READ THIS BEFORE COPYING ANYTHING BELOW
 *
 * `LocalSandbox` is **intentionally unhardened**, and the book uses it as a
 * teaching example of what *not* to ship. `proc_open()` is handed a command
 * *string*, so `/bin/sh` interprets it: pipes, `$(…)`, backticks, `&&` and `$VAR`
 * all expand. The process runs as the user who started PHP, with that user's
 * network, environment and file system. The only two things this class changes
 * are the working directory (a fresh temp dir) and a wall-clock timeout. A model
 * that emits `rm -rf ~` gets exactly what it asked for.
 *
 * That is deliberate and must stay that way. "Fixing" it — an argv array, an
 * allowlist, a chroot — would delete the point §16.7 is making: a working
 * directory is not a sandbox, and the isolation story is a **pod per
 * execution**, not a cleverer local exec. Swapping this class for one is a
 * constructor change, because the orchestrator only ever sees
 * {@see AgentSandbox}.
 *
 * It exists so the demo runs on any laptop with no cluster attached.
 *
 * Hand-written rather than delegated to a process library: the raw
 * `proc_open()` boundary — the shell string, the pipes, the kill on timeout — is
 * exactly what the chapter is asking the reader to look at.
 */
final class LocalSandbox implements AgentSandbox
{
    public const float DEFAULT_TIMEOUT_SECONDS = 15.0;

    /** Prefix of the per-run directory, so a stray `/tmp` entry is identifiable. */
    public const string DIRECTORY_PREFIX = 'hybrid-agent-';

    /** How long `stream_select()` waits before the deadline is re-checked. */
    private const int TICK_MICROSECONDS = 20_000;

    private const int CHUNK_BYTES = 65_536;

    private ?string $directory = null;

    public function __construct(
        private readonly float $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
    ) {
    }

    public function exec(string $command): SandboxExecResult
    {
        $pipes = [];
        // A command *string*, not an argv array: the host shell is the whole
        // point of this class. See the class docblock before copying it.
        $process = @proc_open(
            $command,
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->workingDirectory(),
        );

        if (!is_resource($process)) {
            return new SandboxExecResult('', 'could not start command: ' . $command, 1);
        }

        return $this->pump($process, $pipes);
    }

    /** Remove the throwaway directory. Safe to call twice. */
    public function close(): void
    {
        if ($this->directory === null) {
            return;
        }

        foreach ((array) glob($this->directory . '/*') as $entry) {
            if (is_string($entry) && is_file($entry)) {
                @unlink($entry);
            }
        }
        @rmdir($this->directory);
        $this->directory = null;
    }

    /**
     * Read both pipes until they close or the deadline passes.
     *
     * `hrtime()` is a monotonic *duration*, not a clock reading: nothing here is
     * formatted, stored or asserted on, so the house rule about injecting a
     * clock does not apply — a timeout has to measure real elapsed time.
     *
     * @param resource                    $process
     * @param array<int, resource> $pipes
     */
    private function pump($process, array $pipes): SandboxExecResult
    {
        $captured = [1 => '', 2 => ''];
        $deadline = hrtime(true) + (int) ($this->timeoutSeconds * 1_000_000_000);

        foreach ($pipes as $pipe) {
            stream_set_blocking($pipe, false);
        }

        while ($pipes !== []) {
            if (hrtime(true) >= $deadline) {
                return $this->kill($process, $pipes, $captured[1]);
            }

            $ready = $pipes;
            $write = [];
            $except = [];
            if (@stream_select($ready, $write, $except, 0, self::TICK_MICROSECONDS) === false) {
                break;
            }

            $pipes = $this->drain($ready, $pipes, $captured);
        }

        return new SandboxExecResult($captured[1], $captured[2], $this->reap($process, $pipes));
    }

    /**
     * Append whatever is readable, closing pipes that hit EOF.
     *
     * @param array<int, resource>                 $ready
     * @param array<int, resource> $pipes
     * @param array<int, string>                   $captured
     *
     * @return array<int, resource> the pipes still open
     */
    private function drain(array $ready, array $pipes, array &$captured): array
    {
        foreach ($ready as $key => $pipe) {
            $chunk = fread($pipe, self::CHUNK_BYTES);
            if (is_string($chunk) && $chunk !== '') {
                $captured[$key] .= $chunk;
                continue;
            }
            if ($chunk === false || feof($pipe)) {
                fclose($pipe);
                unset($pipes[$key]);
            }
        }

        return $pipes;
    }

    /**
     * The timeout branch: terminate the child, keep what it managed to say.
     *
     * @param resource                             $process
     * @param array<int, resource> $pipes
     */
    private function kill($process, array $pipes, string $stdout): SandboxExecResult
    {
        // 9 = SIGKILL, spelled numerically so this does not need ext-pcntl.
        proc_terminate($process, 9);
        $this->reap($process, $pipes);

        return new SandboxExecResult($stdout, sprintf('timed out after %ss', $this->timeoutSeconds), 1);
    }

    /**
     * @param resource                             $process
     * @param array<int, resource> $pipes
     */
    private function reap($process, array $pipes): int
    {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }

        return proc_close($process);
    }

    /** Created lazily, so a sandbox that is never used leaves nothing behind. */
    private function workingDirectory(): string
    {
        if ($this->directory === null) {
            $path = sys_get_temp_dir() . '/' . self::DIRECTORY_PREFIX . bin2hex(random_bytes(6));
            mkdir($path, 0o700, true);
            $this->directory = $path;
        }

        return $this->directory;
    }
}
