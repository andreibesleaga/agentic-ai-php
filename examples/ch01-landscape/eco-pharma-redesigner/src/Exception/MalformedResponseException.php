<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Exception;

/**
 * The Gemini wire payload did not carry a candidate with JSON text.
 *
 * Thrown at the HTTP boundary only. `SafeModel` catches it (along with anything
 * else the transport can raise) and degrades to the canned fixture, so this
 * never escapes to the pipeline in a normal run.
 */
final class MalformedResponseException extends \RuntimeException implements EcoPharmaError
{
}
