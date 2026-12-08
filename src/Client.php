<?php

declare(strict_types=1);

namespace Concierge;

use Concierge\Exceptions\APIError;
use Concierge\Resources;

/**
 * Concierge API client.
 *
 * Every option falls back to an env var: CONCIERGE_API_KEY, CONCIERGE_MCP_KEY,
 * CONCIERGE_GUILD_ID, CONCIERGE_BASE_URL, CONCIERGE_ACCOUNT_TOKEN.
 */
final class Client
{
    public const VERSION = '0.2.0';

    public readonly string $baseUrl;
    public readonly ?string $apiKey;
    public readonly ?string $mcpKey;
    public readonly ?string $guildId;
    public readonly ?string $accountToken;

    public readonly Resources\Tickets $tickets;
    public readonly Resources\Agents $agents;
    public readonly Resources\Customers $customers;
    public readonly Resources\Tags $tags;
    public readonly Resources\Kb $kb;
    public readonly Resources\Transcripts $transcripts;
    public readonly Resources\Analytics $analytics;
    public readonly Resources\Csat $csat;
    public readonly Tools $tools;
    public readonly Resources\Account $account;

    private Transport $transport;

    public function __construct(
        ?string $apiKey = null,
        ?string $guildId = null,
        ?string $mcpKey = null,
        ?string $baseUrl = null,
        public readonly float $timeout = 30.0,
        public readonly int $maxRetries = 2,
        ?Transport $transport = null,
        ?string $accountToken = null,
    ) {
        $this->accountToken = $accountToken ?? self::env('CONCIERGE_ACCOUNT_TOKEN');
        $this->apiKey = $apiKey ?? self::env('CONCIERGE_API_KEY');
        $this->mcpKey = $mcpKey ?? self::env('CONCIERGE_MCP_KEY');
        $this->guildId = $guildId ?? self::env('CONCIERGE_GUILD_ID');
        $this->baseUrl = rtrim($baseUrl ?? self::env('CONCIERGE_BASE_URL') ?? 'https://api.conciergetickets.net', '/');
        $this->transport = $transport ?? new CurlTransport();

        $this->tickets = new Resources\Tickets($this);
        $this->agents = new Resources\Agents($this);
        $this->customers = new Resources\Customers($this);
        $this->tags = new Resources\Tags($this);
        $this->kb = new Resources\Kb($this);
        $this->transcripts = new Resources\Transcripts($this);
        $this->analytics = new Resources\Analytics($this);
        $this->csat = new Resources\Csat($this);
        $this->tools = new Tools($this);
        $this->account = new Resources\Account($this);
    }

    /**
     * Call a REST endpoint under /api/v1/ext/{guildId}. Null query values are dropped.
     *
     * @param array<string,mixed> $query
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null): mixed
    {
        if ($this->apiKey === null) {
            throw new \InvalidArgumentException('Missing API key: pass apiKey or set CONCIERGE_API_KEY');
        }
        return $this->call($method, '/api/v1/ext/' . rawurlencode($this->requireGuild()) . $path, $this->apiKey, $query, $body);
    }

    /**
     * Call a dashboard route under /api/v1 (e.g. /auth/me, /guilds/{id}/panels) with the account token (cpat_).
     *
     * @internal Use $client->account->request().
     * @param array<string,mixed> $query
     */
    public function accountRequest(string $method, string $path, array $query = [], ?array $body = null): mixed
    {
        if ($this->accountToken === null) {
            throw new \InvalidArgumentException('Missing account token: pass accountToken or set CONCIERGE_ACCOUNT_TOKEN');
        }
        return $this->call($method, '/api/v1/' . ltrim($path, '/'), $this->accountToken, $query, $body);
    }

    /** @param array<string,mixed> $query */
    private function call(string $method, string $path, string $token, array $query, ?array $body): mixed
    {
        $query = array_filter($query, static fn ($v) => $v !== null);
        $query = array_map(static fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : $v, $query);
        $url = $this->baseUrl . $path . ($query ? '?' . http_build_query($query) : '');
        $headers = ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'];
        $payload = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $payload = json_encode($body, JSON_THROW_ON_ERROR);
        }
        $res = $this->send($method, $url, $headers, $payload);
        return self::decode($res['body']);
    }

    /**
     * Low-level send with retries on network errors, 429 and 5xx. Throws typed errors for non-2xx.
     *
     * @internal
     * @param array<string,string> $headers
     * @return array{status:int, headers:array<string,string>, body:string}
     */
    public function send(string $method, string $url, array $headers, ?string $body): array
    {
        $headers['User-Agent'] = 'concierge-php/' . self::VERSION;
        for ($attempt = 0; ; $attempt++) {
            try {
                $res = $this->transport->send($method, $url, $headers, $body, $this->timeout);
            } catch (\RuntimeException $e) {
                if ($attempt >= $this->maxRetries) {
                    throw new APIError($e->getMessage(), 0, null, null, $e);
                }
                $this->sleep($attempt, null);
                continue;
            }
            $status = $res['status'];
            if ($status < 300) {
                return $res;
            }
            if (($status === 429 || $status >= 500) && $attempt < $this->maxRetries) {
                $this->sleep($attempt, $res['headers']['retry-after'] ?? null);
                continue;
            }
            throw APIError::fromResponse($status, self::decode($res['body']), $res['headers']);
        }
    }

    /** @internal */
    public function requireGuild(): string
    {
        return $this->guildId ?? throw new \InvalidArgumentException('Missing guild ID: pass guildId or set CONCIERGE_GUILD_ID');
    }

    /** @internal JSON if it parses, otherwise the raw string (e.g. CSV exports). */
    public static function decode(string $body): mixed
    {
        if ($body === '') {
            return null;
        }
        try {
            return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $body;
        }
    }

    private function sleep(int $attempt, ?string $retryAfter): void
    {
        $seconds = is_numeric($retryAfter) ? (float) $retryAfter : min(8.0, 0.5 * 2 ** $attempt) * (0.5 + mt_rand() / mt_getrandmax() / 2);
        usleep((int) (min($seconds, 60.0) * 1_000_000));
    }

    private static function env(string $name): ?string
    {
        $v = getenv($name);
        return $v === false || $v === '' ? null : $v;
    }
}
