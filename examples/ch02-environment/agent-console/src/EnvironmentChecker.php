<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * Builds the environment-readiness report.
 *
 * Ported from the TypeScript workstation's `apps/agent-console/src/environment-report.ts`,
 * but reshaped around what this port actually teaches. The TypeScript side is a
 * pnpm + Turborepo monorepo, so its "is this machine ready?" logic lives in
 * shell (`scripts/check-prereqs.sh`) while `environment-report.ts` merely
 * renders already-resolved local-model defaults. A single PHP example has no
 * workspace to shell out to, so both halves collapse into one report: the
 * machine questions live in {@see ToolchainChecks}, and the configuration
 * questions — which env vars resolve, and whether a local model is reachable —
 * live here.
 *
 * Every input is injected. This class reads no superglobal, opens no socket and
 * never calls `PHP_VERSION`, so the report is a pure function of its
 * constructor arguments. `bin/main.php` is the only place the real machine is
 * consulted.
 *
 * The report is a diagnostic, not a gate: a MISSING or UNREACHABLE line means an
 * optional capability is unconfigured, and every example in this repository
 * already falls back to a deterministic offline mode without it. That is why
 * `bin/main.php` exits 0 regardless of what is printed.
 */
final readonly class EnvironmentChecker
{
    /**
     * Env vars that always resolve, because each has a sane default. These are
     * never reported MISSING — only whether the machine overrode the default.
     *
     * @var array<string,string>
     */
    private const array CONFIG_VARS = [
        'OLLAMA_HOST' => LocalModels::DEFAULT_OLLAMA_HOST,
        'DEFAULT_CHAT_MODEL' => LocalModels::DEFAULT_CHAT_MODEL,
        'DEFAULT_AUTOCOMPLETE_MODEL' => LocalModels::DEFAULT_AUTOCOMPLETE_MODEL,
    ];

    /**
     * Optional secrets, taken from the TypeScript workstation's `.env.example`.
     * Presence is reported; the value is never echoed.
     *
     * @var list<string>
     */
    private const array SECRET_VARS = ['OPENAI_API_KEY', 'OPENROUTER_API_KEY'];

    /** @param array<string,string> $env the environment, injected — never `$_ENV`. */
    public function __construct(
        private array $env,
        private ToolchainChecks $toolchain,
        private ?ConnectivityProbe $probe = null,
    ) {
    }

    public function report(): EnvironmentReport
    {
        $models = $this->models();

        $checks = $this->toolchain->all();
        foreach (self::CONFIG_VARS as $name => $default) {
            $checks[] = $this->checkConfigVar($name, $default);
        }
        foreach (self::SECRET_VARS as $name) {
            $checks[] = $this->checkSecretVar($name);
        }
        $checks[] = $this->checkOllama($models->ollamaHost);

        return new EnvironmentReport($checks, $models, $this->nextSteps());
    }

    private function models(): LocalModels
    {
        return new LocalModels(
            $this->resolve('OLLAMA_HOST', LocalModels::DEFAULT_OLLAMA_HOST),
            $this->resolve('DEFAULT_CHAT_MODEL', LocalModels::DEFAULT_CHAT_MODEL),
            $this->resolve('DEFAULT_AUTOCOMPLETE_MODEL', LocalModels::DEFAULT_AUTOCOMPLETE_MODEL),
        );
    }

    private function checkConfigVar(string $name, string $default): CheckResult
    {
        $value = $this->raw($name);
        $detail = $value !== '' ? $value : "not set, using default: {$default}";

        return new CheckResult($name, Status::Ok, $detail);
    }

    private function checkSecretVar(string $name): CheckResult
    {
        if ($this->raw($name) === '') {
            return new CheckResult($name, Status::Missing, 'not set - optional, offline fallback used');
        }

        // Presence only. Printing even a prefix of a key is how keys end up in
        // pasted terminal output, and nothing here needs the value.
        return new CheckResult($name, Status::Ok, 'set (value redacted)');
    }

    private function checkOllama(string $host): CheckResult
    {
        if ($this->probe === null) {
            return new CheckResult('ollama-connectivity', Status::Skipped, 'no probe supplied');
        }

        try {
            $reachable = $this->probe->isReachable($host);
        } catch (\Throwable $e) {
            // Deliberately broad, and the only broad catch in this example: a
            // diagnostic tool that dies because its own optional probe misbehaved
            // is worse than useless. A probe failure is data, never a crash.
            return new CheckResult('ollama-connectivity', Status::Unreachable, "{$host} ({$e->getMessage()})");
        }

        return $reachable
            ? new CheckResult('ollama-connectivity', Status::Ok, $host)
            : new CheckResult('ollama-connectivity', Status::Unreachable, $host);
    }

    private function raw(string $name): string
    {
        return trim($this->env[$name] ?? '');
    }

    private function resolve(string $name, string $default): string
    {
        $value = $this->raw($name);

        return $value !== '' ? $value : $default;
    }

    /** @return list<string> */
    private function nextSteps(): array
    {
        return [
            'Run composer install, then php vendor/bin/phpunit before editing later chapter examples.',
            'Start Ollama locally (native install, or docker compose up -d ollama in the '
                . 'TypeScript workspace) for a local-first model loop.',
            'Set OPENAI_API_KEY or OPENROUTER_API_KEY only if you want a hosted-model fallback.',
        ];
    }
}
