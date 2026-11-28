<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

interface PaymentProviderInterface
{
    public function getKey(): string;
    public function verifyWebhook(string $rawBody, array $headers): bool;
    public function parseWebhook(string $rawBody): array;
    public function createPaymentReference(Order $order): string;
}
