<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_news_posts')]
#[ORM\UniqueConstraint(name: 'uniq_cms_news_slug', columns: ['slug'])]
#[ORM\Index(name: 'idx_cms_news_status', columns: ['status'])]
#[ORM\Index(name: 'idx_cms_news_published', columns: ['published_at'])]
class NewsPost
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $title = '';

    #[ORM\Column(length: 180)]
    private string $slug = '';

    #[ORM\Column(type: 'text')]
    private string $excerpt = '';

    #[ORM\Column(type: 'text')]
    private string $content = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $image = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $category = null;

    #[ORM\Column(length: 20)]
    private string $status = 'draft';

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $author = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): self { $this->title = trim($title); return $this; }
    public function getSlug(): string { return $this->slug; }
    public function setSlug(string $slug): self { $this->slug = strtolower(trim($slug, '/ ')); return $this; }
    public function getExcerpt(): string { return $this->excerpt; }
    public function setExcerpt(string $excerpt): self { $this->excerpt = trim($excerpt); return $this; }
    public function getContent(): string { return $this->content; }
    public function setContent(string $content): self { $this->content = $content; return $this; }
    public function getImage(): ?string { return $this->image; }
    public function setImage(?string $image): self { $this->image = $image; return $this; }
    public function getCategory(): ?string { return $this->category; }
    public function setCategory(?string $category): self { $this->category = $category; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self
    {
        $this->status = in_array($status, ['draft', 'published'], true) ? $status : 'draft';
        if ($this->status === 'published' && $this->publishedAt === null) {
            $this->publishedAt = new \DateTimeImmutable();
        }
        return $this;
    }
    public function setAuthor(?User $author): self { $this->author = $author; return $this; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'content' => $this->content,
            'image' => $this->image,
            'category' => $this->category,
            'status' => $this->status,
            'publishedAt' => $this->publishedAt?->format(DATE_ATOM),
            'author' => $this->author?->toArray(),
        ];
    }
}
