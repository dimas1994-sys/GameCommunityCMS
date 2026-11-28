<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_audit_logs')]
#[ORM\Index(name: 'idx_cms_audit_created', columns: ['created_at'])]
#[ORM\Index(name: 'idx_cms_audit_actor', columns: ['actor_id'])]
class AuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $action = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $subject = null;

    #[ORM\Column(type: 'json')]
    private array $context = [];

    #[ORM\Column(nullable: true)]
    private ?int $actorId = null;

    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function setAction(string $action): self { $this->action = trim($action); return $this; }
    public function setSubject(?string $subject): self { $this->subject = $subject; return $this; }
    public function setContext(array $context): self { $this->context = $context; return $this; }
    public function setActorId(?int $actorId): self { $this->actorId = $actorId; return $this; }
    public function setIpAddress(?string $ipAddress): self { $this->ipAddress = $ipAddress; return $this; }
    public function toArray(): array
    {
        return ['id' => $this->id, 'action' => $this->action, 'subject' => $this->subject, 'context' => $this->context, 'actorId' => $this->actorId, 'ipAddress' => $this->ipAddress, 'createdAt' => $this->createdAt->format(DATE_ATOM)];
    }
}
