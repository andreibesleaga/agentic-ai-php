#!/usr/bin/env bash
#
# Run the `live` test group against REAL provider APIs.
#
# The default suite is keyless and offline by design; this script is the other
# half of the project's dual bar (plan §0.5): every example must ALSO work
# end-to-end against the real thing.
#
# Keys are not stored in this repo. They live in the TypeScript companion repo's
# gitignored `.env` files, which are the single source of truth for credentials
# across all three ports. This script sources the matching one per example.
#
# It never prints a key: each `.env` is sourced in a subshell with `set -a`, and
# only variable NAMES are ever echoed.
#
# Usage:
#   ./scripts/live.sh              # every example that has a live test
#   ./scripts/live.sh ch04 ch05    # only matching suites
#
# Exit: 0 if every selected live suite passed, 1 otherwise, 2 if it cannot run.

set -uo pipefail
cd "$(dirname "$0")/.." || exit 2

PHP="${PHP_BIN:-}"
if [ -z "$PHP" ]; then
  if [ -x "$HOME/.local/php-static/php" ]; then PHP="$HOME/.local/php-static/php"
  elif command -v php >/dev/null 2>&1; then PHP="$(command -v php)"
  else echo "live: no PHP binary found (set PHP_BIN)." >&2; exit 2; fi
fi

TS_REPO="${TS_REPO:-$HOME/work/BOOK/agentic-ai-architectures}"
if [ ! -d "$TS_REPO/examples" ]; then
  echo "live: TypeScript repo not found at $TS_REPO (set TS_REPO)." >&2; exit 2
fi

# suite | the TypeScript example whose .env carries the right credentials
#
# The mapping is not always the same chapter: a PHP example needs whichever
# provider it actually calls, and several chapters share one key.
SUITES="
ch01|ch01-landscape/enterprise-risk-auditor:ch01-landscape/eco-pharma-redesigner:ch08-kanban-pattern/multi-agent-etl
ch03|ch03-agentic-patterns/patterns-sampler
ch04|ch04-agentic-shift/research-loop
ch05|ch05-agentic-data/memory-data
ch07|ch03-agentic-patterns/patterns-sampler
ch08|ch08-kanban-pattern/multi-agent-etl
ch10|ch10-team-archetypes/archetype-arena
ch11|ch11-a2a-protocol/concierge-vendor
ch12|ch12-mcp-protocol/enterprise-telemetry
ch13|ch13-advanced-agentic/personal-agent
ch14|ch14-observability-testing-economics/observable-agent
ch15|ch15-governance/compliance-proxy
ch16|ch16-future-scalable-evolving/hybrid-agent
ch17|ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper
"

pass=0; fail=0; skipped=0; none=0
failed_suites=()

while IFS='|' read -r suite envpath; do
  [ -n "$suite" ] || continue

  if [ "$#" -gt 0 ]; then
    matched=0
    for filter in "$@"; do [ "$filter" = "$suite" ] && matched=1; done
    [ "$matched" -eq 1 ] || continue
  fi

  # A suite may need credentials from more than one TypeScript example (ch01
  # holds a Tavily-backed auditor and a Gemini-backed redesigner). Colon-separate
  # them; all are sourced, left to right.
  missing=""
  for one in ${envpath//:/ }; do
    [ -f "$TS_REPO/examples/$one/.env" ] || missing="$missing $one"
  done
  if [ -n "$missing" ]; then
    printf '%-6s skipped (no .env at%s)\n' "$suite" "$missing"
    skipped=$((skipped + 1)); continue
  fi

  printf '%-6s ' "$suite"

  # Subshell + `set -a` so the keys exist only for this one run and are never
  # echoed. RUN_LIVE_TESTS is the opt-in the live tests check for.
  out=$(
    set -a
    for one in ${envpath//:/ }; do
      # shellcheck disable=SC1090
      . "$TS_REPO/examples/$one/.env" >/dev/null 2>&1
    done

    # Several examples read a differently-named variable than the TypeScript
    # original does. Bridge them rather than editing anyone's .env.
    : "${GEMINI_API_KEY:=${GOOGLE_GENERATIVE_AI_API_KEY:-${GOOGLE_API_KEY:-}}}"
    : "${GOOGLE_API_KEY:=${GOOGLE_GENERATIVE_AI_API_KEY:-}}"
    export GEMINI_API_KEY GOOGLE_API_KEY
    export RUN_LIVE_TESTS=1
    set +a
    timeout 600 "$PHP" vendor/bin/phpunit --testsuite "$suite" --group live 2>&1
  )
  status=$?

  summary=$(printf '%s' "$out" | grep -oE 'OK \([0-9]+ test[^)]*\)|Tests: [0-9]+[^.]*\.|No tests executed' | tail -1)

  # "No tests executed" exits 0 but verifies nothing. Reporting it as PASS would
  # be the same lie as a gate that never ran, so it gets its own outcome.
  if printf '%s' "$out" | grep -q 'No tests executed'; then
    printf 'NO LIVE TESTS (suite has no #[Group(\x27live\x27)] cases)\n'
    none=$((none + 1))
  elif [ "$status" -eq 0 ]; then
    printf 'PASS  %s\n' "${summary:-ok}"
    pass=$((pass + 1))
  else
    printf 'FAIL (exit %s)  %s\n' "$status" "${summary:-}"
    printf '%s\n' "$out" | tail -20 | sed 's/^/    | /'
    fail=$((fail + 1)); failed_suites+=("$suite")
  fi
done <<< "$SUITES"

echo
[ "$skipped" -gt 0 ] && echo "live: $skipped suite(s) skipped (no .env)."
[ "$none" -gt 0 ] && echo "live: $none suite(s) have no live tests to run."
if [ "$fail" -eq 0 ]; then
  echo "live: $pass suite(s) passed against real providers."
  exit 0
fi
echo "live: $pass passed, $fail FAILED: ${failed_suites[*]}"
exit 1
