<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Support\HandleSupportMessage;
use App\Domain\Support\InvalidCustomerId;
use App\Domain\Support\Ticket;
use App\Providers\SupportServiceProvider;
use Illuminate\Console\Command;

/**
 * The entry point — the supervisor pattern as one artisan command.
 *
 * The TypeScript original serves this topology from a Next.js app: a CopilotKit
 * chat widget streams AG-UI events out of `POST /api/chat`, and a manager
 * approves refunds from a second page. None of that is ported (see the README):
 * one message goes in as an argument or on stdin, and the transcript comes out
 * on stdout.
 *
 * Exits 0 with no keys, no `.env` and no network.
 */
final class HandleSupportMessageCommand extends Command
{
    protected $signature = 'support:handle
        {message?* : The customer message (or pipe it on stdin)}
        {--client-id= : The customer id (default: config support.default_client_id)}';

    protected $description = 'Route one customer message through the supervisor and print the transcript';

    public function handle(HandleSupportMessage $handle, SupportServiceProvider $providers): int
    {
        try {
            $ticket = Ticket::from($this->clientId(), $this->message());
        } catch (InvalidCustomerId $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        }

        $this->line('mode: '.$this->mode($providers));
        $this->newLine();

        foreach ($handle($ticket)->lines() as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }

    private function mode(SupportServiceProvider $providers): string
    {
        if (! $providers->hasProviderKey()) {
            return 'offline (keyword router, templated replies)';
        }

        return sprintf('live -> %s (%s)', config('ai.default'), config('support.model') ?? 'provider default');
    }

    private function clientId(): string
    {
        $option = $this->option('client-id');

        if (is_string($option) && $option !== '') {
            return $option;
        }

        return (string) config('support.default_client_id');
    }

    /**
     * Argument first, then a piped message, then the configured default.
     */
    private function message(): string
    {
        /** @var list<string> $words */
        $words = (array) $this->argument('message');
        $joined = trim(implode(' ', $words));

        return $joined !== ''
            ? $joined
            : ($this->pipedMessage() ?? (string) config('support.default_message'));
    }

    /**
     * A message piped on stdin, if there is one. Never blocks a terminal.
     */
    private function pipedMessage(): ?string
    {
        if (! defined('STDIN') || stream_isatty(STDIN)) {
            return null;
        }

        $piped = trim((string) stream_get_contents(STDIN));

        return $piped === '' ? null : $piped;
    }
}
