<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_navigation_items')]
#[ORM\Index(name: 'idx_cms_navigation_position', columns: ['position'])]
class NavigationItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private string $label = '';

    #[ORM\Column(length: 255)]
    private string $url = '';

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column]
    private bool $active = true;

    public function getId(): ?int { return $this->id; }
    public function getLabel(): string { return $this->label; }
    public function setLabel(string $label): self { $this->label = trim($label); return $this; }
    public function getUrl(): string { return $this->url; }
    public function setUrl(string $url): self { $this->url = trim($url); return $this; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): self { $this->position = max(0, $position); return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }

    public function toArray(): array
    {
        return ['id' => $this->id, 'label' => $this->label, 'url' => $this->url, 'position' => $this->position, 'active' => $this->active];
    }
}
