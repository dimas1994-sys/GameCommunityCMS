<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_player_statistics')]
#[ORM\Index(name: 'idx_player_stats_latest', columns: ['server_id', 'player_id', 'observed_at', 'id'])]
class PlayerStatistic
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?GameServer $server;

    #[ORM\Column(length: 180)]
    private string $serverName;

    #[ORM\Column(length: 40)]
    private string $playerId;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $playerName;

    #[ORM\Column(nullable: true)]
    private ?int $playtimeSeconds;

    #[ORM\Column(nullable: true)]
    private ?int $kills;

    #[ORM\Column(nullable: true)]
    private ?int $deaths;

    #[ORM\Column(length: 150)]
    private string $source;

    #[ORM\Column]
    private \DateTimeImmutable $observedAt;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private int $createdById;

    #[ORM\Column(length: 120)]
    private string $createdByName;

    public function __construct(GameServer $server, string $playerId, ?string $playerName, ?int $playtimeSeconds, ?int $kills, ?int $deaths, string $source, \DateTimeImmutable $observedAt, User $actor)
    {
        $this->server = $server;
        $this->serverName = $server->getName();
        $this->playerId = $playerId;
        $this->playerName = $playerName;
        $this->playtimeSeconds = $playtimeSeconds;
        $this->kills = $kills;
        $this->deaths = $deaths;
        $this->source = $source;
        $this->observedAt = $observedAt;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->createdById = $actor->getId();
        $this->createdByName = $actor->getDisplayName();
    }

    public function getId(): ?int { return $this->id; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'server' => ['id' => $this->server?->getId(), 'name' => $this->serverName],
            'playerId' => $this->playerId,
            'playerName' => $this->playerName,
            'playtimeSeconds' => $this->playtimeSeconds,
            'kills' => $this->kills,
            'deaths' => $this->deaths,
            'source' => $this->source,
            'observedAt' => self::utc($this->observedAt),
            'createdAt' => self::utc($this->createdAt),
            'createdBy' => ['id' => $this->createdById, 'displayName' => $this->createdByName],
        ];
    }

    private static function utc(\DateTimeImmutable $value): string
    {
        return (new \DateTimeImmutable($value->format('Y-m-d H:i:s'), new \DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
