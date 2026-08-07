<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Integration;

use PHPUnit\Framework\TestCase;

/**
 * The vendoring invariant, enforced rather than merely documented.
 *
 * Chapter 7 carries its own copy of Chapter 6's `ExperienceBuffer` and its
 * collaborators — a deliberate copy, not an import across examples and not a
 * Composer path repository, so each example stays self-contained. That is
 * exactly what the TypeScript companion does with `buffer.ts`.
 *
 * A copy is only honest if it stays a copy. Every vendored file must be
 * **identical to its Chapter 6 original apart from the one `namespace` line**
 * that PSR-4 forces to differ. The TypeScript pair drifted by two comment
 * lines; this test is what stops the same thing happening here.
 *
 * `rector.php` also skips ch07's `ExperienceBuffer.php` so an automated
 * modernisation cannot rewrite one copy and not the other.
 */
final class VendoredBufferTest extends TestCase
{
    private const string ORIGIN = __DIR__ . '/../../../../ch06-memory-patterns/experience-buffer/src';
    private const string VENDORED = __DIR__ . '/../../src';

    private const string ORIGIN_NAMESPACE = 'namespace AgenticAi\Ch06\ExperienceBuffer;';
    private const string VENDORED_NAMESPACE = 'namespace AgenticAi\Ch07\ValidationReasoningLoop;';

    /** @return list<string> the ch06 file names that must exist here too */
    private static function vendoredFiles(): array
    {
        $files = glob(self::ORIGIN . '/*.php');
        self::assertIsArray($files);
        self::assertNotEmpty($files, 'the ch06 source directory should not be empty');

        return array_map(basename(...), $files);
    }

    public function testEveryChapter6SourceFileIsVendoredHere(): void
    {
        foreach (self::vendoredFiles() as $name) {
            self::assertFileExists(self::VENDORED . '/' . $name, "ch06's {$name} is not vendored into ch07");
        }
    }

    public function testEachVendoredFileDiffersFromItsOriginalOnlyByTheNamespaceLine(): void
    {
        foreach (self::vendoredFiles() as $name) {
            $origin = (string) file_get_contents(self::ORIGIN . '/' . $name);
            $vendored = (string) file_get_contents(self::VENDORED . '/' . $name);

            self::assertSame(
                str_replace(self::ORIGIN_NAMESPACE, self::VENDORED_NAMESPACE, $origin),
                $vendored,
                "{$name} has drifted from its ch06 original — re-copy it (only the namespace line may differ)",
            );
        }
    }

    public function testTheVendoredCopyReallyDeclaresTheChapter7Namespace(): void
    {
        // Guards the degenerate way the test above could pass: a copy that is
        // byte-identical because nobody changed the namespace at all.
        $buffer = (string) file_get_contents(self::VENDORED . '/ExperienceBuffer.php');

        self::assertStringContainsString(self::VENDORED_NAMESPACE, $buffer);
        self::assertStringNotContainsString(self::ORIGIN_NAMESPACE, $buffer);
    }
}
