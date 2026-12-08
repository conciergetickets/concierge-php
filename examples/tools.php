<?php

// php examples/tools.php  (needs CONCIERGE_MCP_KEY and CONCIERGE_GUILD_ID)

require __DIR__ . '/../vendor/autoload.php';

$concierge = new Concierge\Client();

print_r($concierge->tools->getBillingInfo());
// Any tool by name:
print_r($concierge->tools->call('list_tags'));
