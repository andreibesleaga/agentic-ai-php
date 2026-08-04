<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy;

use AgenticAi\Ch15\ComplianceProxy\Domain\NamedPattern;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\ContentSafetyPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PiiAction;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PiiPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PolicyGuards;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\ArrayReader;

/** Maps the `pii:` and `content_safety:` sections — the per-request guards. */
final class GuardsMapper
{
    public static function map(ArrayReader $reader): PolicyGuards
    {
        return new PolicyGuards(self::pii($reader), self::contentSafety($reader));
    }

    private static function pii(ArrayReader $reader): PiiPolicy
    {
        $pii = $reader->section('pii');
        /** @var PiiAction $action */
        $action = EnumReader::read(PiiAction::class, $pii->string('action'), 'pii.action');

        return new PiiPolicy($action, self::patterns($pii, 'patterns'));
    }

    private static function contentSafety(ArrayReader $reader): ContentSafetyPolicy
    {
        $safety = $reader->section('content_safety');

        return new ContentSafetyPolicy(
            $safety->bool('prompt_injection', false),
            self::optionalPatterns($safety, 'blocked_command_patterns'),
            self::optionalPatterns($safety, 'blocked_attack_patterns'),
        );
    }

    /** @return list<NamedPattern> */
    private static function patterns(ArrayReader $reader, string $key): array
    {
        $patterns = [];
        foreach ($reader->sectionList($key) as $entry) {
            $patterns[] = new NamedPattern($entry->string('name'), $entry->string('regex'));
        }

        return $patterns;
    }

    /** @return list<NamedPattern> */
    private static function optionalPatterns(ArrayReader $reader, string $key): array
    {
        return $reader->has($key) ? self::patterns($reader, $key) : [];
    }
}
