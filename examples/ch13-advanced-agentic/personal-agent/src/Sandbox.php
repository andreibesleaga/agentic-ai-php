<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use AgenticAi\Ch13\PersonalAgent\Exception\InvalidWorkspaceException;
use AgenticAi\Ch13\PersonalAgent\Exception\SandboxViolation;

/**
 * The §13.10 security boundary: "the agent may only touch files inside this one
 * directory", as thirty lines you can read rather than a promise in a README.
 *
 * Every tool in {@see FsCapabilities} calls {@see resolve()} before it opens
 * anything, and then operates on the string {@see resolve()} returned — never
 * on the caller's. That last part is not a detail; it is what makes the rules
 * below enforceable instead of advisory.
 *
 * The rules, in the order they are applied:
 *
 * 1. **Anchor.** A relative path is joined to the workspace root, so `notes.md`
 *    means `<root>/notes.md` and never "whatever the process' CWD happens to
 *    be". An absolute path is *not* rewritten into the sandbox — it is carried
 *    forward as given, and rule 3 then decides its fate.
 * 2. **Normalise lexically.** `.` and `..` segments are collapsed *as text*,
 *    before the filesystem is consulted. Doing this first is what closes the
 *    `missing-dir/../../etc/passwd` hole: `realpath()` cannot resolve a path
 *    through a directory that does not exist, so a naive implementation falls
 *    back to a prefix check on a string that still contains `..` and waves the
 *    escape through.
 * 3. **Resolve physically, then contain.** The longest existing ancestor is put
 *    through `realpath()`, which follows symlinks, and any not-yet-existing
 *    tail is re-appended (that tail is `..`-free by rule 2, so appending is
 *    safe). The result must be the root itself or sit under `root + "/"` — the
 *    trailing separator matters, or `/srv/agent-home-backup` would pass a
 *    prefix test against `/srv/agent-home`.
 *
 * Rule 3 is the one that earns its keep. A symlink *inside* the workspace
 * pointing at `/etc` is the classic bypass, and every string-only check in the
 * world lets it through.
 *
 * Paths are POSIX here, which is also the safe default: a Windows-style
 * `C:\secrets` is not recognised as absolute, so it is anchored *into* the
 * sandbox and becomes an oddly-named file inside it rather than an escape.
 */
final readonly class Sandbox
{
    private function __construct(public string $root)
    {
    }

    /** @throws InvalidWorkspaceException when the root is missing or is not a directory */
    public static function rootedAt(string $root): self
    {
        $resolved = realpath($root);
        if ($resolved === false || !is_dir($resolved)) {
            throw InvalidWorkspaceException::notADirectory($root);
        }

        return new self($resolved);
    }

    /**
     * The absolute, symlink-resolved path this request is allowed to touch.
     *
     * The path need not exist — `write_text_file` legitimately creates files —
     * but everything above it that *does* exist is resolved and contained, so a
     * new file can only ever appear inside the workspace.
     *
     * @throws SandboxViolation when the path resolves outside the workspace
     */
    public function resolve(string $requested): string
    {
        if ($requested === '') {
            throw SandboxViolation::forEmptyPath();
        }

        $resolved = $this->physical(self::normalise($this->anchor($requested)));
        if ($resolved !== $this->root && !str_starts_with($resolved, $this->root . '/')) {
            throw SandboxViolation::forPath($requested);
        }

        return $resolved;
    }

    /** Rule 1. A relative path belongs to the workspace; an absolute one speaks for itself. */
    private function anchor(string $path): string
    {
        return str_starts_with($path, '/') ? $path : $this->root . '/' . $path;
    }

    /**
     * Rule 2. Collapse `.` and `..` textually. A `..` that would climb above
     * `/` is simply dropped, exactly as the kernel treats `/..`.
     */
    private static function normalise(string $absolute): string
    {
        $segments = [];
        foreach (explode('/', $absolute) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($segments);

                continue;
            }
            $segments[] = $segment;
        }

        return '/' . implode('/', $segments);
    }

    /**
     * Rule 3, first half. Walk up until `realpath()` succeeds — that resolves
     * every symlink in the existing part of the path — then re-attach the tail
     * that does not exist yet.
     */
    private static function physical(string $normalised): string
    {
        $missing = [];
        $probe = $normalised;

        while (($real = realpath($probe)) === false) {
            $missing[] = basename($probe);
            $parent = \dirname($probe);
            if ($parent === $probe) {
                return $normalised; // Nothing on this path exists; contain it as written.
            }
            $probe = $parent;
        }

        return $missing === [] ? $real : $real . '/' . implode('/', array_reverse($missing));
    }
}
