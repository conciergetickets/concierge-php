<?php

declare(strict_types=1);

namespace Concierge\Resources;

final class Tags extends Resource
{
    /** @return list<mixed> */
    public function list(): array
    {
        return $this->client->request('GET', '/tags');
    }
}
