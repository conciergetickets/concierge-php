# concierge-php

PHP SDK for [Concierge](https://conciergetickets.net), the Discord-native support desk: the REST API, the Tools API (208 operations over MCP) and webhook verification. No dependencies beyond `ext-curl` and `ext-json`.

## Install

```bash
composer require conciergetickets/concierge-php
```

Requires PHP 8.1+.

## Auth

| What | Key | Where to get it | Env var |
| --- | --- | --- | --- |
| REST API | `conc_...` API key | Dashboard → Settings → API Keys | `CONCIERGE_API_KEY` |
| Tools API | MCP key | Dashboard → panel → MCP / AI agents | `CONCIERGE_MCP_KEY` |
| Both | Discord server ID | | `CONCIERGE_GUILD_ID` |

Keys are scoped to one server. Constructor arguments win over env vars.

## Quickstart

```php
$concierge = new Concierge\Client(apiKey: 'conc_...', guildId: '123456789012345678');

$open = $concierge->tickets->list(status: 'open', limit: 20);
foreach ($open['tickets'] as $ticket) { /* ... */ }
```

## REST

```php
$page = $concierge->tickets->list(status: 'open', agentId: null, userId: null, limit: 50, offset: 0); // ['tickets' => [...], 'total' => n]
$concierge->tickets->search('refund');
$concierge->tickets->get($ticketId);
$concierge->tickets->update($ticketId, ['priority' => 'high', 'tags' => ['billing']]);

$concierge->agents->list();             $concierge->agents->get($agentId);
$concierge->customers->list(vip: true); $concierge->customers->get($discordUserId);
$concierge->tags->list();

$concierge->kb->list();
$article = $concierge->kb->create(['title' => 'Refunds', 'content' => '...']);
$concierge->kb->update($article['id'], ['content' => '...']);
$concierge->kb->delete($article['id']);

$concierge->transcripts->list(limit: 10); $concierge->transcripts->get($ticketId);
$concierge->analytics->summary(days: 30); $concierge->analytics->peakHours(); $csv = $concierge->analytics->export(format: 'csv');
$concierge->csat->summary(); // average, count, distribution $concierge->csat->responses(minRating: 4);
```

Responses are decoded JSON arrays. Anything not covered: `$concierge->request('GET', '/tickets', ['limit' => 5])`.

## Account token (full account access)

An account token (`cpat_...`, created in the dashboard or via `createToken`) acts as you on every dashboard route (`/api/v1/auth/*`, `/api/v1/guilds/{guildId}/*`) across all servers you manage. It is only sent on these routes; it is not accepted on the `/ext/` REST API. Falls back to `CONCIERGE_ACCOUNT_TOKEN`. Treat it like a password.

```php
$client = new Concierge\Client(accountToken: 'cpat_...');

$me = $client->account->me();
$guilds = $client->account->guilds(); // 502 if your Discord session expired
$new = $client->account->createToken('ci'); // $new['token'] is shown once
$client->account->listTokens();
$client->account->revokeToken($new['id']);

// Any dashboard route, path relative to /api/v1
$panels = $client->account->request('GET', '/guilds/123/panels');
$client->account->request('PATCH', '/guilds/123/panels/p1', ['name' => 'Support']);
```

## Tools API

Every tool in `tools.json` has a typed method (generated into `src/GeneratedTools.php`), with required parameters first and optional ones as nullable named arguments:

```php
$concierge = new Concierge\Client(mcpKey: '...', guildId: '...');

$concierge->tools->addTag('ticket-uuid', 'vip');
$concierge->tools->addToBlacklist('discord-user-id', reason: 'spam');

// Or any tool by name
$concierge->tools->call('list_tags');
$concierge->tools->list(); // tool catalogue with JSON Schemas
```

The client does the MCP handshake, keeps the session ID, re-initializes once if the session expires, and parses JSON tool output (plain text is returned as a string). A tool result with `isError` throws `APIError` with `errorCode === 'tool_error'`.

Regenerate after updating `tools.json`: `php bin/generate-tools.php`.

## Webhooks

```php
use Concierge\Webhook;
use Concierge\Exceptions\WebhookVerificationError;

try {
    $event = Webhook::verify(
        file_get_contents('php://input'),        // raw body
        $_SERVER['HTTP_X_CONCIERGE_SIGNATURE'] ?? null,
        getenv('CONCIERGE_WEBHOOK_SECRET'),
    );
} catch (WebhookVerificationError $e) {
    http_response_code(400);
    exit;
}

if ($event['event'] === 'ticket_created') { /* $event['data'] */ }
```

`verify` checks the HMAC-SHA256 in constant time and rejects events whose `timestamp` is more than 5 minutes off (`tolerance: 600` to widen, `tolerance: null` to skip). Laravel route: [`examples/laravel/routes.php`](examples/laravel/routes.php).

Events: `ticket_created`, `ticket_closed`, `ticket_assigned`, `ticket_escalated`, `ticket_message`, `csat_received`, `agent_status_changed`, `test`.

## Errors

All extend `Concierge\Exceptions\APIError` (`->status`, `->errorCode`, `->body`):

| Status | Class |
| --- | --- |
| 401 | `AuthenticationError` |
| 403 | `PermissionError` (e.g. key for another server) |
| 404 | `NotFoundError` |
| 429 | `RateLimitError` (`->retryAfter`) |
| other | `APIError` (status 0 = network failure or tool error) |

## Retries and config

Network errors, 429 and 5xx are retried with exponential backoff and jitter (honouring `Retry-After`).

```php
new Concierge\Client(
    apiKey: '...',
    guildId: '...',
    mcpKey: '...',
    baseUrl: 'https://api.conciergetickets.net', // or CONCIERGE_BASE_URL
    timeout: 30.0,      // seconds
    maxRetries: 2,
    transport: null,    // implement Concierge\Transport to use your own HTTP stack
);
```

## Development

```bash
composer install
vendor/bin/phpunit
```

## License

MIT
