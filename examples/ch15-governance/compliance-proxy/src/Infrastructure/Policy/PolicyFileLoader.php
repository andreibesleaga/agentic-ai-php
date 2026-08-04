<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\InvalidPolicyException;
use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\Policy;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\ArrayReader;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The only file I/O in the policy subsystem.
 *
 * Splitting the read from the mapping is what keeps {@see PolicyMapper} pure and
 * lets the tests build a policy from an inline array without touching a disk.
 * The TypeScript original has it the other way round — `YamlPolicyEngine`'s
 * constructor reads the file — and needs an `Object.create` trick to get a
 * file-free path for its tests.
 */
final class PolicyFileLoader
{
    public static function load(string $path): Policy
    {
        if (!is_file($path)) {
            throw new InvalidPolicyException("Policy file not found: {$path}");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new InvalidPolicyException("Policy file could not be read: {$path}");
        }

        try {
            $decoded = Yaml::parse($raw);
        } catch (ParseException $exception) {
            throw new InvalidPolicyException("Policy file is not valid YAML: {$path}", 0, $exception);
        }

        return self::fromDecoded($decoded, $path);
    }

    private static function fromDecoded(mixed $decoded, string $path): Policy
    {
        try {
            $reader = ArrayReader::from($decoded);
        } catch (MalformedDataException $exception) {
            throw new InvalidPolicyException("Policy file does not contain a mapping: {$path}", 0, $exception);
        }

        return PolicyMapper::fromArray($reader);
    }
}
