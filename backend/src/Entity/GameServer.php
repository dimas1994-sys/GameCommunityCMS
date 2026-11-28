<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_game_servers')]
#[ORM\Index(name: 'idx_cms_game_servers_game', columns: ['game'])]
class GameServer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $name = '';

    #[ORM\Column(length: 40)]
    private string $game = '';

    #[ORM\Column(length: 255)]
    private string $address = '';

    #[ORM\Column]
    private int $port = 27015;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $map = null;

    #[ORM\Column(nullable: true)]
    private ?int $playerCount = null;

    #[ORM\Column(nullable: true)]
    private ?int $maxPlayers = null;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(length: 20)]
    private string $status = 'unknown';

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSuccessAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastQueryAt = null;

    #[ORM\Column(type: 'json')]
    private array $adapterCapabilities = [];

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): self { $this->name = trim($name); return $this; }
    public function getGame(): string { return $this->game; }
    public function setGame(string $game): self { $this->game = strtolower(trim($game)); return $this; }
    public function getAddress(): string { return $this->address; }
    public function setAddress(string $address): self { $this->address = trim($address); return $this; }
    public function getPort(): int { return $this->port; }
    public function setPort(int $port): self { $this->port = $port; return $this; }
    public function getMap(): ?string { return $this->map; }
    public function setMap(?string $map): self { $this->map = $map; return $this; }
    public function getPlayerCount(): ?int { return $this->playerCount; }
    public function setPlayerCount(?int $playerCount): self { $this->playerCount = $playerCount; return $this; }
    public function getMaxPlayers(): ?int { return $this->maxPlayers; }
    public function setMaxPlayers(?int $maxPlayers): self { $this->maxPlayers = $maxPlayers; return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function setLastSuccessAt(?\DateTimeImmutable $lastSuccessAt): self { $this->lastSuccessAt = $lastSuccessAt; return $this; }
    public function setLastQueryAt(?\DateTimeImmutable $lastQueryAt): self { $this->lastQueryAt = $lastQueryAt; return $this; }
    public function setAdapterCapabilities(array $capabilities): self { $this->adapterCapabilities = array_values($capabilities); return $this; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'game' => $this->game,
            'address' => $this->address,
            'port' => $this->port,
            'map' => $this->map,
            'playerCount' => $this->playerCount,
            'maxPlayers' => $this->maxPlayers,
            'active' => $this->active,
            'status' => $this->status,
            'lastSuccessAt' => $this->lastSuccessAt?->format(DATE_ATOM),
            'lastQueryAt' => $this->lastQueryAt?->format(DATE_ATOM),
            'adapterCapabilities' => $this->adapterCapabilities,
        ];
    }
}
