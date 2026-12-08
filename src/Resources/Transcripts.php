<?php

declare(strict_types=1);

namespace Concierge\Resources;

final class Transcripts extends Resource
{
    /** @return list<array<string,mixed>> */
    public function list(?int $limit = null): array
    {
        return $this->client->request('GET', '/transcripts', compact('limit'));
    }

    /** @return array<string,mixed> */
    public function get(string $ticketId): array
    {
        return $this->client->request('GET', '/transcripts/' . rawurlencode($ticketId));
    }
}
