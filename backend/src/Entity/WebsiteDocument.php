<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_website_documents')]
#[ORM\UniqueConstraint(name: 'uniq_cms_website_documents_slug', columns: ['slug'])]
class WebsiteDocument
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $title = '';

    #[ORM\Column(length: 180)]
    private string $slug = '';

    #[ORM\Column(type: 'json')]
    private array $document = [];

    #[ORM\Column(length: 20)]
    private string $status = 'draft';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->document = $this->defaultDocument();
    }

    public function getId(): ?int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): self { $this->title = trim($title); $this->touch(); return $this; }
    public function getSlug(): string { return $this->slug; }
    public function setSlug(string $slug): self { $this->slug = strtolower(trim($slug, '/ ')); $this->touch(); return $this; }
    public function getDocument(): array { return $this->document; }
    public function setDocument(array $document): self
    {
        $document['schemaVersion'] = $document['schemaVersion'] ?? 1;
        $document['metadata'] = is_array($document['metadata'] ?? null) ? $document['metadata'] : [];
        $document['components'] = is_array($document['components'] ?? null) ? $document['components'] : [];
        $document['layout'] = is_array($document['layout'] ?? null) ? $document['layout'] : ['preset' => 'full'];
        $document['responsive'] = is_array($document['responsive'] ?? null) ? $document['responsive'] : [
            'desktop' => [], 'tablet' => [], 'mobile' => [],
        ];
        $document['globalStyles'] = is_array($document['globalStyles'] ?? null) ? $document['globalStyles'] : [];
        $document['code'] = is_array($document['code'] ?? null) ? $document['code'] : ['html' => '', 'css' => '', 'javascript' => ''];
        $this->document = $document;
        $this->touch();
        return $this;
    }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self
    {
        $this->status = in_array($status, ['draft', 'published'], true) ? $status : 'draft';
        if ($this->status === 'published' && $this->publishedAt === null) {
            $this->publishedAt = new \DateTimeImmutable();
        }
        $this->touch();
        return $this;
    }
    public function getPublishedAt(): ?\DateTimeImmutable { return $this->publishedAt; }

    private function touch(): void { $this->updatedAt = new \DateTimeImmutable(); }

    private function defaultDocument(): array
    {
        return [
            'schemaVersion' => 1,
            'metadata' => ['title' => '', 'description' => '', 'slug' => ''],
            'components' => [],
            'layout' => ['preset' => 'full'],
            'responsive' => ['desktop' => [], 'tablet' => [], 'mobile' => []],
            'globalStyles' => ['colors' => [], 'typography' => [], 'spacing' => []],
            'code' => ['html' => '', 'css' => '', 'javascript' => ''],
        ];
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'status' => $this->status,
            'document' => $this->document,
            'publishedAt' => $this->publishedAt?->format(DATE_ATOM),
            'updatedAt' => $this->updatedAt->format(DATE_ATOM),
        ];
    }
}
