<?php

declare(strict_types=1);

namespace Concierge\Resources;

final class Customers extends Resource
{
    /** @return list<array<string,mixed>> */
    public function list(?string $q = null, ?bool $vip = null, ?int $limit = null): array
    {
        return $this->client->request('GET', '/customers', compact('q', 'vip', 'limit'));
    }

    /** Look up a customer by Discord user ID. @return array<string,mixed> */
    public function get(string $userId): array
    {
        return $this->client->request('GET', '/customers/' . rawurlencode($userId));
    }
}
