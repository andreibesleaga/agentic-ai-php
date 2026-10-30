<?php

declare(strict_types=1);

/**
 * Front controller for the real listener.
 *
 *   php -S 127.0.0.1:8080 -t examples/ch15-governance/compliance-proxy/public \
 *        examples/ch15-governance/compliance-proxy/public/index.php
 *
 * TLS is not terminated here. The deployment assumption — stated in the README
 * and attested with `AGENT_TLS_TERMINATED=true` — is that a reverse proxy or
 * service mesh terminates HTTPS in front of this process. `TLS_KEY_FILE` /
 * `TLS_CERT_FILE` remain the escape hatch for a native listener under a SAPI
 * that supports one, and satisfy the encryption-posture check either way.
 */

require __DIR__ . '/../bin/bootstrap.php';

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\ComplianceProxyException;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\ConfigLoader;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\EncryptionPolicyValidator;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy\PolicyFileLoader;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\ProxyBuilder;
use GuzzleHttp\Client;

try {
    $config = ConfigLoader::fromEnvironment(compliance_proxy_environment());
    $policy = PolicyFileLoader::load($config->runtime->policyFile);
} catch (ComplianceProxyException $error) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Misconfigured', 'message' => $error->getMessage()]);

    return;
}

$assessment = EncryptionPolicyValidator::assess($config, $policy);
if (!$assessment->isCompliant()) {
    // Refusing to serve is the point: a `block` finding means an attestation the
    // deployment has not signed.
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'NonCompliant', 'message' => implode(' ', $assessment->errors())]);

    return;
}

ProxyBuilder::build($config, $policy, new Client(['timeout' => 30]))->app->run();
