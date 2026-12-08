<?php

// php examples/rest.php  (needs CONCIERGE_API_KEY and CONCIERGE_GUILD_ID)

require __DIR__ . '/../vendor/autoload.php';

$concierge = new Concierge\Client();

foreach ($concierge->tickets->list(status: 'open', limit: 10)['tickets'] as $ticket) {
    echo "{$ticket['id']}  {$ticket['status']}\n";
}
print_r($concierge->csat->summary());
