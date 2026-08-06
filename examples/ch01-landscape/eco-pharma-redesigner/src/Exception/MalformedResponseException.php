<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Exception;

/**
 * The hydrated Gemini response did not carry a candidate with JSON text.
 *
 * Thrown by {@see \AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GeminiModel} only,
 * where the client library's response object is narrowed back to a decoded JSON
 * object. `SafeModel` catches it (along with anything else the client can raise)
 * and degrades to the canned fixture, so this never escapes to the pipeline in a
 * normal run.
 */
final class MalformedResponseException extends \RuntimeException implements EcoPharmaError
{
}
