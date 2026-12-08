<?php

declare(strict_types=1);

namespace Concierge\Resources;

final class Kb extends Resource
{
    /** @return list<array<string,mixed>> */
    public function list(): array
    {
        return $this->client->request('GET', '/kb');
    }

    /** @param array<string,mixed> $article @return array<string,mixed> */
    public function create(array $article): array
    {
        return $this->client->request('POST', '/kb', [], $article);
    }

    /** @param array<string,mixed> $fields @return array<string,mixed> */
    public function update(string $id, array $fields): array
    {
        return $this->client->request('PATCH', '/kb/' . rawurlencode($id), [], $fields);
    }

    public function delete(string $id): mixed
    {
        return $this->client->request('DELETE', '/kb/' . rawurlencode($id));
    }
}
