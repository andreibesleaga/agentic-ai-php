<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch06\ExperienceBuffer\Support;

/**
 * A throwaway directory under the system temp dir. Every artifact these tests
 * write lands here and nowhere near the repository tree.
 */
final readonly class TempDir
{
    public string $path;

    public function __construct(string $prefix = 'ch06-test-')
    {
        $this->path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $prefix . bin2hex(random_bytes(6));
        mkdir($this->path, 0o777, true);
    }

    public function file(string $name = 'buffer.json'): string
    {
        return $this->path . DIRECTORY_SEPARATOR . $name;
    }

    public function remove(): void
    {
        foreach (glob($this->path . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->path);
    }
}
