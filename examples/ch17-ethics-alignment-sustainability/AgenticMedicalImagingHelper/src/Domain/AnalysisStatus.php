<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * Whether one image produced an analysis or a recorded failure.
 *
 * There is no third case on purpose: a failure is *data*, not an exception, so
 * one unreadable file cannot abort a patient's whole series. The JSON values
 * are the TypeScript union's, so the output files stay byte-compatible.
 */
enum AnalysisStatus: string
{
    case Success = 'success';
    case Error = 'error';
}
