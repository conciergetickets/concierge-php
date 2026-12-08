<?php

declare(strict_types=1);

namespace Concierge;

/** Sends one HTTP request. Swap it out in tests or to use your own HTTP stack. */
interface Transport
{
    /**
     * @param array<string,string> $headers
     * @return array{status:int, headers:array<string,string>, body:string} header names lower-cased
     * @throws \RuntimeException on network failure
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): array;
}
