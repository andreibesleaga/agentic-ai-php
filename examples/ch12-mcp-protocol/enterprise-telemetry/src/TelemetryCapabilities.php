<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Mcp\Server\Exception\ToolCallException;

/**
 * The server's one capability: `fetch_customer_telemetry`.
 *
 * **The PHP signature is the contract.** `mcp/sdk` reflects this method, folds
 * the parameter types and the `#[Schema]` attribute into a JSON Schema, and
 * publishes it in `tools/list`; the same schema then validates every incoming
 * `tools/call` before this body ever runs. That is the PHP counterpart of the
 * manuscript's ZodRawShape (§12.9.4) and of the Python port's Pydantic
 * annotations — one declaration, used both for validation and for the schema
 * the host shows the model.
 *
 * Two rules the transport imposes, both visible below:
 *
 *   1. diagnostics go to STDERR ({@see Diagnostics}) — STDOUT is JSON-RPC only;
 *   2. failures come back **in-band** as `isError: true`. In this SDK that means
 *      throwing {@see ToolCallException} specifically: `CallToolHandler` catches
 *      that type and converts it to `CallToolResult::error()`, while any other
 *      exception escapes as a protocol-level JSON-RPC error the model never sees.
 */
final readonly class TelemetryCapabilities
{
    public const string TOOL_NAME = 'fetch_customer_telemetry';

    public const string TOOL_DESCRIPTION = 'Retrieve real-time telemetry and (optionally) billing for a Customer ID.';

    public const int MIN_CUSTOMER_ID_LENGTH = 5;

    public function __construct(
        private TelemetryBackend $backend,
        private TelemetrySummarizer $summarizer,
        private Diagnostics $diagnostics,
    ) {
    }

    /**
     * The parameter names are the wire field names, camelCase on purpose: they
     * are shared byte for byte with the TypeScript and Python servers, so one
     * host configuration drives all three.
     *
     * Returning a `CallToolResult` rather than a bare array is deliberate. When a
     * handler returns anything else the SDK also mirrors it into
     * `structuredContent`; the TypeScript original emits `content` only, and the
     * Python port suppresses the same thing with `structured_output=False`.
     *
     * @throws ToolCallException when the backend or the summariser fails, which is
     *                           what the host reports as `isError: true`
     */
    #[McpTool(name: self::TOOL_NAME, description: self::TOOL_DESCRIPTION)]
    public function fetchCustomerTelemetry(
        #[Schema(minLength: self::MIN_CUSTOMER_ID_LENGTH)]
        string $customerId,
        bool $includeBilling = false,
    ): CallToolResult {
        $this->diagnostics->write("[telemetry] fetch start customerId={$customerId}");

        try {
            $facts = $this->backend->fetchCustomer($customerId, $includeBilling);
            $summary = $this->summarizer->summarize($facts);
        } catch (\Throwable $error) {
            // In-band, so the model can read the failure and self-correct — the
            // TypeScript original's `isError: true` branch, same message prefix.
            throw new ToolCallException('Error: ' . $error->getMessage(), previous: $error);
        }

        // Structured content goes back to the model. For very large payloads,
        // swap an inline content part for a resource_link the agent reads on demand.
        return CallToolResult::success([
            new TextContent($summary),
            new TextContent($facts->toPrettyJson()),
        ]);
    }
}
