<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\Channel;
use AgenticAi\Ch13\PersonalAgent\PairingManager;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\SequentialCodeGenerator;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\TempWorkspace;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/SequentialCodeGenerator.php';
require_once __DIR__ . '/../Support/TempWorkspace.php';

/**
 * The allowlist: who is let in, how codes are issued and redeemed, and what
 * survives a restart.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") one behaviour per test; the gate is a
 * security control, so each of its rules is named rather than bundled.
 */
final class PairingManagerTest extends TestCase
{
    private TempWorkspace $workspace;

    private string $path;

    private PairingManager $pairing;

    protected function setUp(): void
    {
        $this->workspace = TempWorkspace::make();
        $this->path = $this->workspace->root . '/pairing.json';
        $this->pairing = new PairingManager($this->path, new SequentialCodeGenerator());
    }

    protected function tearDown(): void
    {
        $this->workspace->cleanup();
    }

    #[Test]
    public function an_absent_file_is_an_empty_allowlist_not_an_error(): void
    {
        self::assertFileDoesNotExist($this->path);
        self::assertFalse($this->pairing->isApproved(Channel::Cli, 'someone'));
    }

    #[Test]
    public function a_corrupt_file_is_an_empty_allowlist_too(): void
    {
        // Nobody should be locked out of their own machine by a truncated write.
        file_put_contents($this->path, '{not json');

        self::assertFalse($this->pairing->isApproved(Channel::Cli, 'someone'));
    }

    #[Test]
    public function merely_asking_about_an_unknown_sender_writes_nothing(): void
    {
        $this->pairing->isApproved(Channel::Telegram, '1');

        self::assertFileDoesNotExist($this->path);
    }

    #[Test]
    public function an_approved_sender_is_recognised(): void
    {
        $this->pairing->approve(Channel::Telegram, '123456789');

        self::assertTrue($this->pairing->isApproved(Channel::Telegram, '123456789'));
    }

    #[Test]
    public function approval_is_scoped_to_one_channel(): void
    {
        $this->pairing->approve(Channel::Telegram, '123456789');

        self::assertFalse($this->pairing->isApproved(Channel::Cli, '123456789'));
    }

    #[Test]
    public function requesting_pairing_twice_reuses_the_same_code(): void
    {
        // Otherwise every unanswered message would mint another live code.
        $first = $this->pairing->requestPairing(Channel::Telegram, '1');
        $second = $this->pairing->requestPairing(Channel::Telegram, '1');

        self::assertSame('CODE01', $first);
        self::assertSame($first, $second);
    }

    #[Test]
    public function different_senders_get_different_codes(): void
    {
        self::assertNotSame(
            $this->pairing->requestPairing(Channel::Telegram, '1'),
            $this->pairing->requestPairing(Channel::Telegram, '2'),
        );
    }

    #[Test]
    public function redeeming_a_code_approves_its_sender_and_consumes_it(): void
    {
        $code = $this->pairing->requestPairing(Channel::Telegram, '42');

        $pending = $this->pairing->approveByCode($code);

        self::assertNotNull($pending);
        self::assertSame('42', $pending->fromId);
        self::assertTrue($this->pairing->isApproved(Channel::Telegram, '42'));
        self::assertNull($this->pairing->approveByCode($code), 'a code is single-use');
    }

    #[Test]
    public function a_code_is_case_insensitive_when_redeemed(): void
    {
        $code = $this->pairing->requestPairing(Channel::Telegram, '42');

        self::assertNotNull($this->pairing->approveByCode(strtolower($code)));
    }

    #[Test]
    public function an_unissued_code_is_refused_without_approving_anyone(): void
    {
        self::assertNull($this->pairing->approveByCode('NOPE99'));
        self::assertFalse($this->pairing->isApproved(Channel::Telegram, '42'));
    }

    #[Test]
    public function approving_directly_sweeps_away_a_code_still_pending(): void
    {
        $code = $this->pairing->requestPairing(Channel::Telegram, '42');
        $this->pairing->approve(Channel::Telegram, '42');

        self::assertSame([], $this->pairing->load()->pending);
        self::assertNull($this->pairing->approveByCode($code));
    }

    #[Test]
    public function revoking_removes_the_approval(): void
    {
        $this->pairing->approve(Channel::Telegram, '42');
        $this->pairing->revoke(Channel::Telegram, '42');

        self::assertFalse($this->pairing->isApproved(Channel::Telegram, '42'));
    }

    #[Test]
    public function the_local_terminal_is_approved_at_boot(): void
    {
        $this->pairing->ensureCliApproved();

        self::assertTrue($this->pairing->isApproved(Channel::Cli, PairingManager::CLI_FROM_ID));
    }

    #[Test]
    public function ensuring_cli_approval_twice_does_not_rewrite_an_unchanged_file(): void
    {
        $this->pairing->ensureCliApproved();
        $before = (string) file_get_contents($this->path);

        $this->pairing->ensureCliApproved();

        self::assertSame($before, (string) file_get_contents($this->path));
    }

    #[Test]
    public function an_approval_made_by_another_process_is_picked_up_on_the_next_question(): void
    {
        // This is why the manager reloads on every call: `bin/pair.php` runs in
        // a different process while the agent is already up.
        $other = new PairingManager($this->path, new SequentialCodeGenerator());
        $other->approve(Channel::Telegram, '42');

        self::assertTrue($this->pairing->isApproved(Channel::Telegram, '42'));
    }

    #[Test]
    public function the_file_it_writes_is_the_format_the_other_two_ports_read(): void
    {
        $this->pairing->requestPairing(Channel::Telegram, '42');
        $this->pairing->approve(Channel::Cli, PairingManager::CLI_FROM_ID);

        $decoded = json_decode((string) file_get_contents($this->path), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame(
            [
                'approved' => ['cli:local-cli' => true],
                'pending' => ['CODE01' => ['channel' => 'telegram', 'fromId' => '42']],
            ],
            $decoded,
        );
        self::assertStringEndsWith("\n", (string) file_get_contents($this->path));
    }
}
