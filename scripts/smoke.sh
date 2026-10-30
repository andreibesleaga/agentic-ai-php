#!/usr/bin/env bash
#
# Keyless smoke test: run every example's CLI entry point with NO API keys and
# assert it exits 0.
#
# This is the executable form of the repo's central invariant: every example
# runs end-to-end offline, because each LLM touchpoint falls back to
# deterministic output when no key is present. If an example only works with a
# key, it fails here.
#
# The API-key variables are actively UNSET (not merely "assumed absent"), so a
# developer with a populated shell or a sourced .env gets the same result as CI.
#
# Examples whose entry point is a long-lived server (an MCP stdio server, a
# `php -S` router) have no `bin/main.php` to run to completion; those are
# smoke-tested by their own e2e suites, which spawn the process, poll it for
# readiness and shut it down. This script deliberately does not try to run them.
# The nested Laravel app (it has an `artisan` file) is skipped too: its suite
# runs through `php artisan test` in its own directory.
#
# Usage:
#   ./scripts/smoke.sh            # all examples
#   ./scripts/smoke.sh ch11 ch12  # only examples whose path matches a filter
#
# Exit status: 0 if every entry point exited 0, 1 otherwise; 2 if it could not
# run at all or no entry point matched the filters (a silent "everything passed"
# from a missing binary is worse than a loud failure — see scripts/phpmd.sh for
# the same lesson learned the hard way).

set -uo pipefail

cd "$(dirname "$0")/.." || exit 2

# Resolve a usable PHP. On some machines the system PHP lacks required
# extensions, so a static build lives in ~/.local/php-static. In CI, `php` is on
# PATH and this falls through to it.
PHP="${PHP_BIN:-}"
if [ -z "$PHP" ]; then
  if [ -x "$HOME/.local/php-static/php" ]; then PHP="$HOME/.local/php-static/php"
  elif command -v php >/dev/null 2>&1; then PHP="$(command -v php)"
  else echo "smoke: no PHP binary found (set PHP_BIN)." >&2; exit 2; fi
fi
if [ ! -f vendor/autoload.php ]; then
  echo "smoke: vendor/autoload.php missing — run 'composer install' first." >&2; exit 2
fi

# Per-example timeout. The slowest entry points spawn a subprocess.
TIMEOUT="${SMOKE_TIMEOUT:-120}"

# Cleared for every run so the offline path is what actually gets exercised.
KEY_VARS=(
  ANTHROPIC_API_KEY OPENAI_API_KEY OPENROUTER_API_KEY
  GOOGLE_API_KEY GEMINI_API_KEY GOOGLE_GENERATIVE_AI_API_KEY
  TAVILY_API_KEY FIRECRAWL_API_KEY TELEGRAM_BOT_TOKEN
  INSPECTOR_INGESTION_KEY
)

pass=0
fail=0
skipped=0
failed_examples=()
skipped_examples=()

for example in $(find examples -mindepth 2 -maxdepth 2 -type d | sort); do
  label="${example#examples/}"

  # Optional filters: run only examples whose path contains one of the args.
  if [ "$#" -gt 0 ]; then
    matched=0
    for filter in "$@"; do
      case "$label" in *"$filter"*) matched=1 ;; esac
    done
    [ "$matched" -eq 1 ] || continue
  fi

  entry="$example/bin/main.php"
  if [ -f "$example/artisan" ]; then
    printf '%-58s skipped (nested Laravel app — tested by php artisan test in its directory)\n' "$label"
    skipped=$((skipped + 1))
    skipped_examples+=("$label")
    continue
  fi
  if [ ! -f "$entry" ]; then
    printf '%-58s skipped (no bin/main.php — server example, covered by its e2e suite)\n' "$label"
    skipped=$((skipped + 1))
    skipped_examples+=("$label")
    continue
  fi

  printf '%-58s ' "$label"

  output=$(env "${KEY_VARS[@]/#/--unset=}" \
    timeout "$TIMEOUT" "$PHP" "$entry" 2>&1)
  status=$?

  if [ "$status" -eq 0 ]; then
    printf 'ok\n'
    pass=$((pass + 1))
  else
    if [ "$status" -eq 124 ]; then
      printf 'FAILED (timed out after %ss)\n' "$TIMEOUT"
    else
      printf 'FAILED (exit %s)\n' "$status"
    fi
    # Last few lines are almost always the fatal that matters.
    printf '%s\n' "$output" | tail -15 | sed 's/^/    | /'
    fail=$((fail + 1))
    failed_examples+=("$label")
  fi
done

echo
if [ $((pass + fail)) -eq 0 ]; then
  echo 'smoke: no entry point matched.' >&2
  exit 2
fi

if [ "$skipped" -gt 0 ]; then
  echo "smoke: ${skipped} example(s) skipped (no bin/main.php):"
  for label in "${skipped_examples[@]}"; do echo "  - ${label}"; done
  echo
fi

if [ "$fail" -eq 0 ]; then
  echo "smoke: ${pass} entry point(s) exited 0 with no API keys set."
  exit 0
fi

echo "smoke: ${pass} passed, ${fail} FAILED:"
for label in "${failed_examples[@]}"; do
  echo "  - ${label}"
done
exit 1
