<?php

declare(strict_types=1);

namespace Concierge\Resources;

final class Agents extends Resource
{
    /** @return list<array<string,mixed>> */
    public function list(): array
    {
        return $this->client->request('GET', '/agents');
    }

    /** @return array<string,mixed> */
    public function get(string $agentId): array
    {
        return $this->client->request('GET', '/agents/' . rawurlencode($agentId));
    }
}
