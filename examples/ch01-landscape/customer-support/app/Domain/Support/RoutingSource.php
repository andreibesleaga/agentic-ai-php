<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * Who decided the route. Printed in the transcript so a routing bug is
 * diagnosable from the output alone, without re-running anything.
 */
enum RoutingSource: string
{
    case Keywords = 'keywords';
    case Llm = 'llm';
}
