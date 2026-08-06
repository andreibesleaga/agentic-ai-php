<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * Why a run did not produce an answer. A closed set, so a channel adapter can
 * branch on it programmatically rather than matching on prose. The values are
 * the TypeScript original's union members, and they are what the user sees
 * after `Sorry — `.
 */
enum FailureReason: string
{
    case PairingRequired = 'pairing_required';

    case BudgetExceeded = 'budget_exceeded';

    case ToolError = 'tool_error';

    case LlmError = 'llm_error';
}
