<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_entitlements')]
#[ORM\Index(name: 'idx_cms_entitlements_status', columns: ['status'])]
class Entitlement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Product $product;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Order $order;

    #[ORM\Column(length: 20)]
    private string $status = 'pending';

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(type: 'json')]
    private array $deliveryRules = [];

    #[ORM\Column]
    private int $deliveryAttempts = 0;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $lastError = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }
    public function setUser(User $user): self { $this->user = $user; return $this; }
    public function setProduct(Product $product): self { $this->product = $product; return $this; }
    public function setOrder(Order $order): self { $this->order = $order; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function getExpiresAt(): ?\DateTimeImmutable { return $this->expiresAt; }
    public function setExpiresAt(?\DateTimeImmutable $expiresAt): self { $this->expiresAt = $expiresAt; return $this; }
    public function setDeliveryRules(array $deliveryRules): self { $this->deliveryRules = $deliveryRules; return $this; }
    public function getDeliveryRules(): array { return $this->deliveryRules; }
    public function incrementDeliveryAttempts(?string $error = null): self { $this->deliveryAttempts++; $this->lastError = $error; return $this; }
    public function getDeliveryAttempts(): int { return $this->deliveryAttempts; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'productId' => $this->product->getId(),
            'productName' => $this->product->getName(),
            'status' => $this->status,
            'expiresAt' => $this->expiresAt?->format(DATE_ATOM),
            'deliveryRules' => $this->deliveryRules,
            'deliveryAttempts' => $this->deliveryAttempts,
            'lastError' => $this->lastError,
            'createdAt' => $this->createdAt->format(DATE_ATOM),
        ];
    }
}
