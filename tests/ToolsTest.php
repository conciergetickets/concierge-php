<?php

declare(strict_types=1);

namespace Concierge\Tests;

use Concierge\Client;
use Concierge\Exceptions\APIError;
use PHPUnit\Framework\TestCase;

final class ToolsTest extends TestCase
{
    private const INIT = ['status' => 200, 'headers' => ['mcp-session-id' => 'sess-1', 'content-type' => 'application/json'], 'body' => '{"jsonrpc":"2.0","id":1,"result":{}}'];
    private const NOTIFIED = ['status' => 202];

    private function client(FakeTransport $t): Client
    {
        return new Client(guildId: '123', mcpKey: 'mcp_test', baseUrl: 'https://example.test', transport: $t);
    }

    public function testHandshakeAndTypedCallOverSse(): void
    {
        $t = new FakeTransport([
            self::INIT,
            self::NOTIFIED,
            ['status' => 200, 'headers' => ['content-type' => 'text/event-stream'], 'body' => "event: message\ndata: {\"jsonrpc\":\"2.0\",\"id\":2,\"result\":{\"content\":[{\"type\":\"text\",\"text\":\"{\\\"ok\\\":true}\"}]}}\n\n"],
        ]);
        $res = $this->client($t)->tools->addTag('ticket-1', 'vip');
        $this->assertSame(['ok' => true], $res);

        $this->assertSame('https://example.test/api/v1/guilds/123/mcp', $t->requests[0]['url']);
        $this->assertSame('initialize', json_decode($t->requests[0]['body'], true)['method']);
        $this->assertSame('notifications/initialized', json_decode($t->requests[1]['body'], true)['method']);
        $call = json_decode($t->requests[2]['body'], true);
        $this->assertSame('tools/call', $call['method']);
        $this->assertSame(['name' => 'add_tag', 'arguments' => ['ticketId' => 'ticket-1', 'tag' => 'vip']], $call['params']);
        $this->assertSame('sess-1', $t->requests[2]['headers']['mcp-session-id']);
        $this->assertSame('application/json, text/event-stream', $t->requests[2]['headers']['Accept']);
    }

    public function testOptionalNullArgsAreOmittedAndTextFallsBack(): void
    {
        $t = new FakeTransport([self::INIT, self::NOTIFIED, ['status' => 200, 'body' => '{"jsonrpc":"2.0","id":2,"result":{"content":[{"type":"text","text":"done"}]}}']]);
        $this->assertSame('done', $this->client($t)->tools->addToBlacklist('u1'));
        $this->assertSame(['userId' => 'u1'], json_decode($t->requests[2]['body'], true)['params']['arguments']);
    }

    public function testReinitializesOnExpiredSession(): void
    {
        $t = new FakeTransport([
            self::INIT, self::NOTIFIED,
            ['status' => 404, 'body' => '{"error":"Session not found"}'],
            self::INIT, self::NOTIFIED,
            ['status' => 200, 'body' => '{"jsonrpc":"2.0","id":5,"result":{"content":[{"type":"text","text":"[]"}]}}'],
        ]);
        $this->assertSame([], $this->client($t)->tools->call('list_tags'));
        $this->assertCount(6, $t->requests);
    }

    public function testToolErrorThrows(): void
    {
        $t = new FakeTransport([self::INIT, self::NOTIFIED, ['status' => 200, 'body' => '{"jsonrpc":"2.0","id":2,"result":{"isError":true,"content":[{"type":"text","text":"Ticket not found"}]}}']]);
        $this->expectException(APIError::class);
        $this->expectExceptionMessage('Ticket not found');
        $this->client($t)->tools->call('get_ticket', ['ticketId' => 'x']);
    }

    public function testEmptyArgumentsEncodeAsObject(): void
    {
        $t = new FakeTransport([self::INIT, self::NOTIFIED, ['status' => 200, 'body' => '{"jsonrpc":"2.0","id":2,"result":{"content":[]}}']]);
        $this->client($t)->tools->call('get_billing_info');
        $this->assertStringContainsString('"arguments":{}', $t->requests[2]['body']);
    }
}
