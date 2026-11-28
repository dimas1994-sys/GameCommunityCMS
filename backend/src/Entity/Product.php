<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_products')]
#[ORM\Index(name: 'idx_cms_products_category', columns: ['category'])]
#[ORM\Index(name: 'idx_cms_products_available', columns: ['available'])]
class Product
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $name = '';

    #[ORM\Column(length: 80)]
    private string $category = '';

    #[ORM\Column(type: 'text')]
    private string $description = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $image = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private string $price = '0.00';

    #[ORM\Column(length: 10)]
    private string $currency = 'USD';

    #[ORM\Column]
    private bool $available = true;

    #[ORM\Column(nullable: true)]
    private ?int $durationDays = null;

    #[ORM\Column(type: 'json')]
    private array $deliveryRules = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }
    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): self { $this->name = trim($name); return $this; }
    public function getCategory(): string { return $this->category; }
    public function setCategory(string $category): self { $this->category = strtolower(trim($category)); return $this; }
    public function getDescription(): string { return $this->description; }
    public function setDescription(string $description): self { $this->description = trim($description); return $this; }
    public function getImage(): ?string { return $this->image; }
    public function setImage(?string $image): self { $this->image = $image; return $this; }
    public function getPrice(): string { return $this->price; }
    public function setPrice(string $price): self { $this->price = number_format((float) $price, 2, '.', ''); return $this; }
    public function getCurrency(): string { return strtoupper($this->currency); }
    public function setCurrency(string $currency): self { $this->currency = strtoupper(trim($currency)); return $this; }
    public function isAvailable(): bool { return $this->available; }
    public function setAvailable(bool $available): self { $this->available = $available; return $this; }
    public function getDurationDays(): ?int { return $this->durationDays; }
    public function setDurationDays(?int $durationDays): self { $this->durationDays = $durationDays; return $this; }
    public function getDeliveryRules(): array { return $this->deliveryRules; }
    public function setDeliveryRules(array $deliveryRules): self { $this->deliveryRules = $deliveryRules; return $this; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category,
            'description' => $this->description,
            'image' => $this->image,
            'price' => $this->price,
            'currency' => $this->currency,
            'available' => $this->available,
            'durationDays' => $this->durationDays,
            'deliveryRules' => $this->deliveryRules,
        ];
    }
}
