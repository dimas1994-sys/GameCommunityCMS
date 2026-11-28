<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: 'App\\Repository\\UserRepository')]
#[ORM\Table(name: 'cms_users')]
#[ORM\UniqueConstraint(name: 'uniq_cms_users_email', columns: ['email'])]
#[ORM\HasLifecycleCallbacks]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $email = '';

    #[ORM\Column(length: 120)]
    private string $displayName = '';

    #[ORM\Column]
    private string $password = '';

    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $avatar = null;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $verifiedAt = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $verificationTokenHash = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $passwordResetTokenHash = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $passwordResetExpiresAt = null;

    #[ORM\OneToOne(mappedBy: 'user', cascade: ['persist', 'remove'])]
    private ?SteamAccount $steamAccount = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, Role> */
    #[ORM\ManyToMany(targetEntity: Role::class, inversedBy: 'users')]
    #[ORM\JoinTable(name: 'cms_user_roles')]
    private Collection $assignedRoles;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->assignedRoles = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): self { $this->email = mb_strtolower(trim($email)); return $this; }
    public function getDisplayName(): string { return $this->displayName; }
    public function setDisplayName(string $displayName): self { $this->displayName = trim($displayName); return $this; }
    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): self { $this->password = $password; return $this; }
    public function getUserIdentifier(): string { return $this->email; }
    public function getAvatar(): ?string { return $this->avatar; }
    public function setAvatar(?string $avatar): self { $this->avatar = $avatar; return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }
    public function isVerified(): bool { return null !== $this->verifiedAt; }
    public function getVerifiedAt(): ?\DateTimeImmutable { return $this->verifiedAt; }
    public function setVerifiedAt(?\DateTimeImmutable $verifiedAt): self { $this->verifiedAt = $verifiedAt; return $this; }
    public function getVerificationTokenHash(): ?string { return $this->verificationTokenHash; }
    public function setVerificationTokenHash(?string $hash): self { $this->verificationTokenHash = $hash; return $this; }
    public function getPasswordResetTokenHash(): ?string { return $this->passwordResetTokenHash; }
    public function setPasswordResetTokenHash(?string $hash): self { $this->passwordResetTokenHash = $hash; return $this; }
    public function getPasswordResetExpiresAt(): ?\DateTimeImmutable { return $this->passwordResetExpiresAt; }
    public function setPasswordResetExpiresAt(?\DateTimeImmutable $expiresAt): self { $this->passwordResetExpiresAt = $expiresAt; return $this; }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';
        foreach ($this->assignedRoles as $role) {
            $roles[] = $role->getName();
        }
        return array_values(array_unique($roles));
    }

    public function setRoles(array $roles): self { $this->roles = array_values(array_unique(array_filter($roles, fn ($r) => $r !== 'ROLE_USER'))); return $this; }
    public function eraseCredentials(): void {}

    /** @return Collection<int, Role> */
    public function getAssignedRoles(): Collection { return $this->assignedRoles; }
    public function addAssignedRole(Role $role): self { if (!$this->assignedRoles->contains($role)) { $this->assignedRoles->add($role); } return $this; }
    public function removeAssignedRole(Role $role): self { $this->assignedRoles->removeElement($role); return $this; }
    public function clearAssignedRoles(): self { $this->assignedRoles->clear(); return $this; }

    #[ORM\PreUpdate]
    public function touch(): void { $this->updatedAt = new \DateTimeImmutable(); }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'displayName' => $this->displayName,
            'avatar' => $this->avatar,
            'active' => $this->active,
            'verified' => $this->isVerified(),
            'roles' => $this->getRoles(),
        ];
    }
}
