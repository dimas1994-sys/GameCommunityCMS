<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_order_items')]
class OrderItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Product $product;

    #[ORM\Column]
    private int $quantity = 1;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private string $unitPrice = '0.00';

    public function setOrder(Order $order): self { $this->order = $order; return $this; }
    public function setProduct(Product $product): self { $this->product = $product; return $this; }
    public function setQuantity(int $quantity): self { $this->quantity = max(1, $quantity); return $this; }
    public function setUnitPrice(string $unitPrice): self { $this->unitPrice = number_format((float) $unitPrice, 2, '.', ''); return $this; }
    public function getProduct(): Product { return $this->product; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'productId' => $this->product->getId(),
            'productName' => $this->product->getName(),
            'quantity' => $this->quantity,
            'unitPrice' => $this->unitPrice,
        ];
    }
}
