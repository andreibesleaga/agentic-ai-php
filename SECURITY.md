# Security Policy

This repository is the experimental **PHP translation of the companion code for a book**. Every
project here exists to teach an architectural pattern in the smallest readable form. Some examples
deliberately demonstrate unhardened behaviour so the book can discuss it. Please read the next
section before reporting anything.

## Intentionally unhardened by design

These are teaching artefacts, not defects. They are documented as such in each project's
`README.md` and in [KNOWN-DIFFERENCES.md](./KNOWN-DIFFERENCES.md):

- **`ch16-future-scalable-evolving/hybrid-agent` — `LocalSandbox`.** It hands model-generated
  commands to `/bin/sh` on the host with **no isolation**; only the working directory and a
  timeout change. This port ships no Kubernetes sandbox; the orchestrator only sees the
  `AgentSandbox` interface, so a real one is a constructor change. Never point `LocalSandbox` at
  untrusted input.
- **Guardrail demos are illustrative.** The heuristic firewall, the PII detector and the YAML
  policy engine in `ch15-governance/compliance-proxy`, and the validators elsewhere, are
  teaching-scale implementations. They are not a substitute for a reviewed security product.

## Supported versions

| Branch | What it is | Security updates |
| ------ | ---------- | ---------------- |
| `main` | The released state (the newest `v1.x` tag); `updates` is fast-forwarded into it only when an erratum is released (tag `v1.0.0-print` marks the 21 Oct 2026 print baseline). | No — `main` receives no direct changes. |
| `updates` | Fixes made after the book. | Yes — security fixes and dependency updates land here. |

If you are evaluating the dependency posture, or running an example anywhere other than a local
machine, use `updates`.

## Reporting a vulnerability

Please report privately through GitHub, not in a public issue:

**Security → Advisories → Report a vulnerability** on this repository
(<https://github.com/andreibesleaga/agentic-ai-php/security/advisories/new>).

Include the project folder, the branch, the commands to reproduce, and what an attacker gains. You
should get an acknowledgement within about a week; this is a book companion maintained by one
author, so please allow reasonable time.

### In scope

- Anything that lets example code harm a reader who follows the documented steps.
- Committed secrets or credentials (none should exist; the only `.env` files tracked are
  `.env.example` templates).
- A security-relevant claim in a `README.md` or `docs/PRODUCT.md` that is untrue of the code.

### Out of scope

- The intentionally unhardened items listed above.
- Advisories in `main`'s locked dependencies, unless reachable from a documented code path.
- Findings that require already having code execution on the reader's machine.

## Using these examples

Treat every project as a starting point for learning, not as production-ready code. Before adapting
anything here: supply your own secrets management, review the trust boundary of any sandbox or
tool-calling surface, and resolve dependencies against current versions.
