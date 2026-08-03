<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * The interpreter facts the report needs, as data rather than as a call to
 * `PHP_VERSION` / `get_loaded_extensions()`.
 *
 * That indirection is the whole reason the tests are deterministic: a test can
 * describe a PHP 8.1 box with no `curl` without owning one. `bin/main.php` is
 * the single place that reads the real interpreter.
 */
final readonly class Runtime
{
    /** @param list<string> $extensions names as reported by `get_loaded_extensions()` */
    public function __construct(
        public string $version,
        public array $extensions = [],
    ) {
    }

    public function hasExtension(string $name): bool
    {
        return in_array($name, $this->extensions, true);
    }

    /** `version_compare` handles "8.3.29" vs "8.3" the way a human expects. */
    public function isAtLeast(string $floor): bool
    {
        return version_compare($this->version, $floor, '>=');
    }
}
