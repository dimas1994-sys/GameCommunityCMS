<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_moderation_records')]
#[ORM\Index(name: 'idx_moderation_player_id', columns: ['player_id', 'id'])]
#[ORM\Index(name: 'idx_moderation_created', columns: ['created_at'])]
class ModerationRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 4)]
    private string $type;

    #[ORM\Column(length: 40)]
    private string $playerId;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $playerName;

    #[ORM\Column(length: 500)]
    private string $reason;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?GameServer $server;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $serverName;

    #[ORM\Column]
    private int $createdById;

    #[ORM\Column(length: 120)]
    private string $createdByName;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expiresAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $revokedById = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $revokedByName = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $revocationReason = null;

    public function __construct(string $type, string $playerId, ?string $playerName, string $reason, ?GameServer $server, User $actor, ?\DateTimeImmutable $expiresAt)
    {
        $this->type = $type;
        $this->playerId = $playerId;
        $this->playerName = $playerName;
        $this->reason = $reason;
        $this->server = $server;
        $this->serverName = $server?->getName();
        $this->createdById = $actor->getId();
        $this->createdByName = $actor->getDisplayName();
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->expiresAt = $expiresAt;
    }

    public function getId(): ?int { return $this->id; }

    public function toArray(): array
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $createdAt = $this->asUtc($this->createdAt);
        $expiresAt = $this->expiresAt === null ? null : $this->asUtc($this->expiresAt);
        $revokedAt = $this->revokedAt === null ? null : $this->asUtc($this->revokedAt);
        return [
            'id' => $this->id,
            'type' => $this->type,
            'playerId' => $this->playerId,
            'playerName' => $this->playerName,
            'reason' => $this->reason,
            'server' => $this->serverName === null ? null : ['id' => $this->server?->getId(), 'name' => $this->serverName],
            'createdBy' => ['id' => $this->createdById, 'displayName' => $this->createdByName],
            'createdAt' => $createdAt->format(DATE_ATOM),
            'expiresAt' => $expiresAt?->format(DATE_ATOM),
            'status' => $revokedAt !== null ? 'revoked' : ($expiresAt !== null && $expiresAt <= $now ? 'expired' : 'recorded'),
            'revokedAt' => $revokedAt?->format(DATE_ATOM),
            'revokedBy' => $this->revokedById === null ? null : ['id' => $this->revokedById, 'displayName' => $this->revokedByName],
            'revocationReason' => $this->revocationReason,
        ];
    }

    private function asUtc(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date->format('Y-m-d H:i:s'), new \DateTimeZone('UTC'));
    }
}
