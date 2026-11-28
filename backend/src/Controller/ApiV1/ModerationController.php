<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\GameServer;
use App\Entity\ModerationRecord;
use App\Entity\User;
use App\Integration\SteamIdentifier;
use App\Service\AuditLogger;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[Route('/api/v1/admin/moderation')]
final class ModerationController
{
    public function __construct(
        private EntityManagerInterface $em,
        private Security $security,
        private CsrfTokenManagerInterface $csrf,
        private AuditLogger $audit,
    ) {}

    #[Route('/token', methods: ['GET'])]
    public function token(): JsonResponse
    {
        if (!$this->user()) return $this->error('An active administrator account is required.', 403);
        $response = new JsonResponse(['data' => ['token' => $this->csrf->getToken('moderation')->getValue()]]);
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }

    #[Route('/records', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        if (!$this->user()) return $this->error('An active administrator account is required.', 403);
        $search = $request->query->get('q', '');
        if (!is_string($search) || mb_strlen(trim($search)) > 120) return $this->error('Invalid search.', 422);
        $page = min(100000, max(1, $request->query->getInt('page', 1)));
        $query = $this->em->getRepository(ModerationRecord::class)->createQueryBuilder('m')
            ->orderBy('m.id', 'DESC')->setFirstResult(($page - 1) * 50)->setMaxResults(51);
        $search = trim($search);
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search));
            $query->where('LOWER(m.playerId) LIKE :search OR LOWER(m.playerName) LIKE :search')->setParameter('search', '%' . $escaped . '%');
        }
        $items = $query->getQuery()->getResult();
        return new JsonResponse(['data' => array_map(static fn (ModerationRecord $record) => $record->toArray(), array_slice($items, 0, 50)), 'meta' => ['page' => $page, 'hasMore' => count($items) > 50]]);
    }

    #[Route('/records', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->user();
        if (!$user) return $this->error('An active administrator account is required.', 403);
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || !array_key_exists('expiresAt', $data)) return $this->error('A JSON object with an explicit expiration is required.', 422);
        $type = $data['type'] ?? null;
        $playerId = $data['playerId'] ?? null;
        $name = $data['playerName'] ?? null;
        $reason = $data['reason'] ?? null;
        if (!in_array($type, ['ban', 'mute'], true)
            || !is_string($playerId)
            || !SteamIdentifier::isValid($playerId)
            || ($name !== null && (!is_string($name) || mb_strlen(trim($name)) > 120))
            || !is_string($reason) || trim($reason) === '' || mb_strlen(trim($reason)) > 500) {
            return $this->error('Invalid type, Steam ID, player name, or reason.', 422);
        }
        $serverId = $data['serverId'] ?? null;
        if ($serverId !== null && (!is_int($serverId) || $serverId < 1)) return $this->error('Invalid server ID.', 422);
        $server = $serverId === null ? null : $this->em->find(GameServer::class, $serverId);
        if ($serverId !== null && !$server) return $this->error('Server not found.', 422);

        $expiresAt = null;
        if (($data['expiresAt'] ?? null) !== null) {
            $value = $data['expiresAt'];
            if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:(?:0\d|1[0-3]):[0-5]\d|14:00))$/D', $value)) {
                return $this->error('Expiration must be an RFC 3339 timestamp with timezone.', 422);
            }
            $expiresAt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if (!$expiresAt || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))
                || $expiresAt <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
                return $this->error('Expiration must be a valid future timestamp.', 422);
            }
            $expiresAt = $expiresAt->setTimezone(new \DateTimeZone('UTC'));
        }

        $record = new ModerationRecord($type, $playerId, $name === null || trim($name) === '' ? null : trim($name), trim($reason), $server, $user, $expiresAt);
        $this->em->wrapInTransaction(function () use ($record, $user): void {
            $this->em->persist($record);
            $this->em->flush();
            $this->audit->log('moderation.record_created', $user, 'ModerationRecord', ['id' => $record->getId()]);
        });
        return new JsonResponse(['data' => $record->toArray()], 201);
    }

    #[Route('/records/{id}/revoke', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function revoke(int $id, Request $request): JsonResponse
    {
        $user = $this->user();
        if (!$user) return $this->error('An active administrator account is required.', 403);
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $data = json_decode($request->getContent(), true);
        $reason = is_array($data) ? ($data['reason'] ?? null) : null;
        if (!is_string($reason) || trim($reason) === '' || mb_strlen(trim($reason)) > 500) return $this->error('A revocation reason is required.', 422);
        if (!$this->em->find(ModerationRecord::class, $id)) return $this->error('Record not found.', 404);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $updated = $this->em->wrapInTransaction(function () use ($id, $user, $reason, $now): int {
            $count = $this->em->getConnection()->executeStatement(
                'UPDATE cms_moderation_records SET revoked_at = ?, revoked_by_id = ?, revoked_by_name = ?, revocation_reason = ? WHERE id = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > ?)',
                [$now, $user->getId(), $user->getDisplayName(), trim($reason), $id, $now],
                [Types::DATETIME_IMMUTABLE, Types::INTEGER, Types::STRING, Types::STRING, Types::INTEGER, Types::DATETIME_IMMUTABLE],
            );
            if ($count === 1) $this->audit->log('moderation.record_revoked', $user, 'ModerationRecord', ['id' => $id]);
            return $count;
        });
        if ($updated !== 1) return $this->error('Record is already revoked or expired.', 409);
        $record = $this->em->find(ModerationRecord::class, $id);
        $this->em->refresh($record);
        return new JsonResponse(['data' => $record->toArray()]);
    }

    private function user(): ?User
    {
        $user = $this->security->getUser();
        return $user instanceof User && $user->isActive() && $this->security->isGranted('ROLE_ADMIN') ? $user : null;
    }

    private function validToken(Request $request): bool
    {
        return $this->csrf->isTokenValid(new CsrfToken('moderation', $request->headers->get('X-CSRF-Token', '')));
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => ['message' => $message]], $status);
    }
}
