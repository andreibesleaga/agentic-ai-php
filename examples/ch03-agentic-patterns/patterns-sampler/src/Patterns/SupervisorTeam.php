<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\TraceLine;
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
final readonly class SupervisorTeam implements Pattern
{
    private const string RESEARCHER_SYSTEM = 'You are a researcher. Gather key facts about the topic. '
        . 'Reply ONLY JSON {"facts":string[]} with 3 facts.';
    private const string WRITER_SYSTEM = 'You are a writer. Turn the given facts into exactly 3 crisp bullets. '
        . 'Reply ONLY JSON {"bullets":string[]}.';
    private const string EDITOR_SYSTEM = 'You are an editor. Tighten each bullet to one sentence, keep exactly 3. '
        . 'Reply ONLY JSON {"bullets":string[]}.';

    public function __construct(private bool $silent = false)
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
        $list = self::extractStringList($decoded['value'], $key);
        if ($list === null) {
            return ['ok' => false, 'error' => "expected {{$key}: non-empty string[]}"];
        }

        return ['ok' => true, 'value' => $list];
    }

    /** @return list<string>|null */
    private static function extractStringList(mixed $value, string $key): ?array
    {
        if (!is_array($value) || !isset($value[$key]) || !is_array($value[$key]) || $value[$key] === []) {
            return null;
        }
        $result = [];
        foreach ($value[$key] as $item) {
            if (!is_string($item)) {
                return null;
            }
            $result[] = $item;
        }

        return $result;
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

    /** @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{bullets: list<string>, rolesCalled: list<string>}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $topic = 'the Model Context Protocol (MCP)';
        $tracer->trace('supervisor', "decompose: research -> write -> edit \"{$topic}\"");

        $facts = $this->delegate($llm, $tracer, 'researcher', new LlmRequest(
            system: self::RESEARCHER_SYSTEM,
            user: "Topic: {$topic}",
            jsonMode: true,
        ));
        $draft = $this->delegate($llm, $tracer, 'writer', new LlmRequest(
            system: self::WRITER_SYSTEM,
            user: self::listPrompt('Facts:', $facts),
            jsonMode: true,
        ));
        $bullets = $this->delegate($llm, $tracer, 'editor', new LlmRequest(
            system: self::EDITOR_SYSTEM,
            user: self::listPrompt('Bullets:', $draft),
            jsonMode: true,
        ));

        // delegate() throws on failure, so reaching here means all 3 ran.
        self::traceBullets($tracer, $bullets);

        return self::result($tracer, ['researcher', 'writer', 'editor'], $bullets);
    }

    /** @param list<string> $items */
    private static function listPrompt(string $label, array $items): string
    {
        return $label . "\n- " . implode("\n- ", $items);
    }

    /**
     * Supervisor's final QA pass on the assembled contract, traced bullet by
     * bullet.
     *
     * @param list<string> $bullets
     */
    private static function traceBullets(Tracer $tracer, array $bullets): void
    {
        $tracer->trace('supervisor', self::validateBullets($bullets) ? 'assembled 3 bullets OK' : 'contract failed');
        foreach ($bullets as $b) {
            $tracer->trace('bullet', $b);
        }
    }

    /**
     * @param list<string> $rolesCalled
     * @param list<string> $bullets
     * @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{bullets: list<string>, rolesCalled: list<string>}}
     */
    private static function result(Tracer $tracer, array $rolesCalled, array $bullets): array
    {
        return [
            'title' => '05 - Supervisor team (Sec 3.3.4)',
            'summary' => count($bullets) . '-bullet explainer via ' . implode(' -> ', $rolesCalled),
            'lines' => $tracer->lines,
            'calls' => count($rolesCalled),
            'data' => ['bullets' => $bullets, 'rolesCalled' => $rolesCalled],
        ];
    }

    /**
     * One delegation hop: send, trace, and parse-or-throw. The researcher
     * reports "facts"; the writer and editor both report "bullets" (the
     * writer drafts them, the editor tightens them) -- same shape, same
     * validator, different role name in the trace.
     *
     * @return list<string>
     */
    private function delegate(Llm $llm, Tracer $tracer, string $role, LlmRequest $request): array
    {
        $tracer->trace('delegate ->', $role);
        $res = $llm->complete($request);
        $key = $role === 'researcher' ? 'facts' : 'bullets';
        $parsed = self::parseStringList($res->text, $key);
        if (!$parsed['ok']) {
            throw new \RuntimeException("{$role}: {$parsed['error']}");
        }
        $tracer->trace('report ^', ['from' => $role, $key => count($parsed['value'])]);

        return $parsed['value'];
    }
}
