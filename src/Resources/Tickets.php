<?php

declare(strict_types=1);

namespace Concierge\Resources;

final class Tickets extends Resource
{
    /** @return array{tickets: list<array<string,mixed>>, total: int} */
    public function list(?string $status = null, ?string $agentId = null, ?string $userId = null, ?int $limit = null, ?int $offset = null): array
    {
        return $this->client->request('GET', '/tickets', compact('status', 'agentId', 'userId', 'limit', 'offset'));
    }

    /** @return list<array<string,mixed>> */
    public function search(string $q, ?int $limit = null): array
    {
        return $this->client->request('GET', '/tickets/search', compact('q', 'limit'));
    }

    /** @return array<string,mixed> */
    public function get(string $ticketId): array
    {
        return $this->client->request('GET', '/tickets/' . rawurlencode($ticketId));
    }

    /**
     * @param array<string,mixed> $fields e.g. ['status' => ..., 'priority' => ..., 'tags' => [...]]
     * @return array<string,mixed>
     */
    public function update(string $ticketId, array $fields): array
    {
        return $this->client->request('PATCH', '/tickets/' . rawurlencode($ticketId), [], $fields);
    }
}
