<?php

declare(strict_types=1);

namespace App\Domain\Support;

use RuntimeException;

/**
 * The base of this example's typed domain exceptions. Catching this catches
 * every failure the domain itself declares — and nothing the framework throws.
 */
abstract class SupportException extends RuntimeException {}
