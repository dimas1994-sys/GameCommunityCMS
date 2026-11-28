<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_forum_posts')]
#[ORM\Index(name: 'idx_forum_posts_topic_id', columns: ['topic_id', 'id'])]
class ForumPost
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ForumTopic $topic;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $author;

    #[ORM\Column(type: 'text')]
    private string $body;

    #[ORM\Column]
    private bool $hidden = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(ForumTopic $topic, User $author, string $body)
    {
        $this->topic = $topic;
        $this->author = $author;
        $this->body = $body;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getAuthor(): User { return $this->author; }
    public function getBody(): string { return $this->body; }
    public function isHidden(): bool { return $this->hidden; }
    public function setHidden(bool $hidden): void { $this->hidden = $hidden; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
