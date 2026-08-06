<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * The DM-pairing gate (§13.7.1 / §13.10.1 (a)).
 *
 * A sender the operator has not approved never reaches the model: the
 * orchestrator asks {@see isApproved()} before it spends a single token, and an
 * unknown sender gets a short code instead, which the operator redeems with
 * `bin/pair.php`. That ordering is the entire point — the cheapest possible
 * check runs before the most expensive possible action.
 *
 * Every method reloads the file first, so an approval made by the pairing CLI
 * in another process takes effect on the sender's *next* message with nothing
 * to restart. The manuscript references an external `openclaw pairing approve`
 * command; this is the local equivalent.
 */
final readonly class PairingManager
{
    /** The CLI channel always talks to the local operator, under this fixed id. */
    public const string CLI_FROM_ID = 'local-cli';

    public function __construct(
        private string $path,
        private CodeGenerator $codes = new RandomCodeGenerator(),
    ) {
    }

    /** The current allowlist. A file that is absent or corrupt reads as empty. */
    public function load(): PairingFile
    {
        $raw = is_file($this->path) ? file_get_contents($this->path) : false;

        return $raw === false ? new PairingFile() : PairingFile::fromJson($raw);
    }

    public function isApproved(Channel $channel, string $fromId): bool
    {
        return $this->load()->isApproved($channel, $fromId);
    }

    /** Issue a pending code — or hand back the one this sender already holds. */
    public function requestPairing(Channel $channel, string $fromId): string
    {
        $file = $this->load();
        $existing = $file->pendingCodeFor($channel, $fromId);
        if ($existing !== null) {
            return $existing;
        }

        $code = $this->codes->next();
        $this->save($file->withPending($code, new PendingPairing($channel, $fromId)));

        return $code;
    }

    public function approve(Channel $channel, string $fromId): void
    {
        $this->save($this->load()->approving($channel, $fromId));
    }

    /** Redeem a pending code. Returns `null` when it was never issued. */
    public function approveByCode(string $code): ?PendingPairing
    {
        $file = $this->load();
        $normalised = strtoupper($code);
        $pending = $file->pending[$normalised] ?? null;
        if ($pending === null) {
            return null;
        }

        $this->save($file->approving($pending->channel, $pending->fromId)->withoutPending($normalised));

        return $pending;
    }

    /** Remove an approval. The sender must pair again to be heard. */
    public function revoke(Channel $channel, string $fromId): void
    {
        $this->save($this->load()->revoking($channel, $fromId));
    }

    /** The local terminal is the operator, so it is approved at boot. */
    public function ensureCliApproved(): void
    {
        if (!$this->isApproved(Channel::Cli, self::CLI_FROM_ID)) {
            $this->approve(Channel::Cli, self::CLI_FROM_ID);
        }
    }

    private function save(PairingFile $file): void
    {
        file_put_contents($this->path, $file->toJson());
    }
}
