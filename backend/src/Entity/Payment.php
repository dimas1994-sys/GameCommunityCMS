<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_payments')]
#[ORM\UniqueConstraint(name: 'uniq_cms_payments_provider_reference', columns: ['provider', 'provider_reference'])]
#[ORM\Index(name: 'idx_cms_payments_order', columns: ['order_id'])]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Order $order;

    #[ORM\Column(length: 40)]
    private string $provider = '';

    #[ORM\Column(name: 'provider_reference', length: 180)]
    private string $providerReference = '';

    #[ORM\Column(length: 20)]
    private string $status = 'pending';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private string $amount = '0.00';

    #[ORM\Column(length: 10)]
    private string $currency = 'USD';

    #[ORM\Column(type: 'json')]
    private array $rawPayload = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }
    public function setOrder(Order $order): self { $this->order = $order; return $this; }
    public function setProvider(string $provider): self { $this->provider = trim($provider); return $this; }
    public function setProviderReference(string $providerReference): self { $this->providerReference = trim($providerReference); return $this; }
    public function getProviderReference(): string { return $this->providerReference; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; if (in_array($status, ['paid', 'failed', 'refunded'], true)) { $this->processedAt = new \DateTimeImmutable(); } return $this; }
    public function setAmount(string $amount): self { $this->amount = number_format((float) $amount, 2, '.', ''); return $this; }
    public function setCurrency(string $currency): self { $this->currency = strtoupper($currency); return $this; }
    public function setRawPayload(array $payload): self { $this->rawPayload = $payload; return $this; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'providerReference' => $this->providerReference,
            'status' => $this->status,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'createdAt' => $this->createdAt->format(DATE_ATOM),
            'processedAt' => $this->processedAt?->format(DATE_ATOM),
        ];
    }
}
