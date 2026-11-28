<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_page_revisions')]
#[ORM\Index(name: 'idx_cms_page_revisions_document', columns: ['document_id'])]
class PageRevision
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private WebsiteDocument $document;

    #[ORM\Column]
    private int $revisionNumber = 1;

    #[ORM\Column(type: 'json')]
    private array $snapshot = [];

    #[ORM\Column(length: 40)]
    private string $action = 'save';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function setDocument(WebsiteDocument $document): self { $this->document = $document; return $this; }
    public function setRevisionNumber(int $revisionNumber): self { $this->revisionNumber = $revisionNumber; return $this; }
    public function setSnapshot(array $snapshot): self { $this->snapshot = $snapshot; return $this; }
    public function setAction(string $action): self { $this->action = trim($action); return $this; }
    public function getId(): ?int { return $this->id; }
    public function getRevisionNumber(): int { return $this->revisionNumber; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'revisionNumber' => $this->revisionNumber,
            'action' => $this->action,
            'createdAt' => $this->createdAt->format(DATE_ATOM),
            'snapshot' => $this->snapshot,
        ];
    }
}
