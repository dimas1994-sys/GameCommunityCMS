<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_delivery_attempts')]
#[ORM\Index(name: 'idx_cms_delivery_attempt_status', columns: ['status'])]
class DeliveryAttempt
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Entitlement $entitlement;

    #[ORM\Column(length: 20)]
    private string $status = 'pending';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $result = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }
    public function setEntitlement(Entitlement $entitlement): self { $this->entitlement = $entitlement; return $this; }
    public function setStatus(string $status): self { $this->status = $status; if (in_array($status, ['delivered', 'failed'], true)) { $this->completedAt = new \DateTimeImmutable(); } return $this; }
    public function setResult(?string $result): self { $this->result = $result; return $this; }
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'result' => $this->result,
            'createdAt' => $this->createdAt->format(DATE_ATOM),
            'completedAt' => $this->completedAt?->format(DATE_ATOM),
        ];
    }
}
