<?php

declare(strict_types=1);

namespace Concierge;

use Concierge\Exceptions\APIError;

/**
 * Tools API (MCP Streamable HTTP, JSON-RPC 2.0). Typed methods live in GeneratedTools;
 * use call() for anything else.
 */
final class Tools extends GeneratedTools
{
    private ?string $sessionId = null;
    private int $nextId = 1;

    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Call a tool by name. Returns the parsed JSON of the text result when it is JSON,
     * the text otherwise, or the raw result when it has no text content.
     *
     * @param array<string,mixed> $arguments
     * @throws APIError when the tool reports isError
     */
    public function call(string $name, array $arguments = []): mixed
    {
        $result = $this->rpc('tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
        $text = implode('', array_map(
            static fn ($c) => ($c['type'] ?? '') === 'text' ? (string) $c['text'] : '',
            $result['content'] ?? [],
        ));
        $value = $text === '' ? $result : Client::decode($text);
        if (!empty($result['isError'])) {
            throw new APIError(is_string($value) ? $value : "Tool $name failed", 0, 'tool_error', $value);
        }
        return $value;
    }

    /** @return list<array{name:string, description?:string, inputSchema:array<string,mixed>}> */
    public function list(): array
    {
        return $this->rpc('tools/list', (object) [])['tools'] ?? [];
    }

    private function rpc(string $method, array|object $params, bool $retried = false): mixed
    {
        if ($this->sessionId === null) {
            $this->initialize();
        }
        try {
            $msg = $this->post(['jsonrpc' => '2.0', 'id' => $this->nextId++, 'method' => $method, 'params' => $params]);
        } catch (APIError $e) {
            // Sessions expire server-side; re-initialize once.
            if (!$retried && in_array($e->status, [400, 404], true) && stripos($e->getMessage() . json_encode($e->body), 'session') !== false) {
                $this->sessionId = null;
                return $this->rpc($method, $params, true);
            }
            throw $e;
        }
        if (isset($msg['error'])) {
            throw new APIError((string) ($msg['error']['message'] ?? 'JSON-RPC error'), 0, (string) ($msg['error']['code'] ?? ''), $msg['error']);
        }
        return $msg['result'] ?? null;
    }

    private function initialize(): void
    {
        $this->post(['jsonrpc' => '2.0', 'id' => $this->nextId++, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2024-11-05',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'concierge-php', 'version' => Client::VERSION],
        ]], true);
        $this->post(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
    }

    private function post(array $message, bool $captureSession = false): mixed
    {
        $key = $this->client->mcpKey ?? throw new \InvalidArgumentException('Missing MCP key: pass mcpKey or set CONCIERGE_MCP_KEY');
        $headers = [
            'Authorization' => "Bearer $key",
            'Content-Type' => 'application/json',
            'Accept' => 'application/json, text/event-stream',
        ];
        if ($this->sessionId !== null) {
            $headers['mcp-session-id'] = $this->sessionId;
        }
        $url = $this->client->baseUrl . '/api/v1/guilds/' . rawurlencode($this->client->requireGuild()) . '/mcp';
        $res = $this->client->send('POST', $url, $headers, json_encode($message, JSON_THROW_ON_ERROR));
        if ($captureSession && isset($res['headers']['mcp-session-id'])) {
            $this->sessionId = $res['headers']['mcp-session-id'];
        }
        $body = $res['body'];
        if (str_contains($res['headers']['content-type'] ?? '', 'text/event-stream')) {
            // Take the last data: line that carries a JSON-RPC message.
            $parsed = null;
            foreach (preg_split('/\r?\n/', $body) as $line) {
                if (str_starts_with($line, 'data:')) {
                    $parsed = Client::decode(trim(substr($line, 5))) ?? $parsed;
                }
            }
            return $parsed;
        }
        return Client::decode($body);
    }
}
