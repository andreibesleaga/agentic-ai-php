# Local model runs

As of 2026-12-19. One live run per example against Ollama (`http://localhost:11434/v1`) with `gemma3:4b`, on one laptop. The model is non-deterministic, so another run can differ (the `hierarchical` failure below did not happen inside `compare`). Times are wall-clock. These runs are not part of the test suite or CI.

Environment for every run:

```
OPENROUTER_BASE_URL=http://localhost:11434/v1
OPENROUTER_API_KEY=ollama
OPENROUTER_MODEL=gemma3:4b
OPENROUTER_MODEL_SMALL=gemma3:4b      # patterns-sampler and archetype-arena
OPENROUTER_MODEL_FRONTIER=gemma3:4b   # patterns-sampler and archetype-arena
```

| Example | Command | Exit | Time | What happened |
| ------- | ------- | ---- | ---- | ------------- |
| patterns-sampler | `php examples/ch03-agentic-patterns/patterns-sampler/bin/main.php` (all demos) | 255 | 163 s | Demos 01 to 03 ran, then demo 04 stopped the whole run (see below). |
| patterns-sampler, demo 01 | `... bin/main.php 01` | 0 | 147 s | The model answered `right` on every turn, including on dirty cells, so the corridor was still dirty after 10 turns. |
| patterns-sampler, demo 02 | `... bin/main.php 02` | 0 | 89 s | Accepted at pass 1 with a score of 95. |
| patterns-sampler, demo 03 | `... bin/main.php 03` | 0 | 76 s | The final step was not in the `{answer: string}` shape twice, and the model called the same tool again. Ended with "no final answer within step budget". |
| patterns-sampler, demo 04 | `... bin/main.php 04` | 255 | 116 s | The plan did not match `{id, deps, kind}`: uncaught `RuntimeException` "planner returned bad plan". |
| patterns-sampler, demo 05 | `... bin/main.php 05` | 0 | 22 s | Researcher, writer and editor ran; 3 calls. |
| patterns-sampler, demo 06 | `... bin/main.php 06` | 0 | 32 s | Accepted at round 1 with a score of 85. |
| patterns-sampler, demo 07 | `... bin/main.php 07` | 0 | 96 s | Three tasks routed, all to the one local model. The hard task took 58 s. |
| patterns-sampler, demo 08 | `... bin/main.php 08` | 0 | 113 s | Chain sales, tech, billing. The sales reply invented a "Gold plan" at $499 a month. |
| archetype-arena | `php examples/ch10-team-archetypes/archetype-arena/bin/main.php compare` | 0 | 360 s | All four archetypes resolved 4 of 4 tickets. In `blackboard`, specialist `account` claimed all four rounds at confidence 0.9. Some replies kept the placeholder "[Your Company Name]". |
| archetype-arena, hierarchical | `... bin/main.php hierarchical` | 255 | 27 s | Uncaught `RuntimeException`: agent "supervisor-qa" produced unparseable output twice ("approved: expected a boolean"). |
| archetype-arena, consensus | `... bin/main.php consensus` | 0 | 38 s | 4 of 4 tickets resolved, 12 calls. |
| archetype-arena, roundrobin | `... bin/main.php roundrobin` | 0 | 23 s | 4 of 4 tickets resolved, 8 calls. |
| archetype-arena, blackboard | `... bin/main.php blackboard` | 0 | 30 s | 4 of 4 tickets resolved, 24 calls; same single-claimant pattern as above. |
| hybrid-agent | MCP server: `php -S 127.0.0.1:18080 -d output_buffering=0 .../hybrid-agent/src/server.php` (with `MCP_DB_DIR` and `MCP_SESSION_DIR` in a temp folder); agent: `MCP_ENDPOINT=http://127.0.0.1:18080/mcp REFLECTIONS_PATH=<temp file> php .../hybrid-agent/bin/main.php` | 0 | 3 s | The planner returned a valid one-step plan (`query_orders`, 3 orders); the tool returned three rows; `ok: true`, 346 tokens (the offline plan uses 29). |

## Not possible without a code change

Nothing. All three examples reach an OpenAI-compatible endpoint once `OPENROUTER_BASE_URL` is read from the environment.

## Notes

- `patterns-sampler` and `archetype-arena` continue from the script when a live call throws, and print `live call failed` on stderr. No such line appeared in any run: the failures above are bad model output, not failed calls.
- `OPENROUTER_BASE_URL` is accepted only with `https`, or `http` to `localhost`, `127.0.0.1` or `[::1]`. Any other value raises an `InvalidArgumentException`.
