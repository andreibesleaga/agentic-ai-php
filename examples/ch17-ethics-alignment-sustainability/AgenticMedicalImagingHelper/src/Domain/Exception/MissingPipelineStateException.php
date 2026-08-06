<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception;

use LogicException;

/**
 * A graph node was handed a workflow state that was never seeded.
 *
 * A wiring mistake, not a runtime condition — hence `LogicException`, and hence
 * loud rather than degraded: unlike a provider outage or an unreadable image,
 * there is no sensible half-report to produce from it.
 */
final class MissingPipelineStateException extends LogicException implements MedicalImagingError
{
}
