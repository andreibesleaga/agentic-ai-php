<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Mcp\Server\Exception\ToolCallException;

/**
 * Ch16 §16.7.7 — the localized MCP server's one capability, `query_orders`.
 *
 * **The PHP signature is the contract.** `mcp/sdk` reflects this method, folds
 * the parameter types and the `#[Schema]` attributes into a JSON Schema,
 * publishes it in `tools/list`, and validates every incoming `tools/call`
 * against it *before* this body runs. That is the PHP counterpart of the
 * manuscript's Zod `inputSchema` and of the Python port's `UUID` /
 * `Annotated[int, Field(ge=1, le=50)]` annotations.
 *
 * It is also the half of "hybrid" that is not the sandbox. A malformed
 * `customerId` or an absurd `limit` is refused at the protocol boundary and
 * never reaches SQLite — which is exactly what an `exec` step cannot promise,
 * and exactly why an agent should prefer a typed tool whenever one exists.
 */
final readonly class OrdersCapabilities
{
    public const string TOOL_NAME = 'query_orders';

    public const string TOOL_TITLE = 'Query orders';

    public const string TOOL_DESCRIPTION = 'Return up to `limit` orders for a customer by UUID.';

    public const int MAX_LIMIT = 50;

    /** RFC 4122 canonical form — the `pattern` spelling of Zod's `.uuid()`. */
    public const string UUID_PATTERN = '^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$';

    public function __construct(private OrdersRepository $orders)
    {
    }

    /**
     * The parameter names are the wire field names, camelCase on purpose: they
     * are shared byte for byte with the TypeScript and Python servers, so one
     * host configuration drives all three.
     *
     * A `CallToolResult` carrying one `TextContent` is returned rather than a
     * bare value, because anything else would also be mirrored into
     * `structuredContent`; the TypeScript original emits `content` only, and the
     * Python port suppresses the same duplication with `structured_output=False`.
     *
     * @throws ToolCallException when the read fails, which the host reports
     *                           in-band as `isError: true`
     */
    #[McpTool(name: self::TOOL_NAME, title: self::TOOL_TITLE, description: self::TOOL_DESCRIPTION)]
    public function queryOrders(
        #[Schema(pattern: self::UUID_PATTERN)]
        string $customerId,
        #[Schema(minimum: 1, maximum: self::MAX_LIMIT)]
        int $limit,
    ): CallToolResult {
        try {
            $rows = $this->orders->ordersFor($customerId, $limit);
        } catch (\Throwable $error) {
            // In-band, so the model can read the failure and self-correct —
            // `ToolCallException` is the one type the SDK converts to `isError`.
            throw new ToolCallException('Error: ' . $error->getMessage(), previous: $error);
        }

        return CallToolResult::success([
            new TextContent(json_encode(['rows' => $rows], \JSON_THROW_ON_ERROR)),
        ]);
    }
}
