<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * The safety notice, and the teaching point of Chapter 17 in one constant.
 *
 * It is printed on every report, embedded at the end of every prompt, and
 * carried as a mandatory field by every output value object. The TypeScript
 * original enforces that at the type level (`disclaimer` is non-optional);
 * here the constructor default on {@see ImageAnalysis}, {@see SeriesSummary}
 * and {@see TemporalAnalysis} makes an output without one unconstructable.
 *
 * The text is **byte-identical** to the TypeScript original's `DISCLAIMER` and
 * to the Python port's. Do not shorten, soften or reword it; the disclaimer
 * tests exist to make an accidental edit fail loudly rather than ship.
 */
final class Disclaimer
{
    public const string TEXT =
        '⚠️ DISCLAIMER: This analysis is AI-generated for educational and informational purposes only. '
        . 'It is NOT a substitute for professional medical diagnosis or treatment. '
        . 'All findings must be reviewed by a qualified healthcare professional before any clinical '
        . 'decision is made.';
}
