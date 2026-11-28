<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_steam_accounts')]
#[ORM\UniqueConstraint(name: 'uniq_cms_steam_id', columns: ['steam_id64'])]
class SteamAccount
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'steamAccount')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 20)]
    private string $steamId64 = '';

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $personaName = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $avatar = null;

    #[ORM\Column]
    private \DateTimeImmutable $linkedAt;

    public function __construct() { $this->linkedAt = new \DateTimeImmutable(); }
    public function setUser(User $user): self { $this->user = $user; return $this; }
    public function getUser(): User { return $this->user; }
    public function getSteamId64(): string { return $this->steamId64; }
    public function setSteamId64(string $steamId64): self { $this->steamId64 = trim($steamId64); return $this; }
    public function setPersonaName(?string $personaName): self { $this->personaName = $personaName; return $this; }
    public function getPersonaName(): ?string { return $this->personaName; }
    public function setAvatar(?string $avatar): self { $this->avatar = $avatar; return $this; }
    public function getAvatar(): ?string { return $this->avatar; }

    public function toArray(): array
    {
        return [
            'steamId64' => $this->steamId64,
            'personaName' => $this->personaName,
            'avatar' => $this->avatar,
            'linkedAt' => $this->linkedAt->format(DATE_ATOM),
        ];
    }
}
