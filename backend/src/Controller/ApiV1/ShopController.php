<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\DeliveryAttempt;
use App\Entity\Entitlement;
use App\Entity\GameServer;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\User;
use App\Integration\GameBridgeManager;
use App\Payment\PaymentManager;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ShopController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PaymentManager $paymentManager,
        private GameBridgeManager $bridgeManager,
        private AuditLogger $auditLogger,
        private TokenStorageInterface $tokenStorage,
    ) {}

    #[Route('/api/v1/public/products', name: 'api_v1_public_products', methods: ['GET'])]
    public function publicProducts(): JsonResponse
    {
        $products = $this->entityManager->getRepository(Product::class)->findBy(['available' => true], ['category' => 'ASC', 'name' => 'ASC']);
        return new JsonResponse(['data' => array_map(static fn (Product $product) => $product->toArray(), $products)]);
    }

    #[Route('/api/v1/admin/shop/products', name: 'api_v1_admin_products', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function products(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            $data = json_decode((string) $request->getContent(), true);
            $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
            $price = is_numeric($data['price'] ?? null) ? (float) $data['price'] : -1;
            if ($name === '' || $price < 0) {
                return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Name and a non-negative price are required.']], 422);
            }
            $product = (new Product())
                ->setName($name)
                ->setCategory(is_string($data['category'] ?? null) ? $data['category'] : 'digital')
                ->setDescription(is_string($data['description'] ?? null) ? $data['description'] : '')
                ->setImage(is_string($data['image'] ?? null) ? $data['image'] : null)
                ->setPrice((string) $price)
                ->setCurrency(is_string($data['currency'] ?? null) ? $data['currency'] : 'USD')
                ->setAvailable(($data['available'] ?? true) === true)
                ->setDurationDays(is_int($data['durationDays'] ?? null) ? $data['durationDays'] : null)
                ->setDeliveryRules(is_array($data['deliveryRules'] ?? null) ? $data['deliveryRules'] : []);
            $this->entityManager->persist($product);
            $this->entityManager->flush();
            $this->auditLogger->log('shop.product_created', $this->currentUser(), 'Product:' . $product->getId());
            return new JsonResponse(['data' => $product->toArray()], 201);
        }
        $products = $this->entityManager->getRepository(Product::class)->findBy([], ['category' => 'ASC', 'name' => 'ASC']);
        return new JsonResponse(['data' => array_map(static fn (Product $product) => $product->toArray(), $products)]);
    }

    #[Route('/api/v1/admin/shop/products/{id}', name: 'api_v1_admin_product_update', methods: ['PUT', 'DELETE'])]
    #[IsGranted('ROLE_ADMIN')]
    public function productUpdate(int $id, Request $request): JsonResponse
    {
        $product = $this->entityManager->find(Product::class, $id);
        if (!$product) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Product not found.']], 404);
        }
        if ($request->isMethod('DELETE')) {
            $this->entityManager->remove($product);
            $this->entityManager->flush();
            return new JsonResponse(['data' => ['removed' => true]]);
        }
        $data = json_decode((string) $request->getContent(), true);
        if (isset($data['name'])) $product->setName((string) $data['name']);
        if (isset($data['category'])) $product->setCategory((string) $data['category']);
        if (isset($data['description'])) $product->setDescription((string) $data['description']);
        if (isset($data['image'])) $product->setImage(is_string($data['image']) ? $data['image'] : null);
        if (isset($data['price']) && is_numeric($data['price'])) $product->setPrice((string) $data['price']);
        if (isset($data['currency'])) $product->setCurrency((string) $data['currency']);
        if (isset($data['available']) && is_bool($data['available'])) $product->setAvailable($data['available']);
        if (array_key_exists('durationDays', $data)) $product->setDurationDays(is_int($data['durationDays']) ? $data['durationDays'] : null);
        if (isset($data['deliveryRules']) && is_array($data['deliveryRules'])) $product->setDeliveryRules($data['deliveryRules']);
        $this->entityManager->flush();
        return new JsonResponse(['data' => $product->toArray()]);
    }

    #[Route('/api/v1/orders', name: 'api_v1_shop_create_order', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createOrder(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user) {
            return new JsonResponse(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Authentication required.']], 401);
        }
        $data = json_decode((string) $request->getContent(), true);
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        if (!$items) {
            return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'At least one product is required.']], 422);
        }
        $order = (new Order())->setUser($user)->setCurrency(is_string($data['currency'] ?? null) ? $data['currency'] : 'USD');
        $total = 0.0;
        foreach ($items as $line) {
            $productId = is_int($line['productId'] ?? null) ? $line['productId'] : 0;
            $quantity = is_int($line['quantity'] ?? null) ? max(1, $line['quantity']) : 1;
            $product = $this->entityManager->find(Product::class, $productId);
            if (!$product || !$product->isAvailable()) {
                return new JsonResponse(['error' => ['code' => 'PRODUCT_UNAVAILABLE', 'message' => 'Product is unavailable: ' . $productId]], 409);
            }
            $orderItem = (new OrderItem())->setProduct($product)->setQuantity($quantity)->setUnitPrice($product->getPrice());
            $order->addItem($orderItem);
            $total += (float) $product->getPrice() * $quantity;
        }
        $order->setTotal((string) $total);
        $this->entityManager->persist($order);
        $this->entityManager->flush();
        $payment = $this->paymentManager->createPendingPayment($order);
        $this->auditLogger->log('shop.order_created', $user, 'Order:' . $order->getId());
        return new JsonResponse(['data' => $order->toArray(), 'payment' => $payment->toArray()], 201);
    }

    #[Route('/api/v1/orders', name: 'api_v1_shop_orders', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function orders(): JsonResponse
    {
        $user = $this->currentUser();
        $orders = $user ? $this->entityManager->getRepository(Order::class)->findBy(['user' => $user], ['createdAt' => 'DESC']) : [];
        return new JsonResponse(['data' => array_map(static fn (Order $order) => $order->toArray(), $orders)]);
    }

    #[Route('/api/v1/payments/webhook/{provider}', name: 'api_v1_payment_webhook', methods: ['POST'])]
    public function webhook(string $provider, Request $request): JsonResponse
    {
        $rawBody = (string) $request->getContent();
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = $values[0] ?? '';
            $headers[strtolower($name)] = $values[0] ?? '';
        }
        try {
            $payment = $this->paymentManager->processWebhook($provider, $rawBody, $headers);
            $this->auditLogger->log('payment.webhook_processed', null, 'Payment:' . $payment->getProviderReference());
            return new JsonResponse(['data' => $payment->toArray()]);
        } catch (\RuntimeException $error) {
            return new JsonResponse(['error' => ['code' => 'INVALID_SIGNATURE', 'message' => $error->getMessage()]], 401);
        } catch (\InvalidArgumentException $error) {
            return new JsonResponse(['error' => ['code' => 'INVALID_WEBHOOK', 'message' => $error->getMessage()]], 400);
        }
    }

    #[Route('/api/v1/admin/shop/orders', name: 'api_v1_admin_shop_orders', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function adminOrders(): JsonResponse
    {
        $orders = $this->entityManager->getRepository(Order::class)->findBy([], ['createdAt' => 'DESC']);
        return new JsonResponse(['data' => array_map(static fn (Order $order) => $order->toArray(), $orders)]);
    }

    #[Route('/api/v1/admin/shop/entitlements', name: 'api_v1_admin_shop_entitlements', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function entitlements(): JsonResponse
    {
        $entitlements = $this->entityManager->getRepository(Entitlement::class)->findBy([], ['createdAt' => 'DESC']);
        return new JsonResponse(['data' => array_map(static fn (Entitlement $entitlement) => $entitlement->toArray(), $entitlements)]);
    }

    #[Route('/api/v1/admin/shop/entitlements/reconcile', name: 'api_v1_admin_shop_reconcile', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function reconcile(): JsonResponse
    {
        $entitlements = $this->entityManager->getRepository(Entitlement::class)->findBy(['status' => 'pending']);
        $processed = 0;
        foreach ($entitlements as $entitlement) {
            if ($entitlement->getDeliveryAttempts() >= 5) {
                continue;
            }
            $attempt = (new DeliveryAttempt())->setEntitlement($entitlement);
            $rules = $entitlement->getDeliveryRules();
            $serverId = is_int($rules['serverId'] ?? null) ? $rules['serverId'] : null;
            $entitlement->incrementDeliveryAttempts();
            if (!$serverId) {
                $attempt->setStatus('delivered')->setResult('Digital entitlement recorded; no game-server delivery was configured.');
                $entitlement->setStatus('delivered');
            } else {
                $server = $this->entityManager->find(GameServer::class, $serverId);
                if (!$server || !$server->isActive()) {
                    $attempt->setStatus('failed')->setResult('Configured game server is unavailable.');
                } else {
                    $adapter = $this->bridgeManager->getAdapter($server->getGame());
                    $result = $adapter?->deliverPrivilege($server->getAddress(), $server->getPort(), (string) ($rules['playerId'] ?? ''), $rules);
                    if (is_array($result) && ($result['supported'] ?? false) === true) {
                        $attempt->setStatus('delivered')->setResult('Privilege delivered by game bridge.');
                        $entitlement->setStatus('delivered');
                    } else {
                        $reason = is_array($result) ? ($result['reason'] ?? 'Dedicated bridge did not confirm delivery.') : 'Dedicated bridge is unavailable.';
                        $attempt->setStatus('failed')->setResult($reason);
                        $entitlement->incrementDeliveryAttempts($reason);
                    }
                }
            }
            $this->entityManager->persist($attempt);
            $processed++;
        }
        $this->entityManager->flush();
        $this->auditLogger->log('shop.entitlements_reconciled', $this->currentUser(), 'Entitlements');
        return new JsonResponse(['data' => ['processed' => $processed]]);
    }

    private function currentUser(): ?User
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        return $user instanceof User ? $user : null;
    }
}
