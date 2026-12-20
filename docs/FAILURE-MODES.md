# Failure modes

Each row below points to a test in the offline suite, which needs no API key and no network. Run the whole suite with `composer test` (it runs `phpunit`; CI runs `vendor/bin/phpunit --testdox`). Tests are listed by file name; where two examples have a test file of the same name, the path from the repository root is given.

As of 20 December 2026.

## Kinds of failure

| Kind | What it means here |
| ---- | ------------------ |
| Model call fails or times out | The provider call raises an exception: bad key, dropped connection, proxy, provider error. |
| Rate limit (HTTP 429) and retry | The provider, or a proxy in front of it, answers 429, and the code decides whether to retry. |
| Malformed or truncated model output | The call succeeds but the text is not JSON, is the wrong shape, or has a block missing. |
| Output fails schema validation | The output is valid JSON but a field is missing, has the wrong type or is out of range. |
| Empty, partial or noisy input | A tool argument, request body, file or message is empty, too short, too large or unreadable. |
| Tool or external service fails | A tool, a remote agent, an upstream HTTP service or a child process fails or hangs. |
| Crash and resume | A run restarts from saved state, or saved state is missing or damaged. |
| Limit reached (steps, tokens, budget, loop) | An iteration, token, time or budget cap ends the run. |
| Unsafe input or action refused | A request, path, sender or plan is refused before it does anything. |

## Index

### 1. Model call fails or times out

| Example | What the code does | Test |
| ------- | ------------------ | ---- |
| `examples/ch04-agentic-shift/research-loop/` | `SafeClient` calls the live client. Any exception is caught and the offline client's canned reply is returned instead. | `examples/ch04-agentic-shift/research-loop/tests/Integration/OfflineSeamTest.php` › `testTheSafeClientFallsBackToTheSameDeterministicOutputWhenTheCallThrows` |
| `examples/ch08-kanban-pattern/multi-agent-etl/` | `FallbackProvider::chat` catches any exception from the live provider and returns the fixture provider's answer for that card. | `FallbackProviderTest.php` › `testAFailedLiveCallDegradesToTheDeterministicFixtureOutput` |
| `examples/ch11-a2a-protocol/concierge-vendor/` | `Llm::summarizeInventory` catches any exception from the completer and returns the template sentence. | `examples/ch11-a2a-protocol/concierge-vendor/tests/LlmTest.php` › `test_it_falls_back_to_the_template_when_the_live_call_throws` |
| `examples/ch13-advanced-agentic/personal-agent/` | `Orchestrator::callModel` catches the exception and returns a refused result with reason `LlmError` and the fixed message "The model call failed.", never the exception text. The `llm.call` span records the exception class, not its text. | `OrchestratorBudgetTest.php` › `a_broken_model_client_becomes_a_typed_llm_error_not_an_exception` |
| `examples/ch14-observability-testing-economics/observable-agent/` | `AnthropicVerifierClient::judge` catches any exception and returns the offline verifier reply, which passes the answer. | `AnthropicVerifierClientTest.php` › `the_verifier_lane_degrades_to_the_offline_reply_when_the_transport_fails` |
| `examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/` | `GeminiAnalysisClient::analyzeImage` catches the exception and returns a failed analysis holding the error message. The other images still run. | `GeminiAnalysisClientTest.php` › `testAThrowingModelBecomesAStatusErrorNotAnException` |

### 2. Rate limit (HTTP 429) and retry

| Example | What the code does | Test |
| ------- | ------------------ | ---- |
| `examples/ch04-agentic-shift/research-loop/` | `ClientFactory` sets the SDK's retries to 0, so a failed call is exactly one request. The loop does not wait and retry. | `AnthropicClientTest.php` › `testAFailedCallIsNotRetried` |
| `examples/ch13-advanced-agentic/personal-agent/` | A 429 reply is raised by the SDK as a typed `APIException`. `SafeLlmClient` then degrades to the offline client. | `SdkLlmClientTest.php` › `a_non_two_hundred_reply_raises_a_typed_sdk_exception` |
| `examples/ch14-observability-testing-economics/observable-agent/` | The verifier client has retries off. A 429 produces one request, then the offline reply. | `AnthropicVerifierClientTest.php` › `a_failed_call_is_not_retried` |
| `examples/ch12-mcp-protocol/enterprise-telemetry/` | `OpenRouterSummarizer` catches any provider exception (the test throws "429 rate limited") and returns the template sentence. | `OpenRouterSummarizerTest.php` › `it_falls_back_to_the_template_when_the_provider_throws` |
| `examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/` | A failed evolution call becomes the report text "Evolution analysis failed: 429 Too Many Requests", with progression set to inconclusive. | `GeminiAnalysisClientTest.php` › `testAFailedEvolutionBecomesAReviewableSentenceInTheCombinedReport` |
| `examples/ch15-governance/compliance-proxy/` | The proxy has its own per-agent limit. Above it the proxy answers 429 with "Rate limit exceeded. Retry after Ns" and the upstream is not called. | `ServerTest.php` › `it_rate_limits_repeated_requests_from_the_same_agent` |

### 3. Malformed or truncated model output

| Example | What the code does | Test |
| ------- | ------------------ | ---- |
| `examples/ch01-landscape/eco-pharma-redesigner/` | `GeminiModel` throws `MalformedResponseException` when the response has no candidate, no text part, text that is not JSON, or JSON that is not an object. | `GeminiModelTest.php` › `testItRejectsACandidateThatIsNotAJsonObject` |
| `examples/ch03-agentic-patterns/patterns-sampler/` | `Json::decode` returns `ok => false` with an "invalid JSON" message instead of throwing. It also strips a Markdown code fence first. | `examples/ch03-agentic-patterns/patterns-sampler/tests/LlmTest.php` › `testJsonDecodeRejectsInvalidJsonWithTypedError` |
| `examples/ch04-agentic-shift/research-loop/` | `AnthropicClient` throws `MalformedResponseException` when the stop reason is `tool_use` but the reply has no `tool_use` block. | `AnthropicClientTest.php` › `testItRejectsAToolUseStopReasonWithNoToolUseBlock` |
| `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | `LlmProposer` falls back to the first scripted plan when the model's text cannot be decoded as JSON. | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests/Unit/LlmSeamTest.php` › `testUnparseableModelOutputAlsoFallsBack` |
| `examples/ch13-advanced-agentic/personal-agent/` | A 200 reply with an HTML body makes the SDK raise a `TypeError`. `SafeLlmClient` catches it and returns the offline trace. | `SdkLlmClientTest.php` › `the_seam_degrades_to_the_scripted_trace_even_on_a_type_error` |
| `examples/ch16-future-scalable-evolving/hybrid-agent/` | When the reply is not JSON, `OpenRouterPlanner` returns a candidate holding only `_parseError`. The loop rejects it as a schema failure and asks again. | `OpenRouterPlannerTest.php` › `prose_instead_of_json_becomes_a_parse_error_the_loop_can_reject` |

### 4. Output fails schema validation

| Example | What the code does | Test |
| ------- | ------------------ | ---- |
| `examples/ch01-landscape/eco-pharma-redesigner/` | `SchemaParser` throws `InvalidAnalysisException` that names the bad field path, for example `EsgOutput.proposedAlternatives[0].material`. | `SchemaParserTest.php` › `testItRejectsAMalformedEsgOutput` |
| `examples/ch05-agentic-data/memory-data/` | `ResearchBriefValidator` throws `ValidationException` that lists every bad field in one message, separated by a vertical bar. | `ResearchBriefValidatorTest.php` › `it_lists_every_violated_field_so_the_model_can_self_correct` |
| `examples/ch06-memory-patterns/experience-buffer/` | `ExperienceBuffer::add` validates the record first. A record with a negative priority raises `InvalidExperienceException` and is not stored. | `ExperienceBufferTest.php` › `testARejectedRecordNeverReachesTheBuffer` |
| `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | A plan with a step that cites no evidence is refused by the gate. The refusal reason is passed to the proposer on the next attempt. | `ReasoningLoopTest.php` › `testARefusalIsFedBackToTheProposerRatherThanRetriedBlindly` |
| `examples/ch12-mcp-protocol/enterprise-telemetry/` | A `customerId` shorter than five characters fails the tool's `minLength` schema. The server answers JSON-RPC error -32602 and the handler does not run. | `McpProtocolTest.php` › `b_a_customer_id_shorter_than_five_is_rejected_before_the_handler_runs` |
| `examples/ch16-future-scalable-evolving/hybrid-agent/` | `Plan::safeParse` returns null for a bad plan. The orchestrator records `rejected: schema` in the trace and asks for another plan. | `OrchestratorTest.php` › `a_malformed_plan_is_captured_in_the_trace_and_the_loop_continues` |

### 5. Empty, partial or noisy input

| Example | What the code does | Test |
| ------- | ------------------ | ---- |
| `examples/ch04-agentic-shift/research-loop/` | `WebSearchInput` throws `InvalidToolInputException` for a query under three characters. `Loop::run` does not catch it, so the run stops with that exception. | `WebSearchInputTest.php` › `testItRejectsAnEmptyQuery` |
| `examples/ch06-memory-patterns/experience-buffer/` | `ExperienceBuffer::sample` returns an empty list when the buffer is empty or the requested count is not positive. | `BufferRecoveryTest.php` › `testSamplingAnEmptyBufferReturnsNothing` |
| `examples/ch11-a2a-protocol/concierge-vendor/` | A message with no data part is answered for the product id `UNKNOWN`. | `InventoryAgentExecutorTest.php` › `test_a_message_without_a_data_part_reports_an_unknown_product` |
| `examples/ch11-a2a-protocol/concierge-vendor/` | A body over 1 MiB gets a 413 `payload too large`, checked from `Content-Length` first and by a capped read. | `examples/ch11-a2a-protocol/concierge-vendor/tests/E2ETest.php` › `test_a_body_over_one_mebibyte_is_refused_with_413` |
| `examples/ch13-advanced-agentic/personal-agent/` | A tool call with no `path` argument gets the empty string as its path. The failure goes back to the model as an error tool result. | `OrchestratorToolLoopTest.php` › `a_tool_call_with_no_path_argument_is_answered_rather_than_crashing` |
| `examples/ch15-governance/compliance-proxy/` | A request body that is not JSON gets a 400 `BadRequest`. A body over 1 MiB gets a 413. | `ServerTest.php` › `it_refuses_a_body_that_is_not_json_at_all` |
| `examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/` | `ImagePreparer` throws "Unsupported or corrupt image". That image is marked failed and written as an error. The others succeed and the run exits with the partial-failure code. | `FullAnalysisTest.php` › `testAnUnreadableImageIsMarkedFailedWhileTheOthersSucceed` |

### 6. Tool or external service fails

| Example | What the code does | Test |
| ------- | ------------------ | ---- |
| `examples/ch02-environment/agent-console/` | `EnvironmentChecker` catches any exception from the connectivity probe and reports the Ollama check as unreachable. The report still completes. | `ConnectivityCheckTest.php` › `testAThrowingProbeIsReportedAsUnreachableAndNeverPropagates` |
| `examples/ch11-a2a-protocol/concierge-vendor/` | `ConciergeClient` throws `DiscoveryFailedException` when the Agent Card request does not return 200. | `ConciergeClientTest.php` › `test_it_fails_when_the_agent_card_cannot_be_fetched` |
| `examples/ch12-mcp-protocol/enterprise-telemetry/` | `TelemetryCapabilities` rethrows a backend or summariser failure as `ToolCallException`. The MCP reply is a normal result with `isError` set. | `McpProtocolTest.php` › `b_a_failing_collaborator_comes_back_in_band_as_is_error` |
| `examples/ch15-governance/compliance-proxy/` | When the upstream cannot be reached, `ProxyHandler` records a failure on the circuit breaker and the proxy answers 502 "Upstream request failed", without the transport error text. | `ServerForwardingTest.php` › `an_unreachable_upstream_becomes_a_502_without_leaking_the_transport_error` |
| `examples/ch15-governance/compliance-proxy/` | An upstream reply over 1 MiB (declared or read) is not relayed: the proxy answers 502 "Upstream response is too large". | `UpstreamBodyReaderTest.php` › `it_refuses_a_body_over_the_cap_without_relaying_it` |
| `examples/ch15-governance/compliance-proxy/` | When the circuit breaker is open, `RequestPipeline` answers 503 before the firewall or policy engine runs. | `RequestPipelineTest.php` › `it_blocks_with_503_when_the_circuit_breaker_is_open` |
| `examples/ch16-future-scalable-evolving/hybrid-agent/` | `LocalSandbox` kills a child process that passes its timeout and returns exit code 1 with "timed out after Ns". | `LocalSandboxTest.php` › `a_hanging_command_times_out_into_a_failed_result` |

### 7. Crash and resume

| Example | What the code does | Test |
| ------- | ------------------ | ---- |
| `examples/ch04-agentic-shift/research-loop/` | `Loop::run` loads the checkpoint saved for the thread id and continues from it. It does not add the user's goal a second time. | `LoopResumeTest.php` › `testItResumesWithoutReplayingEarlierMessages` |
| `examples/ch04-agentic-shift/research-loop/` | `CheckpointStore::load` throws `MalformedCheckpointException` when the saved file is not valid JSON. | `CheckpointStoreTest.php` › `testItRejectsAFileThatIsNotValidJson` |
| `examples/ch06-memory-patterns/experience-buffer/` | `ExperienceBuffer` throws `CorruptBufferFileException` when the buffer file on disk is not valid JSON. A missing file is an empty buffer. | `BufferRecoveryTest.php` › `testAFileThatIsNotJsonIsReportedAsCorrupt` |
| `examples/ch15-governance/compliance-proxy/` | `FileAuditLogger` reads the last entry's hash when it starts, so the hash chain continues after a restart. | `FileAuditLoggerTest.php` › `it_resumes_the_chain_after_a_restart` |
| `examples/ch15-governance/compliance-proxy/` | If the last audit line is cut off (a crash during an append), the logger starts a new chain from the genesis hash and keeps serving. | `FileAuditLoggerTest.php` › `it_starts_a_fresh_chain_when_the_last_line_is_truncated` |

### 8. Limit reached (steps, tokens, budget, loop)

| Example | What the code does | Test |
| ------- | ------------------ | ---- |
| `examples/ch04-agentic-shift/research-loop/` | `Loop` stops after `maxIter` iterations, then makes one more call without tools that asks for the best answer so far. | `LoopLimitsTest.php` › `testItStopsAtTheCeilingAndReturnsABestEffortAnswer` |
| `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | `ReasoningLoop` gives up after `maxIterations` rejected plans. The executor writes a reflection into the experience buffer. | `ReasoningLoopTest.php` › `testDAnIterationCeilingFailureAlsoProducesAReflection` |
| `examples/ch13-advanced-agentic/personal-agent/` | `Budget::spendIteration` counts the iteration and then checks tokens, iterations and wall clock. On a breach the run returns a refused result with reason `BudgetExceeded`. | `OrchestratorBudgetTest.php` › `a_model_that_always_calls_a_tool_is_halted_at_the_iteration_cap` |
| `examples/ch15-governance/compliance-proxy/` | A request with no `max_tokens` is forwarded with its role's limit, so the limit always applies. The audit hash covers the forwarded text. | `ServerForwardingTest.php` › `a_request_without_max_tokens_is_forwarded_with_the_role_limit` |
| `examples/ch14-observability-testing-economics/observable-agent/` | `Agent::run` ends with reason `iteration-cap` when the model never emits the final marker. | `examples/ch14-observability-testing-economics/observable-agent/tests/Unit/BudgetTest.php` › `it_returns_iteration_cap_when_final_never_arrives` |
| `examples/ch14-observability-testing-economics/observable-agent/` | At 75 % of the token cap `Agent` switches from the primary to the small model and records a `circuit-breaker.degrade` span event. | `CircuitBreakerTest.php` › `it_degrades_from_primary_to_small_once_tokens_cross_the_threshold` |
| `examples/ch16-future-scalable-evolving/hybrid-agent/` | `HybridOrchestrator` stops when spent tokens reach the budget, before it asks the planner again, and writes a reflection record. | `OrchestratorTest.php` › `the_budget_is_checked_at_the_top_of_the_next_iteration` |

### 9. Unsafe input or action refused

| Example | What the code does | Test |
| ------- | ------------------ | ---- |
| `examples/ch04-agentic-shift/research-loop/` | A thread id outside `[A-Za-z0-9_-]{1,64}` (for example `../x`) is refused with `MalformedCheckpointException` before it is used in a file name. | `ThreadIdTest.php` › `testItRefusesAThreadIdThatCouldLeaveTheDirectory` |
| `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | The plan gate refuses invalid or low-scoring plans. Only tools from the admitted plan are dispatched. | `ReasoningLoopTest.php` › `testATheValidatorGatesEveryStepBeforeAnyToolFires` |
| `examples/ch13-advanced-agentic/personal-agent/` | `Sandbox::resolve` throws `SandboxViolation` for a path that resolves outside the workspace, including through a symlink or `..`. | `SandboxTest.php` › `it_refuses_a_path_that_leaves_the_workspace` |
| `examples/ch13-advanced-agentic/personal-agent/` | `PairingGate` refuses a sender that is not approved, and returns the approve command. No model call or file read happens. | `OrchestratorPairingTest.php` › `an_unapproved_sender_is_refused_before_any_model_or_file_call` |
| `examples/ch15-governance/compliance-proxy/` | The firewall matches an injection phrase and the proxy answers 403 `ComplianceBlocked`. The upstream receives no request. | `ServerBlockingTest.php` › `it_blocks_a_prompt_injection_before_the_upstream_socket_opens` |
| `examples/ch15-governance/compliance-proxy/` | `JwtAuthenticator` accepts only a correctly signed, unexpired token with a subject. Every other token gets the same refusal. | `JwtAuthenticatorTest.php` › `it_rejects_an_expired_token` |
| `examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/` | `FileScanner` refuses a series directory that is a symlink to a place outside the input root ("Path traversal detected"). | `FileScannerTest.php` › `testASymlinkedSeriesPointingOutsideTheRootIsRefused` |

## Fault injection

Two examples have a fault stub: a model client that fails on purpose, call by call, from a schedule (`ok` or a fault name per call; every call after the schedule is `ok`). The stubs are `FaultClient` in `examples/ch04-agentic-shift/research-loop/tests/Support/` and `FaultLlm` in `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests/Support/`. They need no network, no key and no sleep. `FaultClient` raises the SDK's error classes. `FaultLlm` injects the faults at the HTTP layer, under the real `OpenRouterLlm`. The tests below put one fault on the first call. A seeded schedule (`FaultSchedule::seeded`) gives the same schedule for the same seed. `php scripts/measure.php` runs 50 seeded runs per fault and per example and writes the table to `results/`. The latest run is [results/2026-12-19.md](../results/2026-12-19.md).

| Fault | Example | What the code does | Test |
| ----- | ------- | ------------------ | ---- |
| `call_error` | `examples/ch04-agentic-shift/research-loop/` | The SDK error (HTTP 500) reaches the caller. `Loop::run` does not catch it, and nothing is saved for the thread. | `examples/ch04-agentic-shift/research-loop/tests/Integration/FaultInjectionTest.php` › `testAFailedProviderCallReachesTheCallerAndNothingIsSaved` |
| `call_error` | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | The HTTP 500 makes `OpenRouterLlm` return `null`. The proposer uses the first scripted plan, the schema gate refuses it, and the second call succeeds (iteration 2). The fault is injected under the real client. | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests/Integration/FaultInjectionTest.php` › `testAFailedProviderCallBecomesNullAndTheRunSucceedsOnTheSecondTry` |
| `timeout` | `examples/ch04-agentic-shift/research-loop/` | The SDK timeout error reaches the caller after one call. No retry. | `examples/ch04-agentic-shift/research-loop/tests/Integration/FaultInjectionTest.php` › `testATimeoutReachesTheCallerAndIsNotRetried` |
| `timeout` | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | The connection error makes `OpenRouterLlm` return `null`. Same fallback and recovery on iteration 2. No wait, no retry. | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests/Integration/FaultInjectionTest.php` › `testATimeoutBecomesNullAndTheRunSucceedsOnTheSecondTryWithoutAWait` |
| `rate_limit` | `examples/ch04-agentic-shift/research-loop/` | The SDK 429 error, with its `retry-after` header, reaches the caller after one call. No retry, no wait. | `examples/ch04-agentic-shift/research-loop/tests/Integration/FaultInjectionTest.php` › `testARateLimitReachesTheCallerWithItsRetryDelayAndIsNotRetried` |
| `rate_limit` | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | The HTTP 429 with `retry-after: 1` makes `OpenRouterLlm` return `null`. The header is not read and nothing waits or retries; the loop falls back and succeeds on iteration 2. | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests/Integration/FaultInjectionTest.php` › `testARateLimitBecomesNullAndIsNotRetriedInPlace` |
| `truncated` | `examples/ch04-agentic-shift/research-loop/` | The reply with stop reason `max_tokens` is returned as the final answer, cut off. The loop does not read the stop reason. | `examples/ch04-agentic-shift/research-loop/tests/Integration/FaultInjectionTest.php` › `testAReplyCutOffByTheTokenLimitIsReturnedAsTheFinalAnswer` |
| `truncated` | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | Half a JSON plan does not parse, so the proposer uses the first scripted plan. The schema gate refuses it, and the second call gives a valid plan: success on iteration 2. | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests/Integration/FaultInjectionTest.php` › `testAReplyCutOffMidwayFallsBackToTheScriptedPlanAndSucceedsOnTheSecondTry` |
| `invalid_json` | `examples/ch04-agentic-shift/research-loop/` | A reply with no usable content block ends the run with an empty answer. | `examples/ch04-agentic-shift/research-loop/tests/Integration/FaultInjectionTest.php` › `testAReplyWithNoUsableContentBlockEndsTheRunWithAnEmptyAnswer` |
| `invalid_json` | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | Text that is not JSON falls back to the first scripted plan. The schema gate refuses it, and the second call succeeds. | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests/Integration/FaultInjectionTest.php` › `testTextThatIsNotJsonFallsBackToTheScriptedPlanAndSucceedsOnTheSecondTry` |
| `wrong_shape` | `examples/ch04-agentic-shift/research-loop/` | A tool call whose `query` is not a string is refused with `InvalidToolInputException`, which reaches the caller. | `examples/ch04-agentic-shift/research-loop/tests/Integration/FaultInjectionTest.php` › `testAToolCallWithAWronglyTypedQueryIsRefusedAndTheErrorReachesTheCaller` |
| `wrong_shape` | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | Valid JSON without a list of steps is refused by the schema gate. The second call succeeds. | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests/Integration/FaultInjectionTest.php` › `testValidJsonOfTheWrongShapeIsRefusedByTheSchemaGateAndSucceedsOnTheSecondTry` |
| `empty` | `examples/ch04-agentic-shift/research-loop/` | An empty reply ends the run with an empty answer. The empty answer is saved and replayed on the next run of the same thread, without a model call. | `examples/ch04-agentic-shift/research-loop/tests/Integration/FaultInjectionTest.php` › `testAnEmptyReplyEndsTheRunWithAnEmptyAnswerThatIsSavedAndReplayed` |
| `empty` | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | An empty reply falls back to the first scripted plan. The schema gate refuses it, and the second call succeeds. | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests/Integration/FaultInjectionTest.php` › `testAnEmptyReplyFallsBackToTheScriptedPlanAndSucceedsOnTheSecondTry` |
| `noisy` | `examples/ch04-agentic-shift/research-loop/` | A reply with prose and a code fence around the answer is returned unchanged. | `examples/ch04-agentic-shift/research-loop/tests/Integration/FaultInjectionTest.php` › `testANoisyReplyIsReturnedVerbatimWithItsProseAndCodeFence` |
| `noisy` | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/` | A plan wrapped in prose and a code fence is not parsed as JSON. The proposer falls back, and the second call succeeds. | `examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests/Integration/FaultInjectionTest.php` › `testAPlanWrappedInProseAndACodeFenceIsNotParsedAndSucceedsOnTheSecondTry` |

Three more tests cover a fault on a later call and a seed: `testAFailureOnALaterCallKeepsTheEarlierStepsAndARerunResumesFromThem` (`research-loop`: the saved step stays on disk and a rerun resumes from it) and `testRepeatedBadRepliesUseUpTheIterationCeilingAndEndInAFailureResult` (`validation-reasoning-loop`: five bad replies end in a failure result). `testAnLlmThatThrowsEndsTheRunWithThatException` (`validation-reasoning-loop`: a client that breaks the rule of returning `null` ends the run with its exception). Both files also have `testASeedGivesTheSameScheduleEveryTime`.

## Local model

Three examples can run against a free local model through Ollama (`OPENROUTER_BASE_URL=http://localhost:11434/v1`, model `gemma3:4b`). The rows below come from one live run of each, with no guesses added. A small model gives more kinds 3 and 4 failures (wrong content, wrong shape) than a hosted one. The runs and times are in [results/local-model-2026-12-19.md](../results/local-model-2026-12-19.md).

| Example | What went wrong with a small local model | What the code does |
| ------- | ---------------------------------------- | ------------------ |
| `examples/ch03-agentic-patterns/patterns-sampler/` demo 04 | The plan did not match `{id, deps, kind}`. | `PlanningDag::plan` throws `RuntimeException` ("planner returned bad plan"). Nothing catches it, so the run ends with exit code 255. |
| `examples/ch03-agentic-patterns/patterns-sampler/` demo 03 | The final step was not `{answer: string}`; the model called the same tool again. | The step is refused twice, and the run ends with "no final answer within step budget". Exit code 0. |
| `examples/ch03-agentic-patterns/patterns-sampler/` demo 01 | The model answered `right` on every turn, also on dirty cells. | The loop ends at its turn limit with "corridor still dirty after 10 turn(s)". Exit code 0. |
| `examples/ch10-team-archetypes/archetype-arena/` `hierarchical` | The quality check reply had no boolean `approved`, twice. | `Agent::ask` retries once, then throws `RuntimeException` ("produced unparseable output twice"). Nothing catches it: exit code 255. The same run inside `compare` did not fail. |
| `examples/ch10-team-archetypes/archetype-arena/` `blackboard` | The same specialist claimed every round at confidence 0.9. | The run finishes and resolves all tickets. The code does not check whether the bids differ. |
| `examples/ch16-future-scalable-evolving/hybrid-agent/` | None in the one run: a valid one-step plan, a real MCP result, `ok: true`. | A reply that is not a valid plan is retried by the loop; a failed call falls back to the offline plan. Neither happened in this run. |

## Not covered by a test

- Real timeouts of a model call. The model-call tests use fake clients that throw or return a fixed reply; the fault stubs raise a timeout error at once. Only the sandbox in `hybrid-agent` and the Ollama probe in `agent-console` are tested against a real timeout.
- Retry with backoff, and honouring a provider's `Retry-After`. No example retries; the code turns retries off, and the fault tests of `research-loop` and `validation-reasoning-loop` check that a 429 or a timeout is not retried. The only 429 with a retry delay is the proxy's own limit in `compliance-proxy`.
- Model output cut off by the token limit (stop reason `max_tokens` or `length`), except in the two fault-injection examples above. No example inspects the stop reason; `research-loop` returns the cut-off text as the answer. No other example has a test that sends such a reply.
- Failure of a file tool in the Kanban pipeline: `ReadInvoiceTool` and `ReadPricingTool` throw when the fixture is unreadable, and `EtlPipeline::run` turns an exception into an errored workflow. No test triggers either.
- A crash in the middle of a write. `CheckpointStore` and `ExperienceBuffer` write with `file_put_contents` and no temporary file, and no test leaves a half-written file. The Kanban workflow in `multi-agent-etl` resumes after a human approval pause, which is a planned stop, not a crash. A damaged pairing file is tested too, outside this kind: `PairingFileTest.php` › `unparseable_json_decodes_to_an_empty_allowlist` (`personal-agent`): the allowlist comes back empty, so no sender counts as approved.
- A model-graded rejection of an answer (`observable-agent`, `AgentTest.php`, `it_prefixes_the_verifier_reason_when_the_verifier_rejects`) is tested but is not a schema check, so it is not listed under kind 4. When the verifier itself fails, the code passes the answer; no test asks whether it should refuse instead.
- `archetype-arena` has the same fallback tests as `patterns-sampler` and is not listed separately. The distributed actor model folder has no code. The nested Laravel app `examples/ch01-landscape/customer-support/` is run with `php artisan test`, not by `composer test`, and its tests were not reviewed for this page.

## What the tests show

We injected eight kinds of model failure into two examples, 50 seeded runs each: call errors, timeouts, rate limits, cut-off replies, invalid JSON, the wrong shape, empty replies and noisy replies. The measurements are in `results/2026-12-19.md`. The TypeScript and Python companions ran the same faults on the same two examples; the figures quoted for them below come from their own results ([TypeScript](https://github.com/andreibesleaga/agentic-ai-architectures/blob/updates/results/2026-12-19.md), [Python](https://github.com/andreibesleaga/agentic-ai-python/blob/updates/results/2026-12-19.md)). This repository has 73 failure behaviours, each pinned by a test.

- **A deterministic gate around the model is what makes an agent robust.** The validation reasoning loop checks every reply against a schema and falls back to a known plan. It finished 50 of 50 runs under every fault. The price is one extra model call when a reply is rejected (2.00 calls per run instead of 1.00).
- **A bare loop that trusts the model is the weak point.** Under 30 % mixed faults the research loop finished 31 of 50 runs (38 and 39 in the TypeScript and Python companions). Invalid JSON, a wrong shape or an empty reply ended every run (0 of 50). A call error, a timeout or a rate limit also ended every run here: the error reaches the caller.
- **"Finished" is not "correct".** Cut-off and noisy replies were returned as answers (50 of 50), because the loop does not check why the model stopped.
- **No example retries a rate limit.** Retry with backoff belongs in production code.

The numbers are in [results/2026-12-19.md](../results/2026-12-19.md).

## With a small local model

We ran three examples against a free 4-billion-parameter model on a laptop (`gemma3:4b`, one live run each, in [results/local-model-2026-12-19.md](../results/local-model-2026-12-19.md)).

- Where a bad plan was not caught, the run crashed: `patterns-sampler` demo 04 and `archetype-arena` `hierarchical` both ended with exit code 255.
- Where the code validates the model's plan and re-asks, the fault tests above show recovery. In the live `hybrid-agent` run the first plan was already valid, so no re-ask happened.
- The model invented a product price (a "Gold plan" at $499 a month in `patterns-sampler` demo 08), and in the `blackboard` archetype one specialist claimed every ticket.
- The hybrid agent planned and acted correctly in 3 seconds (346 tokens against 29 for the offline plan).

Small local models are fine for learning and testing, at no cost. The same gates that protect against a large model's failures matter more with a small one.

## Limits of these tests

- The faults are simulated with seeded stubs at the model boundary: 8 kinds, 2 examples, 50 runs each.
- The local-model runs are single samples of one small model on one laptop.
- Not tested: load, concurrency, real provider latency and cost, network partitions, or adversarial prompt-injection campaigns beyond the existing guardrail tests.

These are teaching examples, not production systems. The tests show behaviour; they do not certify it.
