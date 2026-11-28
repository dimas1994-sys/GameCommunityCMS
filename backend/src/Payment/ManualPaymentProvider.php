<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

final class ManualPaymentProvider implements PaymentProviderInterface
{
    public function getKey(): string { return 'manual'; }

    public function verifyWebhook(string $rawBody, array $headers): bool
    {
        $secret = $_ENV['PAYMENT_WEBHOOK_SECRET'] ?? '';
        $signature = $headers['x-cms-signature'] ?? $headers['X-CMS-Signature'] ?? '';
        return $secret !== '' && is_string($signature) && hash_equals('sha256=' . hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    public function parseWebhook(string $rawBody): array
    {
        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            throw new \InvalidArgumentException('Webhook body must be valid JSON.');
        }
        return [
            'reference' => is_string($data['reference'] ?? null) ? $data['reference'] : '',
            'orderNumber' => is_string($data['orderNumber'] ?? null) ? $data['orderNumber'] : '',
            'event' => is_string($data['event'] ?? null) ? $data['event'] : '',
            'amount' => is_numeric($data['amount'] ?? null) ? (string) $data['amount'] : '',
            'currency' => is_string($data['currency'] ?? null) ? strtoupper($data['currency']) : '',
        ];
    }

    public function createPaymentReference(Order $order): string
    {
        return 'manual-' . $order->getOrderNumber();
    }
}
