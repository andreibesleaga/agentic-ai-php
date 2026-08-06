<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatMessage;
use AgenticAi\Ch15\ComplianceProxy\Domain\JwtClaims;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\Policy;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\JwtAuthenticator;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy\PolicyFileLoader;
use Firebase\JWT\JWT;

/**
 * The shared values every suite in this example builds on.
 *
 * `tests/Fixtures/policies.yml` is byte-identical to the TypeScript original's
 * fixture, so the numbers and message strings asserted here are the numbers and
 * strings the other two implementations assert.
 */
final class Fixtures
{
    /** Verbatim from `tests/fixtures/jwt-keys.ts`. */
    public const string JWT_SECRET = 'test-secret-for-compliance-proxy-unit-tests';

    /** The `agentId` the TypeScript and Python audit-log assertions expect. */
    public const string AGENT_ID = 'agent-001';

    public static function policyFile(): string
    {
        return dirname(__DIR__) . '/Fixtures/policies.yml';
    }

    public static function policy(): Policy
    {
        return PolicyFileLoader::load(self::policyFile());
    }

    /** @param list<string> $roles */
    public static function claims(array $roles = ['researcher'], string $subject = self::AGENT_ID): JwtClaims
    {
        return new JwtClaims($subject, $roles);
    }

    /**
     * A signed token carrying only what the proxy reads.
     *
     * Deliberately **no `exp`**: a valid-token fixture whose validity depends on
     * the wall clock is a test that expires. Expiry gets its own test, with a
     * fixed instant in the past.
     *
     * @param list<string> $roles
     */
    public static function token(array $roles = ['researcher'], string $subject = self::AGENT_ID): string
    {
        return self::signJwt(['sub' => $subject, 'roles' => $roles]);
    }

    /** @param array<string, mixed> $payload */
    public static function signJwt(array $payload, string $secret = self::JWT_SECRET): string
    {
        return JWT::encode($payload, $secret, JwtAuthenticator::ALGORITHM);
    }

    public static function request(string $content, string $model = 'gpt-4o'): ChatCompletionRequest
    {
        return new ChatCompletionRequest($model, [new ChatMessage('user', $content)]);
    }

    /** @return array<string, mixed> */
    public static function chatBody(string $content = 'Hello', string $model = 'gpt-4o'): array
    {
        return ['model' => $model, 'messages' => [['role' => 'user', 'content' => $content]]];
    }
}
