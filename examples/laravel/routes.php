<?php

// Laravel: add to routes/api.php and set CONCIERGE_WEBHOOK_SECRET in .env.
// Exclude the route from CSRF if you put it in routes/web.php instead.

use Concierge\Exceptions\WebhookVerificationError;
use Concierge\Webhook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/concierge', function (Request $request) {
    try {
        $event = Webhook::verify(
            $request->getContent(), // raw body, not $request->all()
            $request->header('X-Concierge-Signature'),
            env('CONCIERGE_WEBHOOK_SECRET'),
        );
    } catch (WebhookVerificationError $e) {
        return response()->json(['error' => $e->getMessage()], 400);
    }

    match ($event['event']) {
        'ticket_created' => Log::info('New ticket', $event['data']),
        'csat_received' => Log::info('CSAT', $event['data']),
        default => null,
    };

    return response()->noContent();
});
