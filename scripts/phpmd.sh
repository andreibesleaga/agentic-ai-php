#!/usr/bin/env bash
#
# Run PHPMD one path at a time.
#
# WHY ONE PATH AT A TIME: PHPMD 2.15 corrupts its own results when given several
# paths in a single invocation — it attributes metrics from one file's method to a
# same-named method in another file. Measured here: a two-directory scan reported
# `Blackboard::run()` as "73 lines, cyclomatic complexity 13" when that method is
# 25 lines, and no 73-line `run()` exists anywhere in the scanned tree. Scanning
# the same directory alone reports it correctly (and instead flags the genuinely
# long `runRound()`). It is NOT the result cache — the bug reproduces with no
# cache file present. A static-analysis report you cannot trust is worse than none.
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

paths=("$@")
if [ "${#paths[@]}" -eq 0 ]; then
  mapfile -t paths < <(find examples -mindepth 2 -maxdepth 2 -type d | sort)
fi

fail=0
for p in "${paths[@]}"; do
  [ -d "$p" ] || continue
  out=$("$PHP" vendor/bin/phpmd "$p" text phpmd.xml 2>&1)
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
