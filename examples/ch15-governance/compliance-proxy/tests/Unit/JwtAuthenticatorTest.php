<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\JwtAuthenticator;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Everything downstream — the rate-limit key, the role the policy engine looks
 * up, the `agentId` in the audit record — is derived from a verified signature.
 * A rejection is therefore always the same answer: `null`, and a `401` above it.
 * Distinguishing "expired" from "forged" would hand an attacker an oracle.
 */
final class JwtAuthenticatorTest extends TestCase
{
    #[Test]
    public function it_accepts_a_correctly_signed_token(): void
    {
        $claims = self::authenticator()->authenticate('Bearer ' . Fixtures::token(['researcher']));

        self::assertNotNull($claims);
        self::assertSame('agent-001', $claims->subject);
        self::assertSame(['researcher'], $claims->roles);
        self::assertNull($claims->dataBoundary);
    }

    #[Test]
    public function it_reads_the_optional_data_boundary_claim(): void
    {
        $token = Fixtures::signJwt(['sub' => 'agent-001', 'roles' => ['researcher'], 'dataBoundary' => 'eu']);

        self::assertSame('eu', self::authenticator()->authenticate("Bearer {$token}")?->dataBoundary);
    }

    #[Test]
    public function the_bearer_scheme_is_matched_case_insensitively(): void
    {
        self::assertNotNull(self::authenticator()->authenticate('bearer ' . Fixtures::token()));
    }

    #[Test]
    #[DataProvider('rejectedHeaders')]
    public function it_rejects_a_header_that_is_not_a_usable_bearer_token(string $header): void
    {
        self::assertNull(self::authenticator()->authenticate($header));
    }

    /** @return iterable<string, array{string}> */
    public static function rejectedHeaders(): iterable
    {
        yield 'absent header' => [''];
        yield 'wrong scheme' => ['Basic dXNlcjpwYXNz'];
        yield 'bearer with no token' => ['Bearer '];
        yield 'not a JWT at all' => ['Bearer invalid.token.here'];
    }

    #[Test]
    public function it_rejects_a_token_signed_with_another_secret(): void
    {
        $forged = Fixtures::signJwt(
            ['sub' => 'agent-001', 'roles' => ['researcher']],
            'a-different-secret-of-at-least-32-characters',
        );

        self::assertNull(self::authenticator()->authenticate("Bearer {$forged}"));
    }

    #[Test]
    public function it_rejects_an_expired_token(): void
    {
        // A fixed instant in the past, so this test can never start passing for
        // the wrong reason as the clock moves.
        $expired = Fixtures::signJwt([
            'sub' => 'agent-001',
            'roles' => ['researcher'],
            'iat' => 1_700_000_000,
            'exp' => 1_700_003_600,
        ]);

        self::assertNull(self::authenticator()->authenticate("Bearer {$expired}"));
    }

    #[Test]
    public function it_rejects_a_token_whose_payload_names_no_subject(): void
    {
        $anonymous = Fixtures::signJwt(['roles' => ['researcher']]);

        self::assertNull(self::authenticator()->authenticate("Bearer {$anonymous}"));
    }

    #[Test]
    public function it_rejects_a_token_whose_roles_claim_is_the_wrong_shape(): void
    {
        $malformed = Fixtures::signJwt(['sub' => 'agent-001', 'roles' => 'researcher']);

        self::assertNull(self::authenticator()->authenticate("Bearer {$malformed}"));
    }

    #[Test]
    public function the_signing_algorithm_is_pinned_rather_than_read_from_the_token(): void
    {
        // Accepting whatever algorithm a token's own header names is the classic
        // JWT vulnerability; `Key` is what makes pinning the default here.
        self::assertSame('HS256', JwtAuthenticator::ALGORITHM);
    }

    private static function authenticator(): JwtAuthenticator
    {
        return new JwtAuthenticator(Fixtures::JWT_SECRET);
    }
}
