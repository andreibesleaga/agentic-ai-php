<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\InTransitEncryptionPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\Policy;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\Config;

/**
 * The startup encryption-posture check.
 *
 * Some controls cannot be *enforced* from inside the proxy — whether the audit
 * disk is encrypted, whether ingress really is HTTPS — so the policy demands an
 * **attestation** instead and the operator signs it with an environment
 * variable. That is not security theatre: it turns an invisible assumption into
 * a reviewable, logged claim, and `action: block` makes an unsigned claim stop
 * the deployment.
 *
 * Pure: it reads the config it is handed and returns findings, performing no
 * I/O of its own.
 */
final class EncryptionPolicyValidator
{
    private const array LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '::1'];

    private const string AGENT_TLS_MESSAGE = 'Encryption in transit attestation missing: set AGENT_TLS_TERMINATED=true when the proxy is deployed behind HTTPS or mTLS, or configure TLS_KEY_FILE and TLS_CERT_FILE for a native HTTPS listener.';

    private const string AT_REST_MESSAGE = 'Encryption at rest attestation missing: set AUDIT_LOG_ENCRYPTED_AT_REST=true when audit logs are stored on encrypted disks or managed encrypted storage.';

    public static function assess(Config $config, Policy $policy): EncryptionPostureAssessment
    {
        $assessment = new EncryptionPostureAssessment();
        $encryption = $policy->controls->encryption;
        if ($encryption === null) {
            return $assessment;
        }

        self::checkUpstreamTransport($assessment, $config, $encryption->inTransit);
        self::checkAgentTransport($assessment, $config, $encryption->inTransit);

        $atRest = $encryption->atRest;
        if ($atRest->requireEncryptedAuditLogs && !$config->security->auditLogEncryptedAtRest) {
            $assessment->add($atRest->action, self::AT_REST_MESSAGE);
        }

        return $assessment;
    }

    private static function checkUpstreamTransport(
        EncryptionPostureAssessment $assessment,
        Config $config,
        InTransitEncryptionPolicy $inTransit,
    ): void {
        if (!$inTransit->requireTlsUpstream || $config->upstream->scheme() === 'https') {
            return;
        }

        $isLoopback = in_array($config->upstream->host(), self::LOOPBACK_HOSTS, true);
        if ($isLoopback && $inTransit->allowInsecureLoopback) {
            $assessment->warn(sprintf(
                'Encryption in transit warning: upstream %s uses plaintext loopback transport under an explicit local-development exception.',
                $config->upstream->url,
            ));

            return;
        }

        $assessment->add($inTransit->action, sprintf(
            'Encryption in transit violation: upstream %s must use HTTPS.',
            $config->upstream->url,
        ));
    }

    private static function checkAgentTransport(
        EncryptionPostureAssessment $assessment,
        Config $config,
        InTransitEncryptionPolicy $inTransit,
    ): void {
        if (!$inTransit->requireTlsForAgentConnections) {
            return;
        }

        $tls = $config->security->tls;
        if ($tls->agentTlsTerminated || $tls->hasDirectListener()) {
            return;
        }

        $assessment->add($inTransit->action, self::AGENT_TLS_MESSAGE);
    }
}
