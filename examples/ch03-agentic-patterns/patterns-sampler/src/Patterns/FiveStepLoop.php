<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\TraceLine;
use AgenticAi\Ch03\PatternsSampler\Tracer;

/**
 * 01 - Five-Step Loop (Sec 3.2.1).
 *
 * Scenario: a robot vacuum in a 1-D corridor of 5 cells. Cells 1 and 3 are
 * dirty; the robot starts at cell 0. Every turn runs the full cycle:
 *   scan  -> local view + position
 *   think -> the LLM picks ONE action from {left,right,clean,done} as JSON
 *   act   -> mutate the environment
 *   learn -> append {action, outcome} to memory, fed into the next prompt
 * The loop ends when isDone() sees no dirty cells. Skip "learn" and the agent
 * would keep repeating its mistakes -- the whole point of the pattern.
 */
final readonly class FiveStepLoop implements Pattern
{
    private const string SYSTEM = 'You control a 1-D robot vacuum. Reply ONLY with JSON '
        . '{"action":"left|right|clean|done"}. Clean dirty cells; say done when the corridor is clean.';

    private const array VALID_ACTIONS = ['left', 'right', 'clean', 'done'];

    public function __construct(private bool $silent = false)
    {
    }

    /**
     * Six-action optimal traversal: right, clean, right, right, clean, done.
     *
     * @return list<string>
     */
    public static function script(): array
    {
        return [
            '{"action":"right"}',
            '{"action":"clean"}',
            '{"action":"right"}',
            '{"action":"right"}',
            '{"action":"clean"}',
            '{"action":"done"}',
        ];
    }

    /**
     * @param array{pos:int,dirty:list<bool>} $env
     * @return array{pos:int,hereDirty:bool,size:int}
     */
    public static function scan(array $env): array
    {
        return [
            'pos' => $env['pos'],
            'hereDirty' => $env['dirty'][$env['pos']] === true,
            'size' => count($env['dirty']),
        ];
    }

    /** @param array{pos:int,dirty:list<bool>} $env */
    public static function isDone(array $env): bool
    {
        return !in_array(true, $env['dirty'], true);
    }

    /**
     * Apply one action, returning a short outcome string for memory.
     *
     * @param array{pos:int,dirty:list<bool>} $env
     */
    public static function applyAction(array &$env, string $action): string
    {
        switch ($action) {
            case 'left':
                $env['pos'] = max(0, $env['pos'] - 1);

                return "moved to {$env['pos']}";
            case 'right':
                $env['pos'] = min(count($env['dirty']) - 1, $env['pos'] + 1);

                return "moved to {$env['pos']}";
            case 'clean':
                if ($env['dirty'][$env['pos']]) {
                    // Rebuilt as a list: a write to one index would leave the
                    // analyser unable to prove `dirty` is still a list.
                    $env['dirty'] = array_values(array_replace($env['dirty'], [$env['pos'] => false]));

                    return "cleaned {$env['pos']}";
                }

                return "nothing to clean at {$env['pos']}";
            case 'done':
                return 'declared done';
            default:
                throw new \InvalidArgumentException("unknown action: {$action}");
        }
    }

    /**
     * Hand-written validator (the zod-analogue): action must be one of the
     * four allowed strings.
     *
     * @return array{ok:true,value:array{action:string}}|array{ok:false,error:string}
     */
    public static function parseAction(string $text): array
    {
        $decoded = Json::decode($text);
        if (!$decoded['ok']) {
            return $decoded;
        }
        $value = $decoded['value'];
        if (!is_array($value) || !isset($value['action']) || !is_string($value['action'])
            || !in_array($value['action'], self::VALID_ACTIONS, true)
        ) {
            return ['ok' => false, 'error' => 'action: expected one of left|right|clean|done'];
        }

        return ['ok' => true, 'value' => ['action' => $value['action']]];
    }

    /** @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{env: array{pos: int, dirty: list<bool>}, iterations: int, clean: bool}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $env = ['pos' => 0, 'dirty' => [false, true, false, true, false]];
        $memory = [];
        $maxIterations = 10;
        $iterations = 0;

        while (!self::isDone($env) && $iterations < $maxIterations) {
            $iterations++;
            $done = $this->turn($llm, $tracer, $env, $memory);
            if ($done) {
                break;
            }
        }

        $clean = self::isDone($env);

        return [
            'title' => '01 - Five-Step Loop (Sec 3.2.1)',
            'summary' => 'corridor ' . ($clean ? 'clean' : 'still dirty') . " after {$iterations} turn(s)",
            'lines' => $tracer->lines,
            'calls' => $iterations,
            'data' => ['env' => $env, 'iterations' => $iterations, 'clean' => $clean],
        ];
    }

    /**
     * One scan/think/act/learn cycle. Returns true when the loop should stop
     * (a parse error, or the model declaring "done").
     *
     * @param array{pos:int,dirty:list<bool>} $env
     * @param list<string> $memory
     */
    private function turn(Llm $llm, Tracer $tracer, array &$env, array &$memory): bool
    {
        $view = self::scan($env);
        $tracer->trace('scan', $view);

        $user = 'View: ' . json_encode($view) . "\n"
            . 'Memory: ' . ($memory === [] ? '(empty)' : implode(' | ', $memory));
        $res = $llm->complete(new LlmRequest(system: self::SYSTEM, user: $user, jsonMode: true));
        $parsed = self::parseAction($res->text);
        if (!$parsed['ok']) {
            $tracer->trace('think.error', $parsed['error']);

            return true;
        }
        $action = $parsed['value']['action'];
        $tracer->trace('think', ['action' => $action]);

        $outcome = self::applyAction($env, $action);
        $tracer->trace('act', $outcome);

        $memory[] = "{$action}->{$outcome}";
        $tracer->trace('learn', ['remembered' => count($memory)]);

        return $action === 'done';
    }
}
