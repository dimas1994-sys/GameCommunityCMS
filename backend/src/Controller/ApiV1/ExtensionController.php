<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\Extension;
use App\Entity\User;
use App\Service\AuditLogger;
use App\Service\ExtensionManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/extensions')]
#[IsGranted('ROLE_ADMIN')]
final class ExtensionController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ExtensionManager $extensionManager,
        private AuditLogger $auditLogger,
        private TokenStorageInterface $tokenStorage,
    ) {}

    #[Route('', name: 'api_v1_admin_extensions', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $installed = $this->entityManager->getRepository(Extension::class)->findBy([], ['type' => 'ASC', 'name' => 'ASC']);
        $installedKeys = array_map(static fn (Extension $extension) => $extension->getKey(), $installed);
        $available = array_values(array_filter(
            $this->extensionManager->discover(),
            static fn (array $manifest) => !in_array($manifest['id'], $installedKeys, true),
        ));

        return new JsonResponse([
            'data' => [
                'installed' => array_map(static fn (Extension $extension) => $extension->toArray(), $installed),
                'available' => $available,
            ],
        ]);
    }

    #[Route('/install', name: 'api_v1_admin_extensions_install', methods: ['POST'])]
    public function install(Request $request): JsonResponse
    {
        $manifest = json_decode((string) $request->getContent(), true);
        if (!is_array($manifest)) {
            return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Manifest JSON is required.']], 422);
        }
        try {
            $extension = $this->extensionManager->install($manifest);
            $this->auditLogger->log('extension.installed', $this->currentUser(), 'Extension:' . $extension->getKey());
            return new JsonResponse(['data' => $extension->toArray()], 201);
        } catch (\InvalidArgumentException $error) {
            return new JsonResponse(['error' => ['code' => 'INVALID_MANIFEST', 'message' => $error->getMessage()]], 422);
        } catch (\DomainException $error) {
            return new JsonResponse(['error' => ['code' => 'DEPENDENCY_ERROR', 'message' => $error->getMessage()]], 409);
        }
    }

    #[Route('/{id}/activate', name: 'api_v1_admin_extensions_activate', methods: ['POST'])]
    public function activate(int $id): JsonResponse
    {
        $extension = $this->entityManager->find(Extension::class, $id);
        if (!$extension) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Extension not found.']], 404);
        }
        try {
            $this->extensionManager->activate($extension);
            $this->auditLogger->log('extension.activated', $this->currentUser(), 'Extension:' . $extension->getKey());
            return new JsonResponse(['data' => $extension->toArray()]);
        } catch (\DomainException $error) {
            return new JsonResponse(['error' => ['code' => 'DEPENDENCY_ERROR', 'message' => $error->getMessage()]], 409);
        }
    }

    #[Route('/{id}/deactivate', name: 'api_v1_admin_extensions_deactivate', methods: ['POST'])]
    public function deactivate(int $id): JsonResponse
    {
        $extension = $this->entityManager->find(Extension::class, $id);
        if (!$extension) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Extension not found.']], 404);
        }
        $this->extensionManager->deactivate($extension);
        $this->auditLogger->log('extension.deactivated', $this->currentUser(), 'Extension:' . $extension->getKey());
        return new JsonResponse(['data' => $extension->toArray()]);
    }

    #[Route('/{id}', name: 'api_v1_admin_extensions_remove', methods: ['DELETE'])]
    public function remove(int $id): JsonResponse
    {
        $extension = $this->entityManager->find(Extension::class, $id);
        if (!$extension) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Extension not found.']], 404);
        }
        try {
            $this->extensionManager->remove($extension);
            $this->auditLogger->log('extension.removed', $this->currentUser(), 'Extension:' . $extension->getKey());
            return new JsonResponse(['data' => ['removed' => true]]);
        } catch (\DomainException $error) {
            return new JsonResponse(['error' => ['code' => 'DEPENDENCY_ERROR', 'message' => $error->getMessage()]], 409);
        }
    }

    private function currentUser(): ?User
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        return $user instanceof User ? $user : null;
    }
}
