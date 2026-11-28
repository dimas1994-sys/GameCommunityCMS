<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_bridge_operations')]
#[ORM\Index(name: 'idx_cms_bridge_status', columns: ['status'])]
#[ORM\Index(name: 'idx_cms_bridge_created', columns: ['created_at'])]
class BridgeOperation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 40)]
    private string $operation = '';

    #[ORM\Column(length: 20)]
    private string $status = 'pending';

    #[ORM\Column]
    private int $attemptCount = 0;

    #[ORM\Column(nullable: true)]
    private ?int $serverId = null;

    #[ORM\Column(type: 'json')]
    private array $payload = [];

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $lastError = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }
    public function setOperation(string $operation): self { $this->operation = trim($operation); return $this; }
    public function setStatus(string $status): self { $this->status = $status; if ($status === 'completed' || $status === 'failed') { $this->completedAt = new \DateTimeImmutable(); } return $this; }
    public function setServerId(?int $serverId): self { $this->serverId = $serverId; return $this; }
    public function setPayload(array $payload): self { $this->payload = $payload; return $this; }
    public function incrementAttempt(?string $error = null): self { $this->attemptCount++; $this->lastError = $error; return $this; }
    public function setLastError(?string $error): self { $this->lastError = $error; return $this; }
    public function getOperation(): string { return $this->operation; }
    public function getStatus(): string { return $this->status; }
    public function getAttemptCount(): int { return $this->attemptCount; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'operation' => $this->operation,
            'status' => $this->status,
            'attemptCount' => $this->attemptCount,
            'serverId' => $this->serverId,
            'payload' => $this->payload,
            'lastError' => $this->lastError,
            'createdAt' => $this->createdAt->format(DATE_ATOM),
            'completedAt' => $this->completedAt?->format(DATE_ATOM),
        ];
    }
}
