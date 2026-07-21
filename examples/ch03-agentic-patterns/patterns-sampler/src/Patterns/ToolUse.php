<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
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
final class ToolUse
{
    private const SYSTEM = 'Answer the question using tools. Tools: '
        . "convert_units({weeks:number})->seconds, calculator({a:number,b:number,op:'+|-|*|/'}). "
        . 'Reply ONLY JSON: {"kind":"tool","tool":name,"args":{...}} or {"kind":"final","answer":string}. '
        . 'If a tool returns an error, correct the args and try again.';

    public function __construct(private readonly bool $silent = false)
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
            if (!isset($value['tool']) || !is_string($value['tool']) || !array_key_exists('args', $value)) {
                return ['ok' => false, 'error' => 'tool step: expected {tool:string, args:...}'];
            }

            return ['ok' => true, 'value' => ['kind' => 'tool', 'tool' => $value['tool'], 'args' => $value['args']]];
        }
        if ($value['kind'] === 'final') {
            if (!isset($value['answer']) || !is_string($value['answer'])) {
                return ['ok' => false, 'error' => 'final step: expected {answer:string}'];
            }

            return ['ok' => true, 'value' => ['kind' => 'final', 'answer' => $value['answer']]];
        }

        return ['ok' => false, 'error' => 'kind: expected "tool" or "final"'];
    }

    /** @return array{title:string,summary:string,lines:list<\AgenticAi\Ch03\PatternsSampler\TraceLine>,calls:int,data:array{answer:string,sawError:bool,toolCalls:int}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $question = 'How many seconds are in 3.5 weeks?';
        $observations = [];
        $maxSteps = 6;
        $sawError = false;
        $toolCalls = 0;

        for ($step = 0; $step < $maxSteps; $step++) {
            $user = "Question: {$question}\n"
                . 'Observations: ' . ($observations === [] ? '(none)' : implode(' | ', $observations));
            $res = $llm->complete(new LlmRequest(system: self::SYSTEM, user: $user, jsonMode: true));
            $parsed = self::parseStep($res->text);
            if (!$parsed['ok']) {
                $tracer->trace('parse.error', $parsed['error']);
                $observations[] = "error: {$parsed['error']}";
                continue;
            }
            if ($parsed['value']['kind'] === 'final') {
                $tracer->trace('final', $parsed['value']['answer']);

                return [
                    'title' => '03 - Tool Use & ACI (Sec 3.3.2)',
                    'summary' => $parsed['value']['answer'],
                    'lines' => $tracer->lines,
                    'calls' => $step + 1,
                    'data' => ['answer' => $parsed['value']['answer'], 'sawError' => $sawError, 'toolCalls' => $toolCalls],
                ];
            }
            $toolCalls++;
            $tracer->trace('tool.call', ['tool' => $parsed['value']['tool'], 'args' => $parsed['value']['args']]);
            $result = self::callTool($parsed['value']['tool'], $parsed['value']['args']);
            if ($result['isError']) {
                $sawError = true;
                $tracer->trace('tool.error', $result['message']); // fed back to the model
                $observations[] = "{$parsed['value']['tool']} error: {$result['message']}";
            } else {
                $tracer->trace('tool.ok', $result['value']);
                $observations[] = "{$parsed['value']['tool']} -> {$result['value']}";
            }
        }

        return [
            'title' => '03 - Tool Use & ACI (Sec 3.3.2)',
            'summary' => 'no final answer within step budget',
            'lines' => $tracer->lines,
            'calls' => $maxSteps,
            'data' => ['answer' => '', 'sawError' => $sawError, 'toolCalls' => $toolCalls],
        ];
    }
}
