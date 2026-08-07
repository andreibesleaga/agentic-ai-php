<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The whole audit as a command-line run.
 *
 * The TypeScript mounts this agent behind two Next.js routes — `POST
 * /api/agent` starts the audit, `POST /api/approve` resumes it — driven from a
 * React dashboard. The front end is not ported (repo-wide rule); the two routes
 * become two calls in one method, which makes the halting gate *more* visible,
 * not less: the pipeline stops, prints the score, and only then applies the
 * decision.
 */
final readonly class AuditCli
{
    public const string DEFAULT_VENDOR_URL = 'https://acme.com';

    /**
     * A CLI run is one audit, and a constant thread id keeps the output
     * byte-reproducible. The TypeScript route mints a UUID per request.
     */
    public const string THREAD_ID = 'cli-audit';

    private const string USAGE = 'usage: main.php [--vendor-url URL] [--decision approve|reject] [--json]';

    private const string JSON_FLAG = '--json';

    /** Every recognised flag, with its default. Anything else is an error. */
    private const array DEFAULTS = [
        '--vendor-url' => self::DEFAULT_VENDOR_URL,
        '--decision' => 'approve',
        self::JSON_FLAG => 'no',
    ];

    public function __construct(private AuditFactory $factory)
    {
    }

    /**
     * @param list<string> $argv arguments only, without the script name
     */
    public function run(array $argv): int
    {
        $options = $this->parse($argv);
        if ($options === null) {
            fwrite(STDERR, self::USAGE . "\n");

            return 1;
        }

        $live = $this->factory->liveStages();
        echo "Auditing {$options->vendorUrl}\n";
        echo '  mode: ' . ($live === [] ? 'offline (fixtures + template)' : 'live -> ' . implode(', ', $live)) . "\n\n";

        $final = $this->audit($options);

        printf("\nFinal status: %s  |  risk score: %d/100\n", $final->status->value, $final->riskScore);
        if ($options->json) {
            $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
            echo json_encode($final->toArray(), $flags) . "\n";
        }

        return 0;
    }

    /** Start the audit, halt at the gate, record the decision, resume. */
    private function audit(CliOptions $options): VendorRiskState
    {
        $graph = $this->factory->graph();
        $initial = new VendorRiskState($options->vendorUrl, [
            'messages' => [new Message("Begin vendor risk audit for: {$options->vendorUrl}", Role::Human)],
        ]);

        // --- request 1: run to the approval gate ---------------------------
        $halted = $graph->invoke($initial, self::THREAD_ID);
        $printed = $this->printMessages($halted, 0);
        printf("\n  status: %s  |  risk score: %d/100\n", $halted->status->value, $halted->riskScore);
        printf("  compliance gaps: %d\n", count($halted->complianceGaps));

        // --- the human decision --------------------------------------------
        echo "\nCISO decision: " . ($options->approve ? 'APPROVE' : 'REJECT') . "\n";
        $graph->updateState(self::THREAD_ID, $options->approve);

        // --- request 2: resume from the checkpoint -------------------------
        $final = $graph->invoke(null, self::THREAD_ID);
        $this->printMessages($final, $printed);

        return $final;
    }

    private function printMessages(VendorRiskState $state, int $alreadyPrinted): int
    {
        foreach (array_slice($state->messages, $alreadyPrinted) as $message) {
            echo "  [{$message->role->value}] {$message->content}\n";
        }

        return count($state->messages);
    }

    /**
     * A deliberately small flag reader — `getopt()` cannot see `$argv` handed
     * in as a parameter, and this example is not worth a CLI framework.
     *
     * @param list<string> $argv
     *
     * @return CliOptions|null null means "unusable arguments"
     */
    private function parse(array $argv): ?CliOptions
    {
        $values = self::DEFAULTS;

        while (($flag = array_shift($argv)) !== null) {
            if ($flag === self::JSON_FLAG) {
                $values[self::JSON_FLAG] = 'yes';
                continue;
            }

            $value = array_shift($argv);
            if ($value === null || !array_key_exists($flag, $values)) {
                return null;
            }

            $values[$flag] = $value;
        }

        return $this->toOptions($values);
    }

    /** @param array<string, string> $values */
    private function toOptions(array $values): ?CliOptions
    {
        $vendorUrl = $values['--vendor-url'];
        $json = $values[self::JSON_FLAG] === 'yes';

        return match ($values['--decision']) {
            'approve' => new CliOptions($vendorUrl, true, $json),
            'reject' => new CliOptions($vendorUrl, false, $json),
            default => null,
        };
    }
}
