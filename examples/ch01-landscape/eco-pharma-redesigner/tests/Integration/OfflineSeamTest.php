<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner\Integration;

use AgenticAi\Ch01\EcoPharmaRedesigner\Exception\InvalidAnalysisException;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\CannedModel;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GenerateRequest;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\ModelFactory;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\SafeModel;
use AgenticAi\Ch01\EcoPharmaRedesigner\Pipeline;
use AgenticAi\Ch01\EcoPharmaRedesigner\RejectedProposal;
use AgenticAi\Ch01\EcoPharmaRedesigner\Schema;
use AgenticAi\Tests\Ch01\EcoPharmaRedesigner\FailingModel;
use AgenticAi\Tests\Ch01\EcoPharmaRedesigner\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Fixtures.php';

/**
 * The three-arm LLM seam:
 *   key absent            -> the canned fixture
 *   key present, call ok  -> real Gemini
 *   key present, call dies-> the SAME canned fixture, never a crash
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class OfflineSeamTest extends TestCase
{
    private Fixtures $fixtures;

    /** @var array<string, string|null> */
    private array $previousEnv = [];

    protected function setUp(): void
    {
        $this->fixtures = new Fixtures();
        foreach ([...ModelFactory::KEY_VARS, ModelFactory::MODEL_VAR] as $name) {
            $existing = getenv($name);
            $this->previousEnv[$name] = $existing === false ? null : $existing;
            putenv($name);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->previousEnv as $name => $value) {
            putenv($value === null ? $name : $name . '=' . $value);
        }
    }

    public function testTheFactoryReplaysTheFixtureWithoutAKey(): void
    {
        $model = (new ModelFactory($this->fixtures->analysis()))->make();

        self::assertInstanceOf(CannedModel::class, $model);
        self::assertFalse($model->isLive());
    }

    #[DataProvider('provideKeyVariables')]
    public function testEitherKeyVariableFlipsThePipelineLive(string $name): void
    {
        putenv($name . '=AIza-test');

        $model = (new ModelFactory($this->fixtures->analysis()))->make();

        self::assertInstanceOf(SafeModel::class, $model);
        self::assertTrue($model->isLive());
    }

    public function testTheModelIdDefaultsToTheTypeScriptOriginals(): void
    {
        self::assertSame('gemini-2.5-flash-lite', (new ModelFactory($this->fixtures->analysis()))->model());
    }

    public function testTheModelIdCanBeOverridden(): void
    {
        putenv(ModelFactory::MODEL_VAR . '=gemini-2.5-pro');

        self::assertSame('gemini-2.5-pro', (new ModelFactory($this->fixtures->analysis()))->model());
    }

    #[DataProvider('provideSchemas')]
    public function testTheCannedModelServesEveryStageOfTheAnalysis(Schema $schema): void
    {
        $section = (new CannedModel($this->fixtures->analysis()))->generate(new GenerateRequest($schema, 'ignored'));

        self::assertNotSame([], $section);
    }

    public function testTheCannedModelRejectsAFixtureWithoutTheRequestedSection(): void
    {
        $model = new CannedModel(__DIR__ . '/../../fixtures/blister_pack.png');

        $this->expectException(InvalidAnalysisException::class);
        $model->generate(new GenerateRequest(Schema::Vision, 'ignored'));
    }

    public function testALiveFailureDegradesToTheSameFixture(): void
    {
        $canned = new CannedModel($this->fixtures->analysis());
        $safe = new SafeModel(new FailingModel(), $canned);

        $request = new GenerateRequest(Schema::Esg, 'prompt');

        self::assertSame($canned->generate($request), $safe->generate($request));
    }

    public function testAFailingKeyStillProducesTheWholeReport(): void
    {
        $pipeline = new Pipeline(new SafeModel(new FailingModel(), new CannedModel($this->fixtures->analysis())));

        $context = $pipeline->runVisionAgent('PNGBYTES', 'specs');
        $report = $pipeline->runAuditorAgent($context, $pipeline->runEsgAgent($context));

        self::assertSame('Alu-Alu cold-form laminate', $report->approvedRedesign->material);
    }

    public function testTheOfflinePipelineTellsOneCoherentStory(): void
    {
        $pipeline = new Pipeline((new ModelFactory($this->fixtures->analysis()))->make());

        $context = $pipeline->runVisionAgent((string) file_get_contents($this->fixtures->image()), 'specs');
        $proposals = $pipeline->runEsgAgent($context);
        $report = $pipeline->runAuditorAgent($context, $proposals);

        // Pulp and PP are rejected on the moisture barrier; Alu-Alu survives.
        self::assertCount(3, $proposals->proposedAlternatives);
        self::assertSame(['Molded Pulp', 'Mono-material PP blister'], array_map(
            static fn (RejectedProposal $rejected): string => $rejected->material,
            $report->rejectedProposals,
        ));
        self::assertContains($report->approvedRedesign->material, $proposals->materials());
    }

    /** @return iterable<string, array{string}> */
    public static function provideKeyVariables(): iterable
    {
        foreach (ModelFactory::KEY_VARS as $name) {
            yield $name => [$name];
        }
    }

    /** @return iterable<string, array{Schema}> */
    public static function provideSchemas(): iterable
    {
        // Listed explicitly rather than via Schema::cases(): enum case
        // constants are not a static *call*, so the ruleset stays satisfied.
        foreach ([Schema::Vision, Schema::Esg, Schema::FinalReport] as $case) {
            yield $case->value => [$case];
        }
    }
}
