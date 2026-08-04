<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy;

use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\AtRestEncryptionPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\EncryptionPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\EnforcementAction;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\EuAiActPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\InTransitEncryptionPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PolicyControls;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\RateLimitPolicy;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\ArrayReader;

/**
 * Maps the `eu_ai_act:`, `rate_limit:` and `encryption:` sections — the
 * obligations on the deployment rather than on any one request.
 */
final class ControlsMapper
{
    public static function map(ArrayReader $reader): PolicyControls
    {
        $euAiAct = $reader->section('eu_ai_act');
        $rateLimit = $reader->section('rate_limit');

        return new PolicyControls(
            new EuAiActPolicy($euAiAct->bool('transparency_headers', false), $euAiAct->int('log_retention_days')),
            new RateLimitPolicy($rateLimit->int('window_ms'), $rateLimit->int('max_requests')),
            self::encryption($reader),
        );
    }

    /** Absent in an older policy file; the posture check then finds nothing to enforce. */
    private static function encryption(ArrayReader $reader): ?EncryptionPolicy
    {
        $section = $reader->optionalSection('encryption');
        if ($section === null) {
            return null;
        }

        return new EncryptionPolicy(self::inTransit($section), self::atRest($section));
    }

    private static function inTransit(ArrayReader $encryption): InTransitEncryptionPolicy
    {
        $inTransit = $encryption->section('in_transit');
        /** @var EnforcementAction $action */
        $action = EnumReader::read(
            EnforcementAction::class,
            $inTransit->string('action'),
            'encryption.in_transit.action',
        );

        return new InTransitEncryptionPolicy(
            $action,
            $inTransit->bool('require_tls_upstream', false),
            $inTransit->bool('require_tls_for_agent_connections', false),
            $inTransit->bool('allow_insecure_loopback', false),
        );
    }

    private static function atRest(ArrayReader $encryption): AtRestEncryptionPolicy
    {
        $atRest = $encryption->section('at_rest');
        /** @var EnforcementAction $action */
        $action = EnumReader::read(EnforcementAction::class, $atRest->string('action'), 'encryption.at_rest.action');

        return new AtRestEncryptionPolicy($action, $atRest->bool('require_encrypted_audit_logs', false));
    }
}
