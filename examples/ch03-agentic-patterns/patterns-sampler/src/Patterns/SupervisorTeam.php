<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\Tracer;

/**
 * 05 - Multi-Agent Collaboration, vertical (Sec 3.3.4).
 *
 * Scenario: "produce a 3-bullet explainer on MCP." A supervisor decomposes the
 * job and delegates down a chain of role-specialised agents -- researcher ->
 * writer -> editor (each a role system-prompt over the SAME Llm) -- then
 * stitches their reports back into the final answer. The trace shows
 * delegation going down and reports coming up: the debuggability argument for
 * going vertical first.
 */
final class SupervisorTeam
{
    private const RESEARCHER_SYSTEM = 'You are a researcher. Gather key facts about the topic. '
        . 'Reply ONLY JSON {"facts":string[]} with 3 facts.';
    private const WRITER_SYSTEM = 'You are a writer. Turn the given facts into exactly 3 crisp bullets. '
        . 'Reply ONLY JSON {"bullets":string[]}.';
    private const EDITOR_SYSTEM = 'You are an editor. Tighten each bullet to one sentence, keep exactly 3. '
        . 'Reply ONLY JSON {"bullets":string[]}.';

    public function __construct(private readonly bool $silent = false)
    {
    }

    /** @return list<string> */
    public static function script(): array
    {
        return [
            // researcher
            '{"facts":["MCP is an open protocol connecting LLM apps to tools and data",'
                . '"It uses a client-server model that standardises the tool/resource boundary",'
                . '"Introduced by Anthropic in 2024, it saw broad multi-vendor adoption"]}',
            // writer
            '{"bullets":["MCP is an open standard that lets LLM apps reach tools and data through one protocol.",'
                . '"Its client-server model means any compliant server plugs into any compliant client.",'
                . '"Introduced by Anthropic in 2024, MCP now has wide multi-vendor support."]}',
            // editor
            '{"bullets":["MCP is an open standard connecting LLM apps to tools and data via one protocol.",'
                . '"Its client-server design lets any compliant server plug into any compliant client.",'
                . '"Introduced by Anthropic in 2024, MCP now enjoys broad multi-vendor support."]}',
        ];
    }

    /** @return array{ok:true,value:list<string>}|array{ok:false,error:string} */
    public static function parseFacts(string $text): array
    {
        return self::parseStringList($text, 'facts');
    }

    /** @return array{ok:true,value:list<string>}|array{ok:false,error:string} */
    public static function parseBullets(string $text): array
    {
        return self::parseStringList($text, 'bullets');
    }

    /** @return array{ok:true,value:list<string>}|array{ok:false,error:string} */
    private static function parseStringList(string $text, string $key): array
    {
        $decoded = Json::decode($text);
        if (!$decoded['ok']) {
            return $decoded;
        }
        $value = $decoded['value'];
        if (!is_array($value) || !isset($value[$key]) || !is_array($value[$key]) || $value[$key] === []) {
            return ['ok' => false, 'error' => "expected {{$key}: non-empty string[]}"];
        }
        foreach ($value[$key] as $item) {
            if (!is_string($item)) {
                return ['ok' => false, 'error' => "{$key}[]: expected string"];
            }
        }

        return ['ok' => true, 'value' => array_values($value[$key])];
    }

    /**
     * Enforce the supervisor's contract: exactly 3 non-empty bullets.
     *
     * @param list<string> $bullets
     */
    public static function validateBullets(array $bullets): bool
    {
        return count($bullets) === 3 && array_reduce(
            $bullets,
            static fn (bool $ok, string $b): bool => $ok && trim($b) !== '',
            true,
        );
    }

    /** @return array{title:string,summary:string,lines:list<\AgenticAi\Ch03\PatternsSampler\TraceLine>,calls:int,data:array{bullets:list<string>,rolesCalled:list<string>}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $topic = 'the Model Context Protocol (MCP)';
        $rolesCalled = [];

        $tracer->trace('supervisor', "decompose: research -> write -> edit \"{$topic}\"");

        // 1. delegate down to the researcher
        $tracer->trace('delegate ->', 'researcher');
        $rRes = $llm->complete(new LlmRequest(
            system: self::RESEARCHER_SYSTEM,
            user: "Topic: {$topic}",
            jsonMode: true,
        ));
        $rolesCalled[] = 'researcher';
        $facts = self::parseFacts($rRes->text);
        if (!$facts['ok']) {
            throw new \RuntimeException("researcher: {$facts['error']}");
        }
        $tracer->trace('report ^', ['from' => 'researcher', 'facts' => count($facts['value'])]);

        // 2. delegate down to the writer
        $tracer->trace('delegate ->', 'writer');
        $wRes = $llm->complete(new LlmRequest(
            system: self::WRITER_SYSTEM,
            user: 'Facts:' . "\n- " . implode("\n- ", $facts['value']),
            jsonMode: true,
        ));
        $rolesCalled[] = 'writer';
        $draft = self::parseBullets($wRes->text);
        if (!$draft['ok']) {
            throw new \RuntimeException("writer: {$draft['error']}");
        }
        $tracer->trace('report ^', ['from' => 'writer', 'bullets' => count($draft['value'])]);

        // 3. delegate down to the editor
        $tracer->trace('delegate ->', 'editor');
        $eRes = $llm->complete(new LlmRequest(
            system: self::EDITOR_SYSTEM,
            user: 'Bullets:' . "\n- " . implode("\n- ", $draft['value']),
            jsonMode: true,
        ));
        $rolesCalled[] = 'editor';
        $edited = self::parseBullets($eRes->text);
        if (!$edited['ok']) {
            throw new \RuntimeException("editor: {$edited['error']}");
        }
        $tracer->trace('report ^', ['from' => 'editor', 'bullets' => count($edited['value'])]);

        // supervisor stitches and QA-checks the contract
        $bullets = $edited['value'];
        $tracer->trace('supervisor', self::validateBullets($bullets) ? 'assembled 3 bullets OK' : 'contract failed');
        foreach ($bullets as $b) {
            $tracer->trace('bullet', $b);
        }

        return [
            'title' => '05 - Supervisor team (Sec 3.3.4)',
            'summary' => count($bullets) . '-bullet explainer via ' . implode(' -> ', $rolesCalled),
            'lines' => $tracer->lines,
            'calls' => count($rolesCalled),
            'data' => ['bullets' => $bullets, 'rolesCalled' => $rolesCalled],
        ];
    }
}
