<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_notifications')]
#[ORM\Index(name: 'idx_notifications_recipient_id', columns: ['recipient_id', 'id'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $recipient;

    #[ORM\Column(length: 255)]
    private string $message;

    #[ORM\Column(length: 255)]
    private string $url;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    public function __construct(User $recipient, string $message, string $url)
    {
        $this->recipient = $recipient;
        $this->message = $message;
        $this->url = $url;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getRecipient(): User { return $this->recipient; }
    public function getUrl(): string { return $this->url; }
    public function markRead(): void { $this->readAt ??= new \DateTimeImmutable(); }
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'message' => $this->message,
            'url' => $this->url,
            'createdAt' => $this->createdAt->format(DATE_ATOM),
            'readAt' => $this->readAt?->format(DATE_ATOM),
        ];
    }
}
