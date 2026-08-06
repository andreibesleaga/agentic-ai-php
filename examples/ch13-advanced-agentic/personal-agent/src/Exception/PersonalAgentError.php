<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Exception;

/**
 * The per-example error base, so a caller can catch "something this agent
 * decided" without also catching a `TypeError` from a library:
 *
 *     catch (PersonalAgentError $error) { … }
 *
 * It is an *interface* rather than an abstract class so each concrete error
 * still extends the most accurate SPL exception, and the inheritance chain
 * stays one level shallower — which is what this repository's PHPMD ruleset
 * enforces.
 */
interface PersonalAgentError extends \Throwable
{
}
