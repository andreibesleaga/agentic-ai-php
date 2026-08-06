<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\Channel;
use AgenticAi\Ch13\PersonalAgent\PairingFile;
use AgenticAi\Ch13\PersonalAgent\PendingPairing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The on-disk format, which is shared byte for byte with the TypeScript and Python ports. */
final class PairingFileTest extends TestCase
{
    #[Test]
    public function it_reads_the_file_the_typescript_original_ships(): void
    {
        $file = PairingFile::fromJson('{"approved":{"cli:local-cli":true},"pending":{}}');

        self::assertTrue($file->isApproved(Channel::Cli, 'local-cli'));
    }

    #[Test]
    public function it_reads_a_pending_entry_including_its_camel_case_key(): void
    {
        $file = PairingFile::fromJson('{"pending":{"AB12CD":{"channel":"telegram","fromId":"7"}}}');

        self::assertSame('AB12CD', $file->pendingCodeFor(Channel::Telegram, '7'));
    }

    #[Test]
    public function an_empty_allowlist_still_round_trips_as_json_objects(): void
    {
        // `[]` would encode as a JSON array and the other two ports read a map.
        self::assertSame("{\n    \"approved\": {},\n    \"pending\": {}\n}\n", (new PairingFile())->toJson());
    }

    #[Test]
    public function unparseable_json_decodes_to_an_empty_allowlist(): void
    {
        self::assertSame([], PairingFile::fromJson('nonsense')->approved);
    }

    #[Test]
    public function a_pending_entry_with_an_unknown_channel_is_dropped(): void
    {
        $file = PairingFile::fromJson('{"pending":{"X":{"channel":"discord","fromId":"7"}}}');

        self::assertSame([], $file->pending);
    }

    #[Test]
    public function an_approved_entry_that_is_not_literally_true_is_not_an_approval(): void
    {
        $file = PairingFile::fromJson('{"approved":{"cli:local-cli":"yes","telegram:9":false}}');

        self::assertFalse($file->isApproved(Channel::Cli, 'local-cli'));
        self::assertFalse($file->isApproved(Channel::Telegram, '9'));
    }

    #[Test]
    public function approving_leaves_other_senders_pending_codes_alone(): void
    {
        $file = (new PairingFile())
            ->withPending('AAA111', new PendingPairing(Channel::Telegram, '1'))
            ->withPending('BBB222', new PendingPairing(Channel::Telegram, '2'))
            ->approving(Channel::Telegram, '1');

        self::assertSame(['BBB222'], array_keys($file->pending));
    }

    #[Test]
    public function revoking_an_approval_that_was_never_granted_changes_nothing(): void
    {
        $file = (new PairingFile())->revoking(Channel::Cli, 'nobody');

        self::assertSame([], $file->approved);
    }
}
