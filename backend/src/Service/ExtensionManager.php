<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Extension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\EventDispatcher\Event;

final class ExtensionManager
{
    private const API_VERSION = '1';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        #[Autowire('%kernel.project_dir%/config/extensions')] private string $manifestDirectory,
    ) {}

    public function discover(): array
    {
        $manifests = [];
        if (!is_dir($this->manifestDirectory)) {
            return $manifests;
        }
        foreach (glob($this->manifestDirectory . '/*.json') ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            if (is_array($manifest) && $this->validateManifest($manifest) === null) {
                $manifests[$manifest['id']] = $manifest;
            }
        }
        return array_values($manifests);
    }

    public function install(array $manifest): Extension
    {
        $error = $this->validateManifest($manifest);
        if ($error !== null) {
            throw new \InvalidArgumentException($error);
        }

        $repository = $this->entityManager->getRepository(Extension::class);
        $extension = $repository->findOneBy(['key' => $manifest['id']]);
        if ($extension) {
            throw new \DomainException('Extension is already installed.');
        }

        $dependencyError = $this->validateDependencies($manifest['dependencies'] ?? []);
        if ($dependencyError !== null) {
            throw new \DomainException($dependencyError);
        }

        $extension = $this->fromManifest($manifest);
        $this->entityManager->persist($extension);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new Event(), 'cms.extension.installed.' . $manifest['id']);
        return $extension;
    }

    public function activate(Extension $extension): void
    {
        $manifest = $this->toManifest($extension);
        $dependencyError = $this->validateDependencies($manifest['dependencies'] ?? []);
        if ($dependencyError !== null) {
            throw new \DomainException($dependencyError);
        }
        if ($extension->getType() === 'theme') {
            $activeThemes = $this->entityManager->getRepository(Extension::class)->findBy(['type' => 'theme', 'active' => true]);
            foreach ($activeThemes as $activeTheme) {
                if ($activeTheme->getId() !== $extension->getId()) {
                    $activeTheme->setActive(false);
                }
            }
        }
        $extension->setActive(true);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new Event(), 'cms.extension.activated.' . $extension->getKey());
    }

    public function deactivate(Extension $extension): void
    {
        $extension->setActive(false);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new Event(), 'cms.extension.deactivated.' . $extension->getKey());
    }

    public function remove(Extension $extension): void
    {
        $dependents = $this->entityManager->getRepository(Extension::class)->findBy(['active' => true]);
        foreach ($dependents as $dependent) {
            if (in_array($extension->getKey(), $dependent->getDependencies(), true)) {
                throw new \DomainException('Cannot remove an active dependency.');
            }
        }
        $this->eventDispatcher->dispatch(new Event(), 'cms.extension.removed.' . $extension->getKey());
        $this->entityManager->remove($extension);
        $this->entityManager->flush();
    }

    public function validateManifest(array $manifest): ?string
    {
        foreach (['id', 'name', 'version', 'description', 'author', 'license', 'required_api_version', 'entrypoint', 'type'] as $field) {
            if (!array_key_exists($field, $manifest) || !is_string($manifest[$field]) || trim($manifest[$field]) === '') {
                return 'Manifest field is missing or invalid: ' . $field;
            }
        }
        if (!in_array($manifest['type'], ['module', 'plugin', 'theme', 'block', 'bridge'], true)) {
            return 'Manifest type is invalid.';
        }
        if (!preg_match('/^[a-z0-9][a-z0-9._-]*$/', $manifest['id'])) {
            return 'Manifest ID contains invalid characters.';
        }
        if (!str_starts_with($manifest['required_api_version'], self::API_VERSION . '.')) {
            return 'Extension requires an incompatible CMS API version.';
        }
        foreach (['dependencies', 'permissions', 'routes', 'events', 'migrations'] as $field) {
            if (isset($manifest[$field]) && !is_array($manifest[$field])) {
                return 'Manifest field must be an array: ' . $field;
            }
        }
        return null;
    }

    private function validateDependencies(array $dependencies): ?string
    {
        foreach ($dependencies as $dependency) {
            if (!is_string($dependency)) {
                return 'Dependency declarations must be extension IDs.';
            }
            $installed = $this->entityManager->getRepository(Extension::class)->findOneBy(['key' => $dependency, 'active' => true]);
            if (!$installed) {
                return 'Required active dependency is not installed: ' . $dependency;
            }
        }
        return null;
    }

    private function fromManifest(array $manifest): Extension
    {
        return (new Extension())
            ->setKey($manifest['id'])
            ->setName($manifest['name'])
            ->setVersion($manifest['version'])
            ->setType($manifest['type'])
            ->setDescription($manifest['description'])
            ->setAuthor($manifest['author'])
            ->setLicense($manifest['license'])
            ->setRequiredApiVersion($manifest['required_api_version'])
            ->setDependencies($manifest['dependencies'] ?? [])
            ->setPermissions($manifest['permissions'] ?? [])
            ->setEntrypoint($manifest['entrypoint'])
            ->setRoutes($manifest['routes'] ?? [])
            ->setEvents($manifest['events'] ?? [])
            ->setMigrations($manifest['migrations'] ?? []);
    }

    private function toManifest(Extension $extension): array
    {
        return [
            'dependencies' => $extension->getDependencies(),
            'required_api_version' => $extension->getRequiredApiVersion(),
        ];
    }
}
