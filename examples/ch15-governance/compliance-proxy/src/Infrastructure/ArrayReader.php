<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;

/**
 * The narrowing seam for everything this proxy decodes.
 *
 * A compliance proxy is, definitionally, a program that trusts nothing it is
 * given: the request body, the JWT payload and `policies.yml` all arrive as
 * `mixed` and must become typed values before any rule looks at them. Doing that
 * in one small reader — rather than with a `is_string(...) ? ... : throw` at
 * every field — is what keeps the mappers readable and PHPStan level 9 quiet.
 *
 * Every failure names the exact path that was wrong (`pii.patterns.0.regex`),
 * because "invalid policy file" is a useless thing to tell an operator at 3am.
 */
final readonly class ArrayReader
{
    /** @param array<array-key, mixed> $data */
    private function __construct(
        private array $data,
        private string $path,
    ) {
    }

    /** @throws MalformedDataException when `$value` is not an array */
    public static function from(mixed $value, string $path = ''): self
    {
        if (!is_array($value)) {
            throw new MalformedDataException(sprintf('%s must be a mapping, got %s', self::label($path), get_debug_type($value)));
        }

        return new self($value, $path);
    }

    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    public function string(string $key, ?string $default = null): string
    {
        $value = $this->data[$key] ?? null;
        if ($value === null && $default !== null) {
            return $default;
        }
        if (!is_string($value)) {
            throw $this->wrong($key, 'a string', $value);
        }

        return $value;
    }

    public function nullableString(string $key): ?string
    {
        $value = $this->data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw $this->wrong($key, 'a string or null', $value);
        }

        return $value;
    }

    public function int(string $key, ?int $default = null): int
    {
        $value = $this->data[$key] ?? null;
        if ($value === null && $default !== null) {
            return $default;
        }
        if (!is_int($value)) {
            throw $this->wrong($key, 'an integer', $value);
        }

        return $value;
    }

    public function nullableInt(string $key): ?int
    {
        $value = $this->data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_int($value)) {
            throw $this->wrong($key, 'an integer or null', $value);
        }

        return $value;
    }

    public function bool(string $key, bool $default): bool
    {
        $value = $this->data[$key] ?? null;
        if ($value === null) {
            return $default;
        }
        if (!is_bool($value)) {
            throw $this->wrong($key, 'a boolean', $value);
        }

        return $value;
    }

    /** @return list<string> */
    public function stringList(string $key): array
    {
        $strings = [];
        foreach ($this->rawList($key) as $index => $value) {
            if (!is_string($value)) {
                throw $this->wrong("{$key}.{$index}", 'a string', $value);
            }
            $strings[] = $value;
        }

        return $strings;
    }

    /** @throws MalformedDataException when the key is absent or not a mapping */
    public function section(string $key): self
    {
        return self::from($this->data[$key] ?? null, $this->child($key));
    }

    public function optionalSection(string $key): ?self
    {
        return isset($this->data[$key]) ? $this->section($key) : null;
    }

    /** @return list<self> */
    public function sectionList(string $key): array
    {
        $sections = [];
        foreach ($this->rawList($key) as $index => $value) {
            $sections[] = self::from($value, $this->child("{$key}.{$index}"));
        }

        return $sections;
    }

    /** @return array<string, self> */
    public function sectionMap(string $key): array
    {
        $sections = [];
        foreach ($this->section($key)->data as $name => $value) {
            $sections[(string) $name] = self::from($value, $this->child("{$key}.{$name}"));
        }

        return $sections;
    }

    /** @return array<int, mixed> */
    private function rawList(string $key): array
    {
        $value = $this->data[$key] ?? null;
        if (!is_array($value)) {
            throw $this->wrong($key, 'a list', $value);
        }

        return array_values($value);
    }

    private function child(string $key): string
    {
        return $this->path === '' ? $key : "{$this->path}.{$key}";
    }

    private function wrong(string $key, string $expected, mixed $actual): MalformedDataException
    {
        return new MalformedDataException(sprintf(
            '%s must be %s, got %s',
            self::label($this->child($key)),
            $expected,
            get_debug_type($actual),
        ));
    }

    private static function label(string $path): string
    {
        return $path === '' ? 'value' : "`{$path}`";
    }
}
