<?php

declare(strict_types=1);

namespace Concierge\Resources;

final class Analytics extends Resource
{
    /** @return array<string,mixed> */
    public function summary(?int $days = null): array
    {
        return $this->client->request('GET', '/analytics', compact('days'));
    }

    public function peakHours(?int $days = null): mixed
    {
        return $this->client->request('GET', '/analytics/peak-hours', compact('days'));
    }

    /** Returns the CSV string for format "csv", decoded JSON for "json". */
    public function export(?int $days = null, ?string $format = null): mixed
    {
        return $this->client->request('GET', '/analytics/export', compact('days', 'format'));
    }
}
