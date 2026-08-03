<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\TraceLine;

/**
 * Shared contract for the eight pattern demos (mirrors TS `PatternResult`/
 * `Demo` in `patterns/common.ts` and `index.ts`). Each demo class runs one
 * fixed scenario and returns a title, a one-line summary, its trace, the LLM
 * call count, and a pattern-specific `data` payload the tests assert on.
 * This interface exists solely so `bin/main.php` can call `run()` on a
 * `class-string` without PHPStan seeing `object` — it is the PHP shape of the
 * TS `Demo` interface, not a new abstraction.
 */
interface Pattern
{
    /**
     * The ordered MockLlm reply queue that reproduces this demo's offline scenario.
     *
     * @return list<string>
     */
    public static function script(): array;

    /** @return array{title:string,summary:string,lines:list<TraceLine>,calls:int,data:array<string,mixed>} */
    public function run(Llm $llm): array;
}
