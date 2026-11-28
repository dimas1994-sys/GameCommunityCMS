<?php

declare(strict_types=1);

namespace App\Tests\Payment;

use App\Payment\ManualPaymentProvider;
use PHPUnit\Framework\TestCase;

final class ManualPaymentProviderTest extends TestCase
{
    public function testWebhookSignatureIsVerifiedWithHmacSha256(): void
    {
        $_ENV['PAYMENT_WEBHOOK_SECRET'] = 'test-secret';
        $provider = new ManualPaymentProvider();
        $body = '{"reference":"manual-GC-123","orderNumber":"GC-123","event":"payment.succeeded","amount":"9.99","currency":"USD"}';
        $signature = 'sha256=' . hash_hmac('sha256', $body, 'test-secret');

        self::assertTrue($provider->verifyWebhook($body, ['x-cms-signature' => $signature]));
        self::assertFalse($provider->verifyWebhook($body, ['x-cms-signature' => 'sha256=invalid']));
    }

    public function testWebhookMustBeValidJson(): void
    {
        $provider = new ManualPaymentProvider();

        $this->expectException(\InvalidArgumentException::class);
        $provider->parseWebhook('not-json');
    }
}
