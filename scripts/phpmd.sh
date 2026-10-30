#!/usr/bin/env bash
#
# Run PHPMD one path at a time, with a throwaway metrics cache.
#
# WHY A THROWAWAY CACHE: PDepend (which PHPMD uses to compute metrics) keeps an
# analyzer cache under $HOME/.pdepend, and a stale entry there makes this gate
# report metrics for code that no longer exists. Measured on this repo: the same
# example, byte-identical, reported **16 violations with the developer's real
# HOME and 0 with an empty one** — including a claim that a 27-line method was
# 79 lines. A gate that reports yesterday's code is worse than no gate, so every
# run below gets a fresh cache directory and PDepend has nothing stale to serve.
# (Cost: the cache is what PDepend's speed comes from, so runs are slower. For a
# correctness gate that is the right trade.)
#
# WHY ONE PATH AT A TIME: multi-path invocations were separately observed
# attributing one file's metrics to a same-named method in another file. That
# observation was made *before* the cache problem above was understood, so it may
# well have been the same root cause; scanning one path per invocation is kept
# anyway because it costs nothing and makes each report attributable.
#
# Usage: ./scripts/phpmd.sh [path ...]     (defaults to every example directory)
# Exit:  0 = every path clean, 1 = violations found, 2 = could not run at all.
set -uo pipefail
cd "$(dirname "$0")/.." || exit 2

# Resolve a usable PHP. On this machine the system PHP lacks required extensions,
# so a static build lives in ~/.local/php-static. Never assume `php` is on PATH:
# if the binary is missing, PHPMD exits 127 with no output, which a naive check
# reads as "no violations" — a gate that passes because it never ran. (This
# script shipped with exactly that bug once; hence the explicit handling below.)
PHP="${PHP_BIN:-}"
if [ -z "$PHP" ]; then
  if [ -x "$HOME/.local/php-static/php" ]; then PHP="$HOME/.local/php-static/php"
  elif command -v php >/dev/null 2>&1; then PHP="$(command -v php)"
  else echo "phpmd: no PHP binary found (set PHP_BIN)." >&2; exit 2; fi
fi
if [ ! -f vendor/bin/phpmd ]; then
  echo "phpmd: vendor/bin/phpmd missing — run 'composer install' first." >&2; exit 2
fi

rm -f .phpmd.result-cache.php

# A per-run HOME, so PDepend writes its analyzer cache into a scratch directory
# and can never read one written by an earlier run. Removed on exit, including
# on Ctrl-C. PHPMD needs nothing else from HOME.
CACHE_HOME="$(mktemp -d)"
trap 'rm -rf "$CACHE_HOME"' EXIT INT TERM

paths=("$@")
if [ "${#paths[@]}" -eq 0 ]; then
  mapfile -t paths < <(find examples -mindepth 2 -maxdepth 2 -type d | sort)
fi

fail=0
for p in "${paths[@]}"; do
  [ -d "$p" ] || continue
  # --exclude: the nested Laravel app has its own vendor/ tree (about 11,000
  # files once installed), which PHPStan and php-cs-fixer skip too.
  out=$(HOME="$CACHE_HOME" "$PHP" vendor/bin/phpmd "$p" text phpmd.xml --exclude '*/vendor/*' 2>&1)
  status=$?
  count=$(printf '%s\n' "$out" | grep -c 'examples/')

  # PHPMD: 0 = clean, 1/2 = violations reported. Anything else means it could not
  # run — treat that as a hard failure rather than silently passing.
  if [ "$status" -gt 2 ]; then
    printf '%-58s COULD NOT RUN (exit %s)\n' "${p#examples/}" "$status"
    printf '%s\n' "$out" | head -5 | sed 's/^/  | /'
    fail=$((fail + 1))
    continue
  fi

  if [ "$count" -gt 0 ]; then
    printf '%-58s %s violation(s)\n' "${p#examples/}" "$count"
    printf '%s\n' "$out" | grep 'examples/' | sed 's|^.*/examples/|  examples/|'
    fail=$((fail + 1))
  else
    printf '%-58s clean\n' "${p#examples/}"
  fi
done

echo
if [ "$fail" -eq 0 ]; then echo "phpmd: all paths clean."; exit 0; fi
echo "phpmd: $fail path(s) with violations or errors."
exit 1
