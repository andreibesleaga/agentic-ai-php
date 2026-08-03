<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Verification;

/**
 * The keyless verifier: always PASSes.
 *
 * A stub verifier that rejected would make the keyless run exit non-zero for a
 * reason that has nothing to do with the code under study. The REJECT parsing
 * paths are covered by `tests/Unit/VerifierTest.php`, where a scripted client
 * can produce every verdict shape on demand.
 */
final class OfflineVerifierClient implements VerifierClient
{
    public const string REPLY = 'PASS';

    public function judge(string $model, string $prompt): string
    {
        return self::REPLY;
    }
}
