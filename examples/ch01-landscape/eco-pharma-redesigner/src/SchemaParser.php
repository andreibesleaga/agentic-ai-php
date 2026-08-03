<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

/**
 * The structured-output boundary — the PHP stand-in for zod (port of the
 * validation half of `src/schemas.ts`).
 *
 * The value of this example is not the three agents; it is that **nothing
 * crosses between them untyped**. Gemini is already constrained at generation
 * time by {@see Schema::responseSchema()}; this class validates again on the way
 * back, because a schema the provider promises to honour is not the same as a
 * schema your code can rely on.
 *
 * Hand-written validators are the deliberate simple choice: no new dependency,
 * and a reader can see exactly which field failed and why.
 */
final readonly class SchemaParser
{
    public function __construct(
        private JsonShape $shape = new JsonShape(),
        private ReportParser $reports = new ReportParser(),
    ) {
    }

    public function visionOutput(mixed $raw, string $where = 'VisionOutput'): VisionOutput
    {
        $object = $this->shape->object($raw, $where);

        return new VisionOutput(
            currentMaterials: $this->shape->textList($object, 'currentMaterials', $where),
            chemicalConstraints: $this->shape->textList($object, 'chemicalConstraints', $where),
        );
    }

    public function esgOutput(mixed $raw): EsgOutput
    {
        $object = $this->shape->object($raw, 'EsgOutput');

        $proposals = [];
        foreach ($this->shape->objectList($object, 'proposedAlternatives', 'EsgOutput') as $index => $item) {
            $where = "EsgOutput.proposedAlternatives[{$index}]";
            $proposals[] = new Proposal(
                material: $this->shape->text($item, 'material', $where),
                reasoning: $this->shape->text($item, 'reasoning', $where),
                sustainabilityScore: $this->shape->number($item, 'sustainabilityScore', $where),
            );
        }

        return new EsgOutput($proposals);
    }

    public function finalReport(mixed $raw): FinalReport
    {
        $object = $this->shape->object($raw, 'FinalReport');

        return $this->reports->parse(
            $this->visionOutput($object['originalState'] ?? null, 'FinalReport.originalState'),
            $object,
        );
    }
}
