<?php

declare(strict_types=1);

namespace Concierge\Tests;

use Concierge\Exceptions\WebhookVerificationError;
use Concierge\Webhook;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const BODY = '{"event":"ticket_created","timestamp":"2026-01-01T00:00:00.000Z","data":{"ticketId":"t1"}}';
    private const NOW = 1767225600; // 2026-01-01T00:00:00Z

    public function testValidSignature(): void
    {
        $sig = hash_hmac('sha256', self::BODY, 'whsec');
        $event = Webhook::verify(self::BODY, $sig, 'whsec', now: self::NOW + 10);
        $this->assertSame('ticket_created', $event['event']);
        $this->assertSame('t1', $event['data']['ticketId']);
    }

    public function testBadSignature(): void
    {
        $this->expectException(WebhookVerificationError::class);
        Webhook::verify(self::BODY, str_repeat('0', 64), 'whsec', now: self::NOW);
    }

    public function testTamperedBody(): void
    {
        $sig = hash_hmac('sha256', self::BODY, 'whsec');
        $this->expectException(WebhookVerificationError::class);
        Webhook::verify(str_replace('t1', 't2', self::BODY), $sig, 'whsec', now: self::NOW);
    }

    public function testStaleTimestamp(): void
    {
        $sig = hash_hmac('sha256', self::BODY, 'whsec');
        $this->expectException(WebhookVerificationError::class);
        $this->expectExceptionMessage('tolerance');
        Webhook::verify(self::BODY, $sig, 'whsec', now: self::NOW + 301);
    }

    public function testToleranceCanBeDisabled(): void
    {
        $sig = hash_hmac('sha256', self::BODY, 'whsec');
        $this->assertSame('ticket_created', Webhook::verify(self::BODY, $sig, 'whsec', tolerance: null)['event']);
    }
}
