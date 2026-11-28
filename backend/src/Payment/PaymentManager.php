<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Entitlement;
use App\Entity\Order;
use App\Entity\Payment;
use Doctrine\ORM\EntityManagerInterface;

final class PaymentManager
{
    private ManualPaymentProvider $provider;

    public function __construct(private EntityManagerInterface $entityManager)
    {
        $this->provider = new ManualPaymentProvider();
    }

    public function getProvider(string $key): ?PaymentProviderInterface
    {
        return $key === $this->provider->getKey() ? $this->provider : null;
    }

    public function createPendingPayment(Order $order): Payment
    {
        $payment = (new Payment())
            ->setOrder($order)
            ->setProvider($this->provider->getKey())
            ->setProviderReference($this->provider->createPaymentReference($order))
            ->setAmount($order->getTotal())
            ->setCurrency($order->getCurrency())
            ->setStatus('pending');
        $this->entityManager->persist($payment);
        $this->entityManager->flush();
        return $payment;
    }

    public function processWebhook(string $providerKey, string $rawBody, array $headers): Payment
    {
        $provider = $this->getProvider($providerKey);
        if (!$provider) {
            throw new \InvalidArgumentException('Unknown payment provider.');
        }
        if (!$provider->verifyWebhook($rawBody, $headers)) {
            throw new \RuntimeException('Webhook signature verification failed.');
        }

        $data = $provider->parseWebhook($rawBody);
        $existing = $this->entityManager->getRepository(Payment::class)->findOneBy([
            'provider' => $providerKey,
            'providerReference' => $data['reference'],
        ]);
        if ($existing) {
            return $existing;
        }

        $order = $this->entityManager->getRepository(Order::class)->findOneBy(['orderNumber' => $data['orderNumber']]);
        if (!$order) {
            throw new \InvalidArgumentException('Referenced order not found.');
        }
        $payment = (new Payment())
            ->setOrder($order)
            ->setProvider($providerKey)
            ->setProviderReference($data['reference'])
            ->setAmount($data['amount'] ?: $order->getTotal())
            ->setCurrency($data['currency'] ?: $order->getCurrency())
            ->setStatus($data['event'] === 'payment.refunded' ? 'refunded' : ($data['event'] === 'payment.failed' ? 'failed' : 'pending'))
            ->setRawPayload($data);
        $this->entityManager->persist($payment);

        if ($data['event'] === 'payment.succeeded') {
            if ($order->getStatus() === 'paid') {
                $this->entityManager->flush();
                return $payment;
            }
            $payment->setStatus('paid');
            $order->setStatus('paid');
            foreach ($order->getItems() as $item) {
                $product = $item->getProduct();
                $entitlement = (new Entitlement())
                    ->setUser($order->getUser())
                    ->setProduct($product);
                $entitlement->setOrder($order)->setDeliveryRules($product->getDeliveryRules());
                if ($product->getDurationDays()) {
                    $entitlement->setExpiresAt((new \DateTimeImmutable())->modify('+'.$product->getDurationDays().' days'));
                }
                $this->entityManager->persist($entitlement);
            }
        } elseif ($data['event'] === 'payment.refunded') {
            $order->setStatus('refunded');
        } elseif ($data['event'] === 'payment.failed') {
            $order->setStatus('failed');
        }
        $this->entityManager->flush();
        return $payment;
    }
}
