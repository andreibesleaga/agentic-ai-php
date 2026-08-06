<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\Channel;
use AgenticAi\Ch13\PersonalAgent\PairCli;
use AgenticAi\Ch13\PersonalAgent\PairingManager;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\SequentialCodeGenerator;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\TempWorkspace;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/SequentialCodeGenerator.php';
require_once __DIR__ . '/../Support/TempWorkspace.php';

/**
 * The operator CLI, in-process.
 *
 * Exit codes are the interface an operator's shell script sees, so they are
 * asserted alongside the output: 0 fine, 1 unknown code, 2 bad usage.
 */
final class PairCliTest extends TestCase
{
    private TempWorkspace $workspace;

    private PairingManager $pairing;

    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    protected function setUp(): void
    {
        $this->workspace = TempWorkspace::make();
        $this->pairing = new PairingManager(
            $this->workspace->root . '/pairing.json',
            new SequentialCodeGenerator(),
        );

        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        self::assertIsResource($out);
        self::assertIsResource($err);
        $this->out = $out;
        $this->err = $err;
    }

    protected function tearDown(): void
    {
        $this->workspace->cleanup();
    }

    #[Test]
    public function list_shows_approvals_and_pending_codes(): void
    {
        $this->pairing->approve(Channel::Cli, 'local-cli');
        $this->pairing->requestPairing(Channel::Telegram, '42');

        self::assertSame(0, $this->invoke(['list']));
        self::assertSame(
            "Approved (1):\n  cli:local-cli\nPending (1):\n  CODE01  →  telegram:42\n",
            $this->stdout(),
        );
    }

    #[Test]
    public function list_on_a_fresh_install_reports_zero_of_each(): void
    {
        self::assertSame(0, $this->invoke(['list']));
        self::assertSame("Approved (0):\nPending (0):\n", $this->stdout());
    }

    #[Test]
    public function approve_adds_a_sender_and_says_so(): void
    {
        self::assertSame(0, $this->invoke(['approve', 'telegram', '123456789']));
        self::assertSame("Approved telegram:123456789\n", $this->stdout());
        self::assertTrue($this->pairing->isApproved(Channel::Telegram, '123456789'));
    }

    #[Test]
    public function approve_code_redeems_a_pending_code(): void
    {
        $code = $this->pairing->requestPairing(Channel::Telegram, '42');

        self::assertSame(0, $this->invoke(['approve-code', $code]));
        self::assertSame("Approved telegram:42 via code CODE01\n", $this->stdout());
    }

    #[Test]
    public function an_unknown_code_exits_one_and_says_nothing_on_stdout(): void
    {
        self::assertSame(1, $this->invoke(['approve-code', 'NOPE99']));
        self::assertSame('', $this->stdout());
        self::assertSame("Unknown pairing code: NOPE99\n", $this->stderr());
    }

    #[Test]
    public function revoke_removes_an_approval(): void
    {
        $this->pairing->approve(Channel::Telegram, '42');

        self::assertSame(0, $this->invoke(['revoke', 'telegram', '42']));
        self::assertSame("Revoked telegram:42\n", $this->stdout());
        self::assertFalse($this->pairing->isApproved(Channel::Telegram, '42'));
    }

    #[Test]
    public function no_command_at_all_prints_the_usage_and_exits_two(): void
    {
        self::assertSame(2, $this->invoke([]));
        self::assertSame(PairCli::USAGE . "\n", $this->stderr());
    }

    #[Test]
    public function an_unknown_command_prints_the_usage_and_exits_two(): void
    {
        self::assertSame(2, $this->invoke(['pair-with-everyone']));
        self::assertSame(PairCli::USAGE . "\n", $this->stderr());
    }

    #[Test]
    public function approve_without_a_sender_id_exits_two(): void
    {
        self::assertSame(2, $this->invoke(['approve', 'telegram']));
        self::assertStringContainsString('usage: pair.php approve', $this->stderr());
    }

    #[Test]
    public function approve_on_a_channel_that_does_not_exist_exits_two(): void
    {
        self::assertSame(2, $this->invoke(['approve', 'discord', '42']));
        self::assertFalse($this->pairing->isApproved(Channel::Telegram, '42'));
    }

    #[Test]
    public function approve_code_without_a_code_exits_two(): void
    {
        self::assertSame(2, $this->invoke(['approve-code']));
        self::assertStringContainsString('usage: pair.php approve-code', $this->stderr());
    }

    #[Test]
    public function revoke_without_a_sender_id_exits_two(): void
    {
        self::assertSame(2, $this->invoke(['revoke', 'telegram']));
        self::assertStringContainsString('usage: pair.php revoke', $this->stderr());
    }

    /** @param list<string> $arguments */
    private function invoke(array $arguments): int
    {
        return (new PairCli($this->pairing, $this->out, $this->err))->run($arguments);
    }

    private function stdout(): string
    {
        rewind($this->out);

        return (string) stream_get_contents($this->out);
    }

    private function stderr(): string
    {
        rewind($this->err);

        return (string) stream_get_contents($this->err);
    }
}
