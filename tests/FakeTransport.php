<?php

declare(strict_types=1);

namespace Concierge\Tests;

use Concierge\Transport;

final class FakeTransport implements Transport
{
    /** @var list<array{method:string,url:string,headers:array<string,string>,body:?string}> */
    public array $requests = [];

    /** @param list<array{status:int, headers?:array<string,string>, body?:string}> $responses */
    public function __construct(private array $responses)
    {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): array
    {
        $this->requests[] = compact('method', 'url', 'headers', 'body');
        $r = array_shift($this->responses) ?? throw new \LogicException('No more fake responses');
        return ['status' => $r['status'], 'headers' => $r['headers'] ?? [], 'body' => $r['body'] ?? ''];
    }
}
