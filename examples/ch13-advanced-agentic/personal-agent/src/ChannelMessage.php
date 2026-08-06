<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * One inbound message, normalised so the orchestrator never learns which
 * channel it came from. Port of the TypeScript `ChannelMessage`.
 *
 * One field of the original is missing on purpose: `reply`. In TypeScript and
 * Python the message carries the callback that answers it, so the orchestrator
 * could in principle reply mid-run. Here {@see MessageHandler} *returns* the
 * reply text and the adapter that produced the message delivers it — the
 * inbound DTO stays a plain value, and "who may speak on this channel" stays
 * the adapter's business. See the README's "Simplifications".
 *
 * @SuppressWarnings("PHPMD.ExcessiveParameterList") this is the normalised inbound
 * message the whole channel abstraction is defined by, and the field list is the
 * TypeScript original's; grouping half of it into a sub-object to satisfy an
 * arity count would obscure the one thing the type exists to state.
 */
final readonly class ChannelMessage
{
    public function __construct(
        public string $fromId,
        public Channel $channel,
        public string $sessionId,
        public string $text,
        public ?string $imageBase64 = null,
        public ?ImageMime $imageMime = null,
    ) {
    }

    /** True when the sender attached an image the vision model should look at. */
    public function hasImage(): bool
    {
        return $this->imageBase64 !== null && $this->imageMime !== null;
    }
}
