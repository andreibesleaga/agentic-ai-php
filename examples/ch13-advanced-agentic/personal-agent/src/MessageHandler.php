<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * What a channel adapter hands an inbound message to, and what it gets back.
 *
 * The TypeScript original puts a `reply` callback on the message itself; here
 * the handler *returns* the reply and the adapter delivers it on its own
 * channel. One consequence is worth the change on its own: a test can assert on
 * a returned string instead of capturing a callback, and the adapter under test
 * needs no agent behind it.
 */
interface MessageHandler
{
    /** Never throws: a failed run is a reply too. */
    public function handle(ChannelMessage $message): string;
}
