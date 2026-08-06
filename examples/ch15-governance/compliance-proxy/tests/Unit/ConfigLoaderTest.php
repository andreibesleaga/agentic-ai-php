<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\InvalidConfigurationException;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\Config;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\ConfigLoader;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\TlsSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of `tests/unit/config.test.ts`, plus the env-parsing cases zod handled
 * implicitly.
 *
 * The environment is a *parameter* here, never `getenv()`, which is what lets
 * every case below be a plain array with no process state to restore.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") one environment rule per
 * test; grouping them would trade a readable failure for a shorter file.
 */
final class ConfigLoaderTest extends TestCase
{
    #[Test]
    public function it_loads_the_defaults_for_every_optional_value(): void
    {
        $config = self::load();

        self::assertSame(8080, $config->runtime->port);
        self::assertSame('https://api.openai.com', $config->upstream->url);
        self::assertSame('./policies.yml', $config->runtime->policyFile);
        self::assertSame('./audit.jsonl', $config->runtime->auditLogFile);
        self::assertSame(10, $config->limits->circuitBreakerThreshold);
        self::assertSame(60_000, $config->limits->circuitBreakerWindowMs);
        self::assertSame(60, $config->limits->rateLimitMax);
        self::assertSame(60_000, $config->limits->rateLimitWindowMs);
        self::assertFalse($config->security->tls->agentTlsTerminated);
        self::assertFalse($config->security->tls->hasDirectListener());
    }

    #[Test]
    public function it_recognises_a_native_https_listener_when_both_halves_are_configured(): void
    {
        $config = self::load(['TLS_KEY_FILE' => './key.pem', 'TLS_CERT_FILE' => './cert.pem']);

        self::assertSame('./key.pem', $config->security->tls->keyFile);
        self::assertSame('./cert.pem', $config->security->tls->certFile);
        self::assertTrue($config->security->tls->hasDirectListener());
    }

    #[Test]
    #[DataProvider('halfPairs')]
    public function it_refuses_half_a_tls_pair(string $name, string $value): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(TlsSettings::PAIR_MESSAGE);

        self::load([$name => $value]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function halfPairs(): iterable
    {
        yield 'key without cert' => ['TLS_KEY_FILE', './key.pem'];
        yield 'cert without key' => ['TLS_CERT_FILE', './cert.pem'];
    }

    #[Test]
    #[DataProvider('requiredKeys')]
    public function it_refuses_to_start_without_a_required_secret(string $name): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("{$name} is required");

        self::load([$name => null]);
    }

    /** @return iterable<string, array{string}> */
    public static function requiredKeys(): iterable
    {
        yield 'upstream key' => ['UPSTREAM_API_KEY'];
        yield 'jwt secret' => ['JWT_SECRET'];
    }

    #[Test]
    public function an_empty_value_means_unset_rather_than_the_empty_string(): void
    {
        // `.env.example` ships every key with an empty value, so `POLICY_FILE=`
        // must fall back to the default rather than resolve to the cwd.
        $config = self::load(['PORT' => '', 'UPSTREAM_URL' => '', 'POLICY_FILE' => '  ']);

        self::assertSame(8080, $config->runtime->port);
        self::assertSame('https://api.openai.com', $config->upstream->url);
        self::assertSame('./policies.yml', $config->runtime->policyFile);
    }

    #[Test]
    #[DataProvider('attestationSpellings')]
    public function it_reads_an_attestation_flag_as_a_real_boolean(string $value, bool $expected): void
    {
        // `AGENT_TLS_TERMINATED=false` means false. The TypeScript original's
        // `z.coerce.boolean()` reads the *string* "false" as true, which for a
        // security-posture flag is a footgun rather than behaviour to reproduce.
        self::assertSame($expected, self::load(['AGENT_TLS_TERMINATED' => $value])->security->tls->agentTlsTerminated);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function attestationSpellings(): iterable
    {
        yield '1' => ['1', true];
        yield 'true' => ['true', true];
        yield 'TRUE' => ['TRUE', true];
        yield 'yes' => ['yes', true];
        yield 'on' => ['on', true];
        yield 'false' => ['false', false];
        yield '0' => ['0', false];
        yield 'nonsense' => ['maybe', false];
    }

    #[Test]
    public function the_at_rest_attestation_is_read_the_same_way(): void
    {
        self::assertTrue(self::load(['AUDIT_LOG_ENCRYPTED_AT_REST' => '1'])->security->auditLogEncryptedAtRest);
        self::assertFalse(self::load()->security->auditLogEncryptedAtRest);
    }

    #[Test]
    public function it_parses_numeric_overrides(): void
    {
        $config = self::load(['PORT' => '9000', 'CIRCUIT_BREAKER_THRESHOLD' => '3']);

        self::assertSame(9000, $config->runtime->port);
        self::assertSame(3, $config->limits->circuitBreakerThreshold);
    }

    #[Test]
    public function a_non_numeric_override_names_the_value_it_could_not_read(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('PORT must be an integer, got "eighty"');

        self::load(['PORT' => 'eighty']);
    }

    #[Test]
    public function a_window_below_its_floor_is_refused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('CIRCUIT_BREAKER_WINDOW_MS must be at least 1000, got 10');

        self::load(['CIRCUIT_BREAKER_WINDOW_MS' => '10']);
    }

    #[Test]
    public function a_negative_port_is_refused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('PORT must be at least 1, got -1');

        self::load(['PORT' => '-1']);
    }

    #[Test]
    public function the_upstream_key_is_the_only_credential_the_proxy_forwards(): void
    {
        // The agent's own token never leaves this process; revoking one agent is
        // a token change rather than a provider key rotation.
        $config = self::load();

        self::assertSame('test-key', $config->upstream->apiKey);
        self::assertSame('test-secret', $config->security->jwtSecret);
    }

    /** @param array<string, string|null> $overrides */
    private static function load(array $overrides = []): Config
    {
        return ConfigLoader::fromEnvironment([
            'UPSTREAM_API_KEY' => 'test-key',
            'JWT_SECRET' => 'test-secret',
            ...$overrides,
        ]);
    }
}
