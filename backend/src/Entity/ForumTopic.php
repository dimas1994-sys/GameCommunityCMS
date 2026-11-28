<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_forum_topics')]
#[ORM\Index(name: 'idx_forum_topics_section_id', columns: ['section_id', 'id'])]
class ForumTopic
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ForumSection $section;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $author;

    #[ORM\Column(length: 180)]
    private string $title;

    #[ORM\Column]
    private bool $locked = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(ForumSection $section, User $author, string $title)
    {
        $this->section = $section;
        $this->author = $author;
        $this->title = $title;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getSection(): ForumSection { return $this->section; }
    public function getAuthor(): User { return $this->author; }
    public function getTitle(): string { return $this->title; }
    public function isLocked(): bool { return $this->locked; }
    public function setLocked(bool $locked): void { $this->locked = $locked; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
