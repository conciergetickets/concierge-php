<?php

declare(strict_types=1);

namespace Concierge\Resources;

/** Dashboard routes authenticated with an account token (cpat_), acting as its owner across all their servers. */
final class Account extends Resource
{
    public function me(): mixed
    {
        return $this->client->accountRequest('GET', '/auth/me');
    }

    /** May fail with 502 if the owner's Discord session expired. */
    public function guilds(): mixed
    {
        return $this->client->accountRequest('GET', '/auth/guilds');
    }

    public function listTokens(): mixed
    {
        return $this->client->accountRequest('GET', '/auth/tokens');
    }

    /** @return array{id:string,name:string,token:string,prefix:string,createdAt:string} The token is shown only once. */
    public function createToken(string $name): array
    {
        return $this->client->accountRequest('POST', '/auth/tokens', body: ['name' => $name]);
    }

    public function revokeToken(string $id): void
    {
        $this->client->accountRequest('DELETE', '/auth/tokens/' . rawurlencode($id));
    }

    /**
     * Any dashboard route; $path is relative to /api/v1, e.g. '/guilds/123/panels'.
     *
     * @param array<string,mixed> $query
     */
    public function request(string $method, string $path, ?array $body = null, array $query = []): mixed
    {
        return $this->client->accountRequest($method, $path, $query, $body);
    }
}
