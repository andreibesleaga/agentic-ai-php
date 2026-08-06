<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Architecture;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\GeminiClient;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\GeminiAnalysisClient;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\FakeGeminiClient;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use SplFileInfo;

/**
 * The clean-architecture rule, as a test.
 *
 * Chapter 17's teaching point is that this system's structure is inspectable, so
 * the structure gets asserted rather than described. Three properties:
 *
 * 1. **Dependencies point inward only.** `Domain/` imports nothing outside
 *    itself — no framework, no I/O, no clock, no environment. `Application/`
 *    imports only `Domain/`. `Workflow/` is the only package that knows NeuronAI
 *    exists; `Infrastructure/Gemini` the only one that knows the Gemini SDK does.
 * 2. **Both `GeminiClient` implementations really match the port**, so the fake
 *    the end-to-end tests inject cannot silently drift from the real client.
 * 3. **Every source file is strict.**
 *
 * The imports are read out of the source text rather than resolved at runtime,
 * so an accidental outward dependency is caught even when it would have worked.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — one architectural rule per
 * test; merging them would report a single failure for several broken rules.
 */
final class LayeringTest extends TestCase
{
    private const string SRC = __DIR__ . '/../../src';

    private const string OWN_ROOT = 'AgenticAi\\Ch17\\AgenticMedicalImagingHelper\\';

    /** @return list<string> the fully-qualified names a file imports */
    private function importsOf(string $file): array
    {
        $source = (string) file_get_contents($file);
        preg_match_all('/^use\s+(?:function\s+|const\s+)?([^\s;]+)/m', $source, $matches);

        /** @var list<string> $imports */
        $imports = $matches[1];

        return $imports;
    }

    /** @return list<string> every PHP file under `src/<layer>` */
    private function filesIn(string $layer): array
    {
        $base = self::SRC . DIRECTORY_SEPARATOR . $layer;
        $files = [];
        $walker = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($walker as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * PHP's own root-namespace types are not a dependency in the sense this
     * test cares about — `RuntimeException` and `Throwable` ship with the
     * language, carry no I/O and pull nothing in. Everything else must be the
     * domain itself.
     *
     * @var list<string>
     */
    private const array LANGUAGE_TYPES = ['Throwable', 'RuntimeException', 'LogicException', 'Stringable'];

    public function testTheDomainImportsNothingOutsideItself(): void
    {
        foreach ($this->filesIn('Domain') as $file) {
            foreach ($this->importsOf($file) as $import) {
                if (in_array($import, self::LANGUAGE_TYPES, true)) {
                    continue;
                }
                self::assertStringStartsWith(
                    self::OWN_ROOT . 'Domain\\',
                    $import,
                    basename($file) . ' reaches outward to ' . $import,
                );
            }
        }
    }

    public function testTheDomainDependsOnNoVendorPackage(): void
    {
        foreach ($this->filesIn('Domain') as $file) {
            $vendor = array_filter(
                $this->importsOf($file),
                static fn (string $i): bool => str_contains($i, '\\') && !str_starts_with($i, self::OWN_ROOT),
            );

            self::assertSame([], array_values($vendor), basename($file) . ' imports a vendor namespace');
        }
    }

    #[DataProvider('bannedInTheDomain')]
    public function testTheDomainHasNoIoNoClockAndNoEnvironment(string $needle): void
    {
        foreach ($this->filesIn('Domain') as $file) {
            self::assertStringNotContainsString(
                $needle,
                (string) file_get_contents($file),
                basename($file) . ' uses ' . $needle,
            );
        }
    }

    /** @return iterable<string, array{string}> */
    public static function bannedInTheDomain(): iterable
    {
        yield 'file reads' => ['file_get_contents'];
        yield 'file writes' => ['file_put_contents'];
        yield 'directory listing' => ['scandir'];
        yield 'the wall clock' => ['DateTimeImmutable'];
        yield 'time()' => ['time()'];
        yield 'randomness' => ['random_bytes'];
        yield 'the environment' => ['getenv'];
        yield 'superglobals' => ['$_ENV'];
        yield 'output' => ['echo '];
    }

    public function testTheApplicationLayerImportsOnlyTheDomain(): void
    {
        foreach ($this->filesIn('Application') as $file) {
            foreach ($this->importsOf($file) as $import) {
                self::assertStringStartsWith(
                    self::OWN_ROOT . 'Domain\\',
                    $import,
                    basename($file) . ' reaches sideways or outward to ' . $import,
                );
            }
        }
    }

    public function testTheApplicationLayerKnowsNoFrameworkAndNoSdk(): void
    {
        foreach ($this->filesIn('Application') as $file) {
            $imports = implode(' ', $this->importsOf($file));

            self::assertStringNotContainsString('NeuronAI', $imports, basename($file));
            self::assertStringNotContainsString('Gemini\\', $imports, basename($file));
        }
    }

    public function testOnlyTheWorkflowLayerKnowsNeuronAi(): void
    {
        $importers = [];
        foreach (['Domain', 'Application', 'Infrastructure', 'Workflow', 'Cli'] as $layer) {
            foreach ($this->filesIn($layer) as $file) {
                if (str_contains(implode(' ', $this->importsOf($file)), 'NeuronAI\\')) {
                    $importers[] = $layer;
                }
            }
        }

        self::assertSame(['Workflow'], array_values(array_unique($importers)));
    }

    public function testOnlyTheGeminiInfrastructureKnowsTheGeminiSdk(): void
    {
        $importers = [];
        foreach (['Domain', 'Application', 'Infrastructure', 'Workflow', 'Cli'] as $layer) {
            foreach ($this->filesIn($layer) as $file) {
                $imports = $this->importsOf($file);
                $usesSdk = array_filter(
                    $imports,
                    static fn (string $i): bool => $i === 'Gemini' || str_starts_with($i, 'Gemini\\'),
                );
                if ($usesSdk !== []) {
                    $importers[] = str_replace(self::SRC . DIRECTORY_SEPARATOR, '', dirname($file));
                }
            }
        }

        self::assertSame(['Infrastructure/Gemini'], array_values(array_unique($importers)));
    }

    public function testTheWorkflowLayerNeverReachesIntoInfrastructure(): void
    {
        // The graph adapter holds ports and use cases, never a concrete adapter.
        foreach ($this->filesIn('Workflow') as $file) {
            foreach ($this->importsOf($file) as $import) {
                self::assertStringNotContainsString(
                    self::OWN_ROOT . 'Infrastructure',
                    $import,
                    basename($file) . ' reaches into Infrastructure',
                );
            }
        }
    }

    #[DataProvider('portMethods')]
    public function testBothClientImplementationsMatchThePort(string $method): void
    {
        $expected = $this->signatureOf(new ReflectionMethod(GeminiClient::class, $method));

        foreach ([GeminiAnalysisClient::class, FakeGeminiClient::class] as $implementation) {
            self::assertSame(
                $expected,
                $this->signatureOf(new ReflectionMethod($implementation, $method)),
                $implementation . '::' . $method,
            );
        }
    }

    /** @return iterable<string, array{string}> */
    public static function portMethods(): iterable
    {
        yield 'analyzeImage' => ['analyzeImage'];
        yield 'synthesizeSeries' => ['synthesizeSeries'];
        yield 'analyzeEvolution' => ['analyzeEvolution'];
    }

    private function signatureOf(ReflectionMethod $method): string
    {
        $parameters = array_map(
            static fn (\ReflectionParameter $p): string => (string) $p->getType() . ' $' . $p->getName(),
            $method->getParameters(),
        );

        return implode(', ', $parameters) . ' : ' . (string) $method->getReturnType();
    }

    public function testThePortIsSatisfiedByTheRealClient(): void
    {
        self::assertTrue((new ReflectionClass(GeminiAnalysisClient::class))->implementsInterface(GeminiClient::class));
        self::assertTrue((new ReflectionClass(FakeGeminiClient::class))->implementsInterface(GeminiClient::class));
    }

    public function testEverySourceFileDeclaresStrictTypes(): void
    {
        foreach (['Domain', 'Application', 'Infrastructure', 'Workflow', 'Cli'] as $layer) {
            foreach ($this->filesIn($layer) as $file) {
                self::assertStringContainsString(
                    'declare(strict_types=1);',
                    (string) file_get_contents($file),
                    basename($file),
                );
            }
        }
    }

    public function testEveryDomainValueObjectIsFinal(): void
    {
        foreach ($this->filesIn('Domain') as $file) {
            $source = (string) file_get_contents($file);
            if (str_contains($source, 'interface ') || str_contains($source, 'abstract class ')) {
                continue;
            }
            self::assertMatchesRegularExpression(
                '/(final (readonly )?class|enum) /',
                $source,
                basename($file) . ' is neither final nor an enum',
            );
        }
    }
}
