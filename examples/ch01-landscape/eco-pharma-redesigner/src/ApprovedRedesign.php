<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

/** The one material that survived the audit, and why it is defensible. */
final readonly class ApprovedRedesign
{
    public function __construct(
        public string $material,
        public string $justification,
    ) {
    }

    /** @return array{material: string, justification: string} */
    public function toArray(): array
    {
        return ['material' => $this->material, 'justification' => $this->justification];
    }
}
