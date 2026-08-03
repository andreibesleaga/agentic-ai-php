<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Exception;

/**
 * The per-example error base. An interface rather than an abstract class so
 * each concrete error still extends the most accurate SPL exception while
 * callers keep a single type to catch:
 *
 *     catch (EcoPharmaError $e) { ... }
 */
interface EcoPharmaError extends \Throwable
{
}
