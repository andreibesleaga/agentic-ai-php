<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\TraceLine;
use AgenticAi\Ch03\PatternsSampler\Tracer;

/**
 * 03 - Tool Use & ACI (Sec 3.3.2).
 *
 * Scenario: "How many seconds are in 3.5 weeks?" Two tools live in a registry:
 * `convert_units` and `calculator`, each with its own hand-written arg
 * validator (the manual substitute for a zod schema). The model emits
 * {kind:"tool", tool, args} JSON; the Agent-Computer Interface boundary
 * validates the args against the tool's rules. The mock's FIRST call is
 * deliberately invalid (`weeks` passed as the string "3.5") -- the typed error
 * is fed back (digital common sense), the retry is valid, and the final
 * answer is returned. This boundary is exactly what MCP standardises in Ch12.
 */
final readonly class ToolUse implements Pattern
{
    private const string SYSTEM = 'Answer the question using tools. Tools: '
        . "convert_units({weeks:number})->seconds, calculator({a:number,b:number,op:'+|-|*|/'}). "
        . 'Reply ONLY JSON: {"kind":"tool","tool":name,"args":{...}} or {"kind":"final","answer":string}. '
        . 'If a tool returns an error, correct the args and try again.';

    public function __construct(private bool $silent = false)
    {
    }

    /** @return list<string> */
    public static function script(): array
    {
        return [
            // first call -- invalid: weeks is a string
            '{"kind":"tool","tool":"convert_units","args":{"weeks":"3.5"}}',
            // retry -- valid
            '{"kind":"tool","tool":"convert_units","args":{"weeks":3.5}}',
            // final answer, grounded in the tool result
            '{"kind":"final","answer":"3.5 weeks is 2116800 seconds."}',
        ];
    }

    /** @return array{isError:false,value:string}|array{isError:true,message:string} */
    private static function convertUnits(mixed $args): array
    {
        if (!is_array($args) || !array_key_exists('weeks', $args) || !self::isNumber($args['weeks'])) {
            return ['isError' => true, 'message' => 'invalid args for convert_units: weeks: expected number'];
        }
        $weeks = (float) $args['weeks'];

        return ['isError' => false, 'value' => self::numberToString($weeks * 7 * 24 * 60 * 60)];
    }

    /** @return array{isError:false,value:string}|array{isError:true,message:string} */
    private static function calculator(mixed $args): array
    {
        if (
            !is_array($args)
            || !isset($args['a'], $args['b'], $args['op'])
            || !self::isNumber($args['a'])
            || !self::isNumber($args['b'])
            || !in_array($args['op'], ['+', '-', '*', '/'], true)
        ) {
            return [
                'isError' => true,
                'message' => "invalid args for calculator: expected {a:number,b:number,op:'+|-|*|/'}",
            ];
        }
        $a = (float) $args['a'];
        $b = (float) $args['b'];
        $value = match ($args['op']) {
            '+' => $a + $b,
            '-' => $a - $b,
            '*' => $a * $b,
            '/' => $a / $b,
        };

        return ['isError' => false, 'value' => self::numberToString($value)];
    }

    private static function isNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value);
    }

    private static function numberToString(float $value): string
    {
        return fmod($value, 1.0) === 0.0 ? (string) (int) $value : (string) $value;
    }

    /**
     * The ACI boundary: validate args, run safely, return typed errors.
     *
     * @return array{isError:false,value:string}|array{isError:true,message:string}
     */
    public static function callTool(string $name, mixed $args): array
    {
        return match ($name) {
            'convert_units' => self::convertUnits($args),
            'calculator' => self::calculator($args),
            default => ['isError' => true, 'message' => "unknown tool: {$name}"],
        };
    }

    /**
     * @return array{ok:true,value:array{kind:'tool',tool:string,args:mixed}|array{kind:'final',answer:string}}|array{ok:false,error:string}
     */
    public static function parseStep(string $text): array
    {
        $decoded = Json::decode($text);
        if (!$decoded['ok']) {
            return $decoded;
        }
        $value = $decoded['value'];
        if (!is_array($value) || !isset($value['kind'])) {
            return ['ok' => false, 'error' => 'expected {kind:"tool"|"final", ...}'];
        }
        if ($value['kind'] === 'tool') {
            return self::parseToolStep($value);
        }
        if ($value['kind'] === 'final') {
            return self::parseFinalStep($value);
        }

        return ['ok' => false, 'error' => 'kind: expected "tool" or "final"'];
    }

    /**
     * @param array<array-key,mixed> $value
     * @return array{ok:true,value:array{kind:'tool',tool:string,args:mixed}}|array{ok:false,error:string}
     */
    private static function parseToolStep(array $value): array
    {
        if (!isset($value['tool']) || !is_string($value['tool']) || !array_key_exists('args', $value)) {
            return ['ok' => false, 'error' => 'tool step: expected {tool:string, args:...}'];
        }

        return ['ok' => true, 'value' => ['kind' => 'tool', 'tool' => $value['tool'], 'args' => $value['args']]];
    }

    /**
     * @param array<array-key,mixed> $value
     * @return array{ok:true,value:array{kind:'final',answer:string}}|array{ok:false,error:string}
     */
    private static function parseFinalStep(array $value): array
    {
        if (!isset($value['answer']) || !is_string($value['answer'])) {
            return ['ok' => false, 'error' => 'final step: expected {answer:string}'];
        }

        return ['ok' => true, 'value' => ['kind' => 'final', 'answer' => $value['answer']]];
    }

    /** @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{answer: string, sawError: bool, toolCalls: int}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $question = 'How many seconds are in 3.5 weeks?';
        $maxSteps = 6;
        $state = ['observations' => [], 'sawError' => false, 'toolCalls' => 0];

        for ($step = 0; $step < $maxSteps; $step++) {
            $outcome = $this->runStep($llm, $tracer, $question, $state);
            if ($outcome['done']) {
                return self::result($tracer, $step + 1, [
                    'answer' => $outcome['answer'],
                    'sawError' => $state['sawError'],
                    'toolCalls' => $state['toolCalls'],
                ]);
            }
        }

        return self::result($tracer, $maxSteps, [
            'answer' => '',
            'sawError' => $state['sawError'],
            'toolCalls' => $state['toolCalls'],
        ]);
    }

    /**
     * One ReAct step: ask, parse, and either report the final answer or run
     * a tool and append its observation to `$state` for the next step.
     *
     * @param array{observations:list<string>,sawError:bool,toolCalls:int} $state
     * @return array{done:true,answer:string}|array{done:false}
     */
    private function runStep(Llm $llm, Tracer $tracer, string $question, array &$state): array
    {
        $user = "Question: {$question}\n"
            . 'Observations: ' . ($state['observations'] === [] ? '(none)' : implode(' | ', $state['observations']));
        $res = $llm->complete(new LlmRequest(system: self::SYSTEM, user: $user, jsonMode: true));
        $parsed = self::parseStep($res->text);
        if (!$parsed['ok']) {
            $tracer->trace('parse.error', $parsed['error']);
            $state['observations'][] = "error: {$parsed['error']}";

            return ['done' => false];
        }
        if ($parsed['value']['kind'] === 'final') {
            $tracer->trace('final', $parsed['value']['answer']);

            return ['done' => true, 'answer' => $parsed['value']['answer']];
        }

        $state['toolCalls']++;
        $tracer->trace('tool.call', ['tool' => $parsed['value']['tool'], 'args' => $parsed['value']['args']]);
        $state['observations'][] = $this->runToolStep($tracer, $parsed['value']['tool'], $parsed['value']['args'], $state['sawError']);

        return ['done' => false];
    }

    /**
     * Runs one parsed tool step: call, trace, and return the observation fed
     * back into the next prompt. Sets `$sawError` when the tool rejected its
     * args (the model gets that error back verbatim -- digital common sense).
     */
    private function runToolStep(Tracer $tracer, string $tool, mixed $args, bool &$sawError): string
    {
        $result = self::callTool($tool, $args);
        if ($result['isError']) {
            $sawError = true;
            $tracer->trace('tool.error', $result['message']); // fed back to the model

            return "{$tool} error: {$result['message']}";
        }
        $tracer->trace('tool.ok', $result['value']);

        return "{$tool} -> {$result['value']}";
    }

    /**
     * @param array{answer:string,sawError:bool,toolCalls:int} $data
     * @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{answer: string, sawError: bool, toolCalls: int}}
     */
    private static function result(Tracer $tracer, int $calls, array $data): array
    {
        return [
            'title' => '03 - Tool Use & ACI (Sec 3.3.2)',
            'summary' => $data['answer'] === '' ? 'no final answer within step budget' : $data['answer'],
            'lines' => $tracer->lines,
            'calls' => $calls,
            'data' => $data,
        ];
    }
}
