<?php

declare(strict_types=1);

namespace Concierge\Resources;

abstract class Resource
{
    public function __construct(protected readonly \Concierge\Client $client)
    {
    }
}
