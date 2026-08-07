<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner\Unit;

use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GenerateRequest;
use AgenticAi\Ch01\EcoPharmaRedesigner\Pipeline;
use AgenticAi\Ch01\EcoPharmaRedesigner\Schema;
use AgenticAi\Ch01\EcoPharmaRedesigner\VisionOutput;
use AgenticAi\Tests\Ch01\EcoPharmaRedesigner\StubModel;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Fixtures.php';

/**
 * The three agent stages. Includes the two cases the TypeScript
 * `tests/pipeline.test.ts` carries — "ESGAgent generates proposals based on
 * context" and "AuditorAgent successfully rejects invalid materials" — plus
 * prompt-fidelity coverage the original lacks.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class PipelineTest extends TestCase
{
    private const array VISION = [
        'currentMaterials' => ['PVC', 'Foil'],
        'chemicalConstraints' => ['Moisture Barrier'],
    ];

    private const array ESG = [
        'proposedAlternatives' => [
            ['material' => 'Molded Pulp', 'reasoning' => 'Eco', 'sustainabilityScore' => 9],
        ],
    ];

    private const array REPORT = [
        'originalState' => ['currentMaterials' => [], 'chemicalConstraints' => []],
        'rejectedProposals' => [
            ['material' => 'Molded Pulp', 'rejectionReason' => 'No moisture barrier'],
        ],
        'approvedRedesign' => ['material' => 'Alu-Alu', 'justification' => 'Maintains barrier'],
    ];

    public function testTheVisionAgentReturnsTypedMaterialsAndConstraints(): void
    {
        $context = $this->pipeline()->runVisionAgent('PNGBYTES', 'Amoxicillin 500mg.');

        self::assertSame(['PVC', 'Foil'], $context->currentMaterials);
        self::assertSame(['Moisture Barrier'], $context->chemicalConstraints);
    }

    public function testTheVisionAgentSendsTheImageAsAnInlinePart(): void
    {
        $model = $this->model();
        (new Pipeline($model))->runVisionAgent('PNGBYTES', 'Amoxicillin 500mg.');

        self::assertSame('PNGBYTES', $model->requests()[0]->image);
        self::assertSame(Schema::Vision, $model->requests()[0]->schema);
    }

    public function testTheVisionPromptCarriesTheDrugSpecsVerbatim(): void
    {
        $model = $this->model();
        (new Pipeline($model))->runVisionAgent('PNGBYTES', 'Keep below 25C.');

        self::assertSame(
            'Extract the materials from this packaging image. Also extract the key chemical '
            . 'constraints from these specs: Keep below 25C.',
            $model->promptFor(Schema::Vision),
        );
    }

    public function testTheEsgAgentGeneratesProposalsBasedOnContext(): void
    {
        $proposals = $this->pipeline()->runEsgAgent(new VisionOutput(['PVC', 'Foil'], ['Moisture Barrier']));

        self::assertNotSame([], $proposals->proposedAlternatives);
        self::assertSame('Molded Pulp', $proposals->proposedAlternatives[0]->material);
        self::assertSame(9.0, $proposals->proposedAlternatives[0]->sustainabilityScore);
    }

    public function testTheEsgAgentSeesOnlyTheVisionAgentsMaterials(): void
    {
        $model = $this->model();
        (new Pipeline($model))->runEsgAgent(new VisionOutput(['PVC', 'Foil'], ['Moisture Barrier']));

        self::assertSame(
            'Given these current materials: PVC, Foil. Propose 3 highly sustainable alternative packaging materials.',
            $model->promptFor(Schema::Esg),
        );
        self::assertNull($model->requests()[0]->image, 'only the vision agent is multimodal');
    }

    public function testTheAuditorAgentRejectsInvalidMaterials(): void
    {
        $pipeline = $this->pipeline();
        $context = new VisionOutput(['PVC'], ['Moisture Barrier']);
        $report = $pipeline->runAuditorAgent($context, $pipeline->runEsgAgent($context));

        self::assertSame('Molded Pulp', $report->rejectedProposals[0]->material);
        self::assertSame('No moisture barrier', $report->rejectedProposals[0]->rejectionReason);
        self::assertSame('Alu-Alu', $report->approvedRedesign->material);
    }

    public function testTheAuditorPromptCarriesTheConstraintsAndTheProposalJson(): void
    {
        $model = $this->model();
        $pipeline = new Pipeline($model);
        $context = new VisionOutput(['PVC'], ['Moisture Barrier', 'Below 25C']);
        $pipeline->runAuditorAgent($context, $pipeline->runEsgAgent($context));

        $prompt = $model->promptFor(Schema::FinalReport);

        self::assertStringContainsString('You are an FDA Auditor.', $prompt);
        self::assertStringContainsString('Drug Constraints: Moisture Barrier, Below 25C.', $prompt);
        self::assertStringContainsString(
            '[{"material":"Molded Pulp","reasoning":"Eco","sustainabilityScore":9}]',
            $prompt,
            'a whole-number score serialises as 9, matching JSON.stringify',
        );
        self::assertStringContainsString('Output the final approved redesign.', $prompt);
    }

    public function testTheThreeStagesChainEndToEnd(): void
    {
        $model = $this->model();
        $pipeline = new Pipeline($model);

        $context = $pipeline->runVisionAgent('PNGBYTES', 'specs');
        $report = $pipeline->runAuditorAgent($context, $pipeline->runEsgAgent($context));

        self::assertCount(3, $model->requests(), 'vision -> ESG -> auditor, exactly three calls');
        self::assertSame(
            [Schema::Vision, Schema::Esg, Schema::FinalReport],
            array_map(static fn (GenerateRequest $request): Schema => $request->schema, $model->requests()),
        );
        self::assertSame('Alu-Alu', $report->approvedRedesign->material);
    }

    private function model(): StubModel
    {
        return new StubModel([
            Schema::Vision->value => self::VISION,
            Schema::Esg->value => self::ESG,
            Schema::FinalReport->value => self::REPORT,
        ]);
    }

    private function pipeline(): Pipeline
    {
        return new Pipeline($this->model());
    }
}
