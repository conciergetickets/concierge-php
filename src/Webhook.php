<?php

declare(strict_types=1);

namespace Concierge;

use Concierge\Exceptions\WebhookVerificationError;

final class Webhook
{
    /**
     * Verify a webhook from Concierge and return the decoded event.
     *
     * @param string $payload   the RAW request body, exactly as received
     * @param ?string $signature the X-Concierge-Signature header
     * @param ?int $tolerance   max age in seconds of body.timestamp (replay guard); null to skip
     * @return array{event:string, timestamp:string, data:array<string,mixed>}
     * @throws WebhookVerificationError
     */
    public static function verify(string $payload, ?string $signature, string $secret, ?int $tolerance = 300, ?int $now = null): array
    {
        if ($signature === null || $signature === '') {
            throw new WebhookVerificationError('Missing X-Concierge-Signature header');
        }
        $expected = hash_hmac('sha256', $payload, $secret);
        if (!hash_equals($expected, strtolower(trim($signature)))) {
            throw new WebhookVerificationError('Signature mismatch');
        }
        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new WebhookVerificationError('Body is not valid JSON', 0, $e);
        }
        if (!is_array($event)) {
            throw new WebhookVerificationError('Body is not a JSON object');
        }
        if ($tolerance !== null) {
            $ts = isset($event['timestamp']) && is_string($event['timestamp']) ? strtotime($event['timestamp']) : false;
            if ($ts === false || abs(($now ?? time()) - $ts) > $tolerance) {
                throw new WebhookVerificationError('Timestamp outside tolerance');
            }
        }
        return $event;
    }
}
