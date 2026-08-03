<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner\Unit;

use AgenticAi\Ch01\EcoPharmaRedesigner\Exception\InvalidAnalysisException;
use AgenticAi\Ch01\EcoPharmaRedesigner\SchemaParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The structured-output boundary — the hand-written stand-in for zod. The
 * teaching point is that a malformed model response fails *at the seam*, with
 * the offending field named, rather than downstream.
 */
final class SchemaParserTest extends TestCase
{
    private SchemaParser $parser;

    protected function setUp(): void
    {
        $this->parser = new SchemaParser();
    }

    public function testItParsesAValidVisionOutput(): void
    {
        $vision = $this->parser->visionOutput([
            'currentMaterials' => ['PVC'],
            'chemicalConstraints' => ['Moisture Barrier'],
        ]);

        self::assertSame(['PVC'], $vision->currentMaterials);
        self::assertSame(['Moisture Barrier'], $vision->chemicalConstraints);
    }

    public function testItAcceptsAnIntegerScoreAsAFloat(): void
    {
        $esg = $this->parser->esgOutput([
            'proposedAlternatives' => [['material' => 'Pulp', 'reasoning' => 'Eco', 'sustainabilityScore' => 9]],
        ]);

        // zod's `z.number()` is not integer-only, so neither is this.
        self::assertSame(9.0, $esg->proposedAlternatives[0]->sustainabilityScore);
    }

    public function testItParsesAFullFinalReport(): void
    {
        $report = $this->parser->finalReport([
            'originalState' => ['currentMaterials' => ['PVC'], 'chemicalConstraints' => ['Dry']],
            'rejectedProposals' => [['material' => 'Pulp', 'rejectionReason' => 'Hygroscopic']],
            'approvedRedesign' => ['material' => 'Alu-Alu', 'justification' => 'Barrier'],
        ]);

        self::assertSame(['PVC'], $report->originalState->currentMaterials);
        self::assertSame('Hygroscopic', $report->rejectedProposals[0]->rejectionReason);
        self::assertSame('Alu-Alu', $report->approvedRedesign->material);
    }

    public function testItAcceptsAReportWithNothingRejected(): void
    {
        $report = $this->parser->finalReport([
            'originalState' => ['currentMaterials' => [], 'chemicalConstraints' => []],
            'rejectedProposals' => [],
            'approvedRedesign' => ['material' => 'Alu-Alu', 'justification' => 'Barrier'],
        ]);

        self::assertSame([], $report->rejectedProposals);
    }

    public function testAParsedReportRoundTripsBackToTheSameJsonShape(): void
    {
        $raw = [
            'originalState' => ['currentMaterials' => ['PVC'], 'chemicalConstraints' => ['Dry']],
            'rejectedProposals' => [['material' => 'Pulp', 'rejectionReason' => 'Hygroscopic']],
            'approvedRedesign' => ['material' => 'Alu-Alu', 'justification' => 'Barrier'],
        ];

        self::assertSame($raw, $this->parser->finalReport($raw)->toArray());
    }

    #[DataProvider('provideMalformedVision')]
    public function testItRejectsAMalformedVisionOutput(mixed $raw, string $expectedField): void
    {
        $this->expectException(InvalidAnalysisException::class);
        $this->expectExceptionMessageMatches('/' . preg_quote($expectedField, '/') . '/');

        $this->parser->visionOutput($raw);
    }

    #[DataProvider('provideMalformedEsg')]
    public function testItRejectsAMalformedEsgOutput(mixed $raw): void
    {
        $this->expectException(InvalidAnalysisException::class);

        $this->parser->esgOutput($raw);
    }

    #[DataProvider('provideMalformedReport')]
    public function testItRejectsAMalformedFinalReport(mixed $raw): void
    {
        $this->expectException(InvalidAnalysisException::class);

        $this->parser->finalReport($raw);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function provideMalformedVision(): iterable
    {
        yield 'not an object' => ['nope', 'VisionOutput'];
        yield 'materials missing' => [['chemicalConstraints' => []], 'currentMaterials'];
        yield 'materials not a list' => [['currentMaterials' => 'PVC', 'chemicalConstraints' => []], 'currentMaterials'];
        yield 'a material is a number' => [
            ['currentMaterials' => [7], 'chemicalConstraints' => []],
            'currentMaterials[0]',
        ];
        yield 'constraints missing' => [['currentMaterials' => []], 'chemicalConstraints'];
    }

    /** @return iterable<string, array{mixed}> */
    public static function provideMalformedEsg(): iterable
    {
        yield 'not an object' => [42];
        yield 'alternatives missing' => [[]];
        yield 'alternative is a scalar' => [['proposedAlternatives' => ['Pulp']]];
        yield 'score is a string' => [[
            'proposedAlternatives' => [['material' => 'Pulp', 'reasoning' => 'Eco', 'sustainabilityScore' => 'nine']],
        ]];
        yield 'reasoning missing' => [[
            'proposedAlternatives' => [['material' => 'Pulp', 'sustainabilityScore' => 9]],
        ]];
    }

    /** @return iterable<string, array{mixed}> */
    public static function provideMalformedReport(): iterable
    {
        yield 'not an object' => [null];
        yield 'originalState missing' => [[
            'rejectedProposals' => [],
            'approvedRedesign' => ['material' => 'A', 'justification' => 'B'],
        ]];
        yield 'approvedRedesign missing' => [[
            'originalState' => ['currentMaterials' => [], 'chemicalConstraints' => []],
            'rejectedProposals' => [],
        ]];
        yield 'rejection reason missing' => [[
            'originalState' => ['currentMaterials' => [], 'chemicalConstraints' => []],
            'rejectedProposals' => [['material' => 'Pulp']],
            'approvedRedesign' => ['material' => 'A', 'justification' => 'B'],
        ]];
    }
}
