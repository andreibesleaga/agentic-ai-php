# Contributing

Thanks for reading the book and looking at the code. This repository is the experimental PHP
translation of the book's TypeScript companion code, and one constraint shapes everything below:
**the `main` branch is frozen to the book.**

## The two branches

| Branch | Purpose | Accepting changes? |
| ------ | ------- | ------------------ |
| `main` | Frozen to the book, like the TypeScript repo; tag `v1.0.0-print` marks it. | No. Every fix — security, correctness or documentation — goes to `updates`. |
| `updates` | Fixes made after the book. | Yes. **Send pull requests here.** |

If you have found an error in a printed listing, report it against the TypeScript repository
([`agentic-ai-architectures`](https://github.com/andreibesleaga/agentic-ai-architectures)), which
is the canonical source.

## Reporting an issue

Issues are welcome, especially:

- A `README.md`, `docs/PRODUCT.md` or `llms.txt` claim that is not true of the code (wrong test
  counts, wrong commands, wrong architecture description).
- An example that fails to run from a clean clone by following its README.
- A difference from the TypeScript original that
  [KNOWN-DIFFERENCES.md](./KNOWN-DIFFERENCES.md) does not explain.

Please say which **branch** and which **project folder**, paste the exact command and its output,
and include your PHP and Composer versions. For security reports, follow
[SECURITY.md](./SECURITY.md) instead of opening a public issue.

## Running things locally

There is one root `composer.json` for every example except the nested Laravel app in
`examples/ch01-landscape/customer-support`, which has its own:

```bash
composer install     # from the lockfile
composer test        # full offline suite, keyless
composer smoke       # every CLI entry point exits 0 with all API keys unset
composer check       # cs-fixer + PHPStan 9 + PHPMD + Rector drift + tests
(cd examples/ch01-landscape/customer-support && composer install && php artisan test)
```

The verified toolchain is in the root [README](./README.md#verified-toolchain-target-baseline).

CI ([`ci.yml`](./.github/workflows/ci.yml)) runs on every push and pull request to `main` and
`updates`, with every provider key set to empty: PHPUnit and the smoke run on PHP 8.3 and 8.4
(8.5 advisory), static analysis and `composer audit` on 8.3, and `php artisan test` for the nested
Laravel app. The `live` group (`./scripts/live.sh`, which reads keys from a TypeScript-repo checkout given by TS_REPO, or `phpunit --group live` with keys in the environment) is not run in CI.

## What a good change looks like

- **Every default test suite runs offline and keyless.** An API key must always be optional, with
  a deterministic fallback behind the same seam. A test that needs the network belongs in the
  `live` group.
- **No wall-clock or timing-dependent assertions.** Inject a clock instead.
- **The lockfiles are the reproducible surface.** Commit `composer.lock` (and the nested app's)
  with any dependency change, and keep updates within the current major version.
- **Docs must stay true.** If you change a test count, a command, a file layout or an architecture
  decision, update that project's `README.md`, its `docs/PRODUCT.md` and its `llms.txt` in the
  same change.
- **Keep it small and readable.** These examples are teaching artefacts; the clearest version that
  demonstrates the pattern beats the most complete one.
- Run `composer check` (and `php artisan test` if you touched the nested app) before opening the
  PR, and say in the PR what you ran and what you saw.

## Licence

Contributions are accepted under the repository's licence: MIT (see [LICENSE](./LICENSE)).
