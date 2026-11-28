<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cms_extensions')]
#[ORM\UniqueConstraint(name: 'uniq_cms_extensions_key', columns: ['extension_key'])]
class Extension
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'extension_key', length: 120)]
    private string $key = '';

    #[ORM\Column(length: 180)]
    private string $name = '';

    #[ORM\Column(length: 40)]
    private string $version = '';

    #[ORM\Column(length: 20)]
    private string $type = '';

    #[ORM\Column(type: 'text')]
    private string $description = '';

    #[ORM\Column(length: 180)]
    private string $author = '';

    #[ORM\Column(length: 80)]
    private string $license = '';

    #[ORM\Column(length: 20)]
    private string $requiredApiVersion = '';

    #[ORM\Column(type: 'json')]
    private array $dependencies = [];

    #[ORM\Column(type: 'json')]
    private array $permissions = [];

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $entrypoint = null;

    #[ORM\Column(type: 'json')]
    private array $routes = [];

    #[ORM\Column(type: 'json')]
    private array $events = [];

    #[ORM\Column(type: 'json')]
    private array $migrations = [];

    #[ORM\Column]
    private bool $active = false;

    #[ORM\Column]
    private \DateTimeImmutable $installedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $activatedAt = null;

    public function __construct()
    {
        $this->installedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getKey(): string { return $this->key; }
    public function setKey(string $key): self { $this->key = trim($key); return $this; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): self { $this->name = trim($name); return $this; }
    public function getVersion(): string { return $this->version; }
    public function setVersion(string $version): self { $this->version = trim($version); return $this; }
    public function getType(): string { return $this->type; }
    public function setType(string $type): self { $this->type = trim($type); return $this; }
    public function getDescription(): string { return $this->description; }
    public function setDescription(string $description): self { $this->description = trim($description); return $this; }
    public function getAuthor(): string { return $this->author; }
    public function setAuthor(string $author): self { $this->author = trim($author); return $this; }
    public function getLicense(): string { return $this->license; }
    public function setLicense(string $license): self { $this->license = trim($license); return $this; }
    public function getRequiredApiVersion(): string { return $this->requiredApiVersion; }
    public function setRequiredApiVersion(string $requiredApiVersion): self { $this->requiredApiVersion = trim($requiredApiVersion); return $this; }
    public function getDependencies(): array { return $this->dependencies; }
    public function setDependencies(array $dependencies): self { $this->dependencies = array_values($dependencies); return $this; }
    public function getPermissions(): array { return $this->permissions; }
    public function setPermissions(array $permissions): self { $this->permissions = array_values($permissions); return $this; }
    public function getEntrypoint(): ?string { return $this->entrypoint; }
    public function setEntrypoint(?string $entrypoint): self { $this->entrypoint = $entrypoint; return $this; }
    public function getRoutes(): array { return $this->routes; }
    public function setRoutes(array $routes): self { $this->routes = $routes; return $this; }
    public function getEvents(): array { return $this->events; }
    public function setEvents(array $events): self { $this->events = $events; return $this; }
    public function getMigrations(): array { return $this->migrations; }
    public function setMigrations(array $migrations): self { $this->migrations = array_values($migrations); return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; $this->activatedAt = $active ? new \DateTimeImmutable() : null; return $this; }
    public function getInstalledAt(): \DateTimeImmutable { return $this->installedAt; }
    public function getActivatedAt(): ?\DateTimeImmutable { return $this->activatedAt; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'version' => $this->version,
            'type' => $this->type,
            'description' => $this->description,
            'author' => $this->author,
            'license' => $this->license,
            'requiredApiVersion' => $this->requiredApiVersion,
            'dependencies' => $this->dependencies,
            'permissions' => $this->permissions,
            'entrypoint' => $this->entrypoint,
            'active' => $this->active,
            'installedAt' => $this->installedAt->format(DATE_ATOM),
            'activatedAt' => $this->activatedAt?->format(DATE_ATOM),
        ];
    }
}
