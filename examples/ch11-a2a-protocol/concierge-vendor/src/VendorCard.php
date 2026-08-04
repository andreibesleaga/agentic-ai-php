<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

use A2A\Models\AgentCapabilities;
use A2A\Models\AgentInterface;
use A2A\Models\AgentSkill;
use A2A\Models\v030\AgentCard;

/**
 * Builds the Vendor's Agent Card — the first A2A primitive, and the only part
 * of the surface that is public and unauthenticated (§11.7).
 *
 * Every string here is `buildAgentCard()` from `src/vendor.ts`, verbatim. What
 * the SDK adds on top (`protocolVersion: 0.3.0`, `defaultInputModes`,
 * `defaultOutputModes`, `preferredTransport`, `supportsAuthenticatedExtendedCard`)
 * is v0.3.0 spec surface the hand-rolled TypeScript card simply omits; see the
 * README's Simplifications section.
 */
final class VendorCard
{
    public const string SKILL_ID = 'inventory_check';
    public const string NAME = 'Vendor Inventory Agent';
    public const string JSONRPC_TRANSPORT = 'JSONRPC';

    /** The single JSON-RPC endpoint, appended to the discovered base URL. */
    public const string RPC_PATH = '/a2a';

    private const string DESCRIPTION = 'Reports stock levels and lead times for SKUs in our catalog.';
    private const string VERSION = '0.1.0';
    private const string SKILL_NAME = 'Inventory Check';
    private const string SKILL_DESCRIPTION = 'Look up stock and lead time for a productId.';

    public static function forBaseUrl(string $baseUrl): AgentCard
    {
        $rpcUrl = rtrim($baseUrl, '/') . self::RPC_PATH;

        $skill = new AgentSkill(
            self::SKILL_ID,
            self::SKILL_NAME,
            self::SKILL_DESCRIPTION,
            ['inventory', 'supply-chain'],
        );
        $skill->setInputModes(['text']);
        $skill->setOutputModes(['text', 'data']);

        $card = new AgentCard(
            name: self::NAME,
            description: self::DESCRIPTION,
            url: $rpcUrl,
            version: self::VERSION,
            capabilities: new AgentCapabilities(streaming: true, pushNotifications: false),
            defaultInputModes: ['text'],
            defaultOutputModes: ['text', 'data'],
            skills: [$skill],
        );
        $card->setAdditionalInterfaces([AgentInterface::jsonRpc($rpcUrl)]);

        return $card;
    }
}
