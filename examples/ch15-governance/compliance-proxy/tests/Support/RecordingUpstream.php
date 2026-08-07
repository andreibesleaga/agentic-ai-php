<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A tap on the wire: records what left the process, then delegates to the real
 * PSR-18 client.
 *
 * {@see StubUpstream} answers *instead of* the provider; this one answers
 * *nothing* — it exists so the live suite can assert the negative that matters,
 * "these bytes never reached the provider". Without it a blocked request is only
 * inferred from a 403; with it, the absence of an outbound call is observed.
 *
 * The body is captured and rewound before delegating, because a sent stream is a
 * consumed stream: reading it afterwards yields the empty string.
 */
final class RecordingUpstream implements ClientInterface
{
    /** @var list<string> every outbound body, in order */
    public array $bodies = [];

    public function __construct(private readonly ClientInterface $inner)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $body = $request->getBody();
        $this->bodies[] = (string) $body;
        $body->rewind();

        return $this->inner->sendRequest($request);
    }

    public function lastBody(): string
    {
        return $this->bodies[count($this->bodies) - 1];
    }
}
