<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * Who spoke. LangChain's `HumanMessage`/`AIMessage` class pair collapses to two
 * enum cases — this port needs nothing else that `BaseMessage` provided.
 */
enum Role: string
{
    case Human = 'human';
    case Ai = 'ai';
}
