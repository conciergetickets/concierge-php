<?php

declare(strict_types=1);

namespace Concierge\Resources;

final class Csat extends Resource
{
    /** @return array{average: float|int|null, count: int, distribution: array<string,int>} */
    public function summary(): array
    {
        return $this->client->request('GET', '/csat');
    }

    /** @return list<array<string,mixed>> */
    public function responses(?int $limit = null, ?int $minRating = null): array
    {
        return $this->client->request('GET', '/csat/responses', compact('limit', 'minRating'));
    }
}
