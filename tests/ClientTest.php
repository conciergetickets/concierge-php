<?php

declare(strict_types=1);

namespace Concierge\Tests;

use Concierge\Client;
use Concierge\Exceptions\APIError;
use Concierge\Exceptions\AuthenticationError;
use Concierge\Exceptions\NotFoundError;
use Concierge\Exceptions\PermissionError;
use Concierge\Exceptions\RateLimitError;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private function client(FakeTransport $t, int $retries = 2): Client
    {
        return new Client(apiKey: 'conc_test', guildId: '123', mcpKey: 'mcp_test', baseUrl: 'https://example.test/', maxRetries: $retries, transport: $t);
    }

    public function testListTicketsBuildsUrlAndHeaders(): void
    {
        $t = new FakeTransport([['status' => 200, 'body' => '{"tickets":[{"id":"t1"}],"total":1}']]);
        $res = $this->client($t)->tickets->list(status: 'open', userId: 'u1', limit: 5, offset: 10);
        $this->assertSame(['tickets' => [['id' => 't1']], 'total' => 1], $res);
        $r = $t->requests[0];
        $this->assertSame('GET', $r['method']);
        $this->assertSame('https://example.test/api/v1/ext/123/tickets?status=open&userId=u1&limit=5&offset=10', $r['url']);
        $this->assertSame('Bearer conc_test', $r['headers']['Authorization']);
        $this->assertSame('concierge-php/' . Client::VERSION, $r['headers']['User-Agent']);
    }

    public function testCsatSummaryShape(): void
    {
        $t = new FakeTransport([['status' => 200, 'body' => '{"average":4.5,"count":2,"distribution":{"4":1,"5":1}}']]);
        $res = $this->client($t)->csat->summary();
        $this->assertSame(4.5, $res['average']);
        $this->assertSame(['4' => 1, '5' => 1], $res['distribution']);
        $this->assertSame('https://example.test/api/v1/ext/123/csat', $t->requests[0]['url']);
    }

    public function testUpdateSendsJsonBody(): void
    {
        $t = new FakeTransport([['status' => 200, 'body' => '{"id":"t1","subject":"x"}']]);
        $this->client($t)->tickets->update('t1', ['subject' => 'x']);
        $this->assertSame('PATCH', $t->requests[0]['method']);
        $this->assertSame('{"subject":"x"}', $t->requests[0]['body']);
        $this->assertSame('application/json', $t->requests[0]['headers']['Content-Type']);
    }

    public function testBooleanQueryAndCsvExport(): void
    {
        $t = new FakeTransport([['status' => 200, 'body' => '{"customers":[],"total":0}'], ['status' => 200, 'body' => "a,b\n1,2"]]);
        $c = $this->client($t);
        $c->customers->list(vip: true);
        $this->assertStringEndsWith('/customers?vip=true', $t->requests[0]['url']);
        $this->assertSame("a,b\n1,2", $c->analytics->export(format: 'csv'));
    }

    public function testRetriesOn429ThenSucceeds(): void
    {
        $t = new FakeTransport([
            ['status' => 429, 'headers' => ['retry-after' => '0'], 'body' => '{"error":"slow down"}'],
            ['status' => 503, 'headers' => ['retry-after' => '0']],
            ['status' => 200, 'body' => '[]'],
        ]);
        $this->assertSame([], $this->client($t)->tags->list());
        $this->assertCount(3, $t->requests);
    }

    public function testRateLimitErrorAfterRetriesExhausted(): void
    {
        $t = new FakeTransport([['status' => 429, 'headers' => ['retry-after' => '7'], 'body' => '{"error":"slow down","code":"rate_limited"}']]);
        try {
            $this->client($t, 0)->tags->list();
            $this->fail('expected exception');
        } catch (RateLimitError $e) {
            $this->assertSame('slow down', $e->getMessage());
            $this->assertSame('rate_limited', $e->errorCode);
            $this->assertSame(7.0, $e->retryAfter);
        }
    }

    /** @return iterable<array{int, class-string}> */
    public static function errorProvider(): iterable
    {
        yield [401, AuthenticationError::class];
        yield [403, PermissionError::class];
        yield [404, NotFoundError::class];
        yield [400, APIError::class];
    }

    /** @dataProvider errorProvider */
    public function testTypedErrors(int $status, string $class): void
    {
        $t = new FakeTransport([['status' => $status, 'body' => '{"error":"nope"}']]);
        $this->expectException($class);
        $this->expectExceptionMessage('nope');
        $this->client($t)->agents->get('a1');
    }

    public function testEnvFallback(): void
    {
        putenv('CONCIERGE_API_KEY=conc_env');
        putenv('CONCIERGE_GUILD_ID=999');
        try {
            $c = new Client();
            $this->assertSame('conc_env', $c->apiKey);
            $this->assertSame('999', $c->guildId);
            $this->assertSame('https://api.conciergetickets.net', $c->baseUrl);
        } finally {
            putenv('CONCIERGE_API_KEY');
            putenv('CONCIERGE_GUILD_ID');
        }
    }

    public function testAccountRoutesUseAccountToken(): void
    {
        $t = new FakeTransport([
            ['status' => 200, 'body' => '{"id":"u1"}'],
            ['status' => 503], ['status' => 200, 'body' => '{"id":"k1","token":"cpat_x"}'],
            ['status' => 204],
            ['status' => 200, 'body' => '[]'],
        ]);
        $c = new Client(apiKey: 'conc_test', baseUrl: 'https://example.test', maxRetries: 1, transport: $t, accountToken: 'cpat_test');
        $this->assertSame(['id' => 'u1'], $c->account->me());
        $this->assertSame('https://example.test/api/v1/auth/me', $t->requests[0]['url']);
        $this->assertSame('Bearer cpat_test', $t->requests[0]['headers']['Authorization']);
        $this->assertSame('cpat_x', $c->account->createToken('ci')['token']);
        $this->assertSame('{"name":"ci"}', $t->requests[2]['body']);
        $c->account->revokeToken('k1');
        $this->assertSame(['DELETE', 'https://example.test/api/v1/auth/tokens/k1'], [$t->requests[3]['method'], $t->requests[3]['url']]);
        $c->account->request('GET', '/guilds/9/panels', query: ['limit' => 2]);
        $this->assertSame('https://example.test/api/v1/guilds/9/panels?limit=2', $t->requests[4]['url']);
    }

    public function testMissingAccountToken(): void
    {
        putenv('CONCIERGE_ACCOUNT_TOKEN');
        $this->expectExceptionMessage('CONCIERGE_ACCOUNT_TOKEN');
        (new Client(apiKey: 'conc_test', transport: new FakeTransport([])))->account->me();
    }
}
