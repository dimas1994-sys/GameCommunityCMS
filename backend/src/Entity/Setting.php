<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_settings')]
class Setting
{
    #[ORM\Id]
    #[ORM\Column(length: 120)]
    private string $key = '';

    #[ORM\Column(type: 'text')]
    private string $value = '';

    public function getKey(): string { return $this->key; }
    public function setKey(string $key): self { $this->key = strtolower(trim($key)); return $this; }
    public function getValue(): string { return $this->value; }
    public function setValue(string $value): self { $this->value = $value; return $this; }
}
