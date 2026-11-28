<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\AuditLog;
use App\Entity\Role;
use App\Entity\Setting;
use App\Entity\User;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

#[Route('/api/v1/admin')]
#[IsGranted('ROLE_ADMIN')]
final class AdminController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AuditLogger $auditLogger,
        private TokenStorageInterface $tokenStorage,
    ) {}

    #[Route('/users', name: 'api_v1_admin_users', methods: ['GET'])]
    public function users(Request $request): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $query = $this->entityManager->getRepository(User::class)->createQueryBuilder('u')
            ->orderBy('u.id', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery();
        $paginator = new Paginator($query);
        $items = array_map(static fn (User $user) => $user->toArray(), iterator_to_array($paginator));

        return new JsonResponse([
            'data' => $items,
            'meta' => ['page' => $page, 'limit' => $limit, 'total' => count($paginator)],
        ]);
    }

    #[Route('/users/{id}/active', name: 'api_v1_admin_set_user_active', methods: ['PATCH'])]
    public function setUserActive(int $id, Request $request): JsonResponse
    {
        $user = $this->entityManager->find(User::class, $id);
        if (!$user) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'User not found.']], 404);
        }
        $data = json_decode((string) $request->getContent(), true);
        $active = $data['active'] ?? null;
        if (!is_bool($active)) {
            return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'active must be a boolean.']], 422);
        }
        $user->setActive($active);
        $this->entityManager->flush();
        $this->auditLogger->log($active ? 'admin.user_activated' : 'admin.user_suspended', $this->getCurrentUser(), 'User:' . $id);
        return new JsonResponse(['data' => $user->toArray()]);
    }

    #[Route('/roles', name: 'api_v1_admin_roles', methods: ['GET', 'POST'])]
    public function roles(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            $data = json_decode((string) $request->getContent(), true);
            $name = is_string($data['name'] ?? null) ? strtoupper(trim($data['name'])) : '';
            if (!preg_match('/^ROLE_[A-Z0-9_]+$/', $name)) {
                return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Role name must use the ROLE_* format.']], 422);
            }
            $existing = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => $name]);
            if ($existing) {
                return new JsonResponse(['error' => ['code' => 'ROLE_EXISTS', 'message' => 'Role already exists.']], 409);
            }
            $role = (new Role())->setName($name)->setDescription(is_string($data['description'] ?? null) ? $data['description'] : '');
            $this->entityManager->persist($role);
            $this->entityManager->flush();
            $this->auditLogger->log('admin.role_created', $this->getCurrentUser(), 'Role:' . $role->getId());
            return new JsonResponse(['data' => ['id' => $role->getId(), 'name' => $role->getName(), 'description' => $role->getDescription()]], 201);
        }

        $roles = $this->entityManager->getRepository(Role::class)->findBy([], ['id' => 'ASC']);
        $data = array_map(static fn (Role $role) => ['id' => $role->getId(), 'name' => $role->getName(), 'description' => $role->getDescription()], $roles);
        return new JsonResponse(['data' => $data]);
    }

    #[Route('/users/{id}/roles', name: 'api_v1_admin_set_user_roles', methods: ['PUT'])]
    public function setUserRoles(int $id, Request $request): JsonResponse
    {
        $user = $this->entityManager->find(User::class, $id);
        if (!$user) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'User not found.']], 404);
        }
        $data = json_decode((string) $request->getContent(), true);
        $names = $data['roles'] ?? null;
        if (!is_array($names)) {
            return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'roles must be an array of ROLE_* names.']], 422);
        }
        $names = array_values(array_unique(array_map(static fn ($name) => is_string($name) ? strtoupper(trim($name)) : '', $names)));
        $names = array_filter($names, static fn ($name) => $name !== '' && $name !== 'ROLE_USER');
        $user->clearAssignedRoles();
        foreach ($names as $name) {
            $role = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => $name]);
            if (!$role) {
                return new JsonResponse(['error' => ['code' => 'ROLE_NOT_FOUND', 'message' => 'Unknown role: ' . $name]], 404);
            }
            $user->addAssignedRole($role);
        }
        $this->entityManager->flush();
        $this->auditLogger->log('admin.user_roles_updated', $this->getCurrentUser(), 'User:' . $id);
        return new JsonResponse(['data' => $user->toArray()]);
    }

    #[Route('/settings/{key}', name: 'api_v1_admin_setting', methods: ['GET', 'PUT'])]
    public function setting(string $key, Request $request): JsonResponse
    {
        $repository = $this->entityManager->getRepository(Setting::class);
        $key = strtolower(trim($key));
        $setting = $repository->find($key);
        if ($request->isMethod('GET')) {
            if (!$setting) {
                return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Setting not found.']], 404);
            }
            return new JsonResponse(['data' => ['key' => $setting->getKey(), 'value' => $setting->getValue()]]);
        }
        $data = json_decode((string) $request->getContent(), true);
        if (!is_string($data['value'] ?? null)) {
            return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'value must be a string.']], 422);
        }
        if (!$setting) {
            $setting = (new Setting())->setKey($key);
            $this->entityManager->persist($setting);
        }
        $setting->setValue($data['value']);
        $this->entityManager->flush();
        $this->auditLogger->log('admin.setting_updated', $this->getCurrentUser(), 'Setting:' . $key);
        return new JsonResponse(['data' => ['key' => $setting->getKey(), 'value' => $setting->getValue()]]);
    }

    #[Route('/audit', name: 'api_v1_admin_audit', methods: ['GET'])]
    public function audit(Request $request): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $query = $this->entityManager->getRepository(AuditLog::class)->createQueryBuilder('l')
            ->orderBy('l.createdAt', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery();
        $paginator = new Paginator($query);
        $items = array_map(static fn (AuditLog $entry) => $entry->toArray(), iterator_to_array($paginator));
        return new JsonResponse(['data' => $items, 'meta' => ['page' => $page, 'limit' => $limit, 'total' => count($paginator)]]);
    }

    private function getCurrentUser(): ?User
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        return $user instanceof User ? $user : null;
    }
}
