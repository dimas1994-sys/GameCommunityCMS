<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_forum_sections')]
class ForumSection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(length: 500)]
    private string $description;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?ForumCategory $category = null;

    #[ORM\Column(length: 20)]
    private string $readAccess = 'public';

    #[ORM\Column(length: 20)]
    private string $writeAccess = 'members';

    public function __construct(string $name, string $description)
    {
        $this->name = $name;
        $this->description = $description;
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getDescription(): string { return $this->description; }
    public function getCategory(): ?ForumCategory { return $this->category; }
    public function getReadAccess(): string { return $this->readAccess; }
    public function getWriteAccess(): string { return $this->writeAccess; }
    public function configure(string $name, string $description, ?ForumCategory $category, string $readAccess, string $writeAccess): void
    {
        $this->name = $name;
        $this->description = $description;
        $this->category = $category;
        $this->readAccess = $readAccess;
        $this->writeAccess = $writeAccess;
    }
}
