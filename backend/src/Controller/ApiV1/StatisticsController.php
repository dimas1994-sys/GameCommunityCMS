<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\GameServer;
use App\Entity\PlayerStatistic;
use App\Entity\User;
use App\Integration\SteamIdentifier;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class StatisticsController
{
    public function __construct(
        private EntityManagerInterface $em,
        private Security $security,
        private CsrfTokenManagerInterface $csrf,
        private AuditLogger $audit,
    ) {}

    #[Route('/api/v1/public/statistics/servers', methods: ['GET'])]
    public function servers(): JsonResponse
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT DISTINCT s.id, s.name FROM cms_game_servers s JOIN cms_player_statistics p ON p.server_id = s.id ORDER BY s.name, s.id'
        );
        return new JsonResponse(['data' => array_map(static fn (array $row) => ['id' => (int) $row['id'], 'name' => $row['name']], $rows)]);
    }

    #[Route('/api/v1/public/statistics/servers/{id}/leaderboard', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function leaderboard(int $id, Request $request): JsonResponse
    {
        if (!$this->em->find(GameServer::class, $id)) return $this->error('Server not found.', 404);
        $metric = $request->query->get('metric', 'kills');
        $column = match ($metric) {
            'kills' => 'kills',
            'playtime' => 'playtime_seconds',
            'deaths' => 'deaths',
            default => null,
        };
        if ($column === null) return $this->error('Invalid leaderboard metric.', 422);
        $page = $this->page($request);
        $offset = ($page - 1) * 50;
        $rows = $this->em->getConnection()->fetchAllAssociative(
            "SELECT * FROM (
                SELECT DISTINCT ON (player_id) id, player_id, player_name, playtime_seconds, kills, deaths, source, observed_at
                FROM cms_player_statistics WHERE server_id = ? ORDER BY player_id, observed_at DESC, id DESC
            ) latest WHERE $column IS NOT NULL ORDER BY $column DESC, player_id ASC LIMIT 51 OFFSET $offset",
            [$id],
        );
        $data = [];
        foreach (array_slice($rows, 0, 50) as $index => $row) {
            $data[] = [
                'position' => $offset + $index + 1,
                'playerId' => $row['player_id'],
                'playerName' => $row['player_name'],
                'playtimeSeconds' => $row['playtime_seconds'] === null ? null : (int) $row['playtime_seconds'],
                'kills' => $row['kills'] === null ? null : (int) $row['kills'],
                'deaths' => $row['deaths'] === null ? null : (int) $row['deaths'],
                'source' => $row['source'],
                'observedAt' => str_replace(' ', 'T', $row['observed_at']) . 'Z',
            ];
        }
        return new JsonResponse(['data' => $data, 'meta' => ['page' => $page, 'hasMore' => count($rows) > 50]]);
    }

    #[Route('/api/v1/public/statistics/servers/{id}/history', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function history(int $id, Request $request): JsonResponse
    {
        $server = $this->em->find(GameServer::class, $id);
        if (!$server) return $this->error('Server not found.', 404);
        $playerId = $request->query->get('playerId', '');
        if (!is_string($playerId) || !SteamIdentifier::isValid($playerId)) return $this->error('Invalid Steam ID.', 422);
        $page = $this->page($request);
        $items = $this->em->getRepository(PlayerStatistic::class)->findBy(
            ['server' => $server, 'playerId' => $playerId], ['observedAt' => 'DESC', 'id' => 'DESC'], 51, ($page - 1) * 50
        );
        $data = array_map(static function (PlayerStatistic $item): array {
            $row = $item->toArray();
            unset($row['createdBy'], $row['createdAt']);
            return $row;
        }, array_slice($items, 0, 50));
        return new JsonResponse(['data' => $data, 'meta' => ['page' => $page, 'hasMore' => count($items) > 50]]);
    }

    #[Route('/api/v1/admin/statistics/token', methods: ['GET'])]
    public function token(): JsonResponse
    {
        if (!$this->admin()) return $this->error('An active administrator account is required.', 403);
        $response = new JsonResponse(['data' => ['token' => $this->csrf->getToken('statistics')->getValue()]]);
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }

    #[Route('/api/v1/admin/statistics/records', methods: ['GET'])]
    public function records(Request $request): JsonResponse
    {
        if (!$this->admin()) return $this->error('An active administrator account is required.', 403);
        $page = $this->page($request);
        $items = $this->em->getRepository(PlayerStatistic::class)->findBy([], ['id' => 'DESC'], 51, ($page - 1) * 50);
        return new JsonResponse(['data' => array_map(static fn (PlayerStatistic $item) => $item->toArray(), array_slice($items, 0, 50)), 'meta' => ['page' => $page, 'hasMore' => count($items) > 50]]);
    }

    #[Route('/api/v1/admin/statistics/records', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->admin();
        if (!$user) return $this->error('An active administrator account is required.', 403);
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) return $this->error('A JSON object is required.', 422);
        $serverId = $data['serverId'] ?? null;
        $playerId = $data['playerId'] ?? null;
        $name = $data['playerName'] ?? null;
        $source = $data['source'] ?? null;
        if (!is_int($serverId) || $serverId < 1 || !is_string($playerId) || !SteamIdentifier::isValid($playerId)
            || ($name !== null && (!is_string($name) || mb_strlen(trim($name)) > 120))
            || !is_string($source) || trim($source) === '' || mb_strlen(trim($source)) > 150) {
            return $this->error('A server, Steam ID and source are required; check field lengths.', 422);
        }
        $server = $this->em->find(GameServer::class, $serverId);
        if (!$server) return $this->error('Server not found.', 422);
        foreach (['playtimeSeconds', 'kills', 'deaths'] as $field) {
            if (!array_key_exists($field, $data) || ($data[$field] !== null && (!is_int($data[$field]) || $data[$field] < 0 || $data[$field] > 2147483647))) {
                return $this->error('Statistics must be non-negative integers or null.', 422);
            }
        }
        if ($data['playtimeSeconds'] === null && $data['kills'] === null && $data['deaths'] === null) {
            return $this->error('At least one statistic is required.', 422);
        }
        $value = $data['observedAt'] ?? null;
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:(?:0\d|1[0-3]):[0-5]\d|14:00))$/D', $value)) {
            return $this->error('Observation time must be an RFC 3339 timestamp with timezone.', 422);
        }
        $observedAt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if (!$observedAt || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))
            || $observedAt > new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
            return $this->error('Observation time must be valid and not in the future.', 422);
        }
        $item = new PlayerStatistic($server, $playerId, $name === null || trim($name) === '' ? null : trim($name), $data['playtimeSeconds'], $data['kills'], $data['deaths'], trim($source), $observedAt->setTimezone(new \DateTimeZone('UTC')), $user);
        $this->em->wrapInTransaction(function () use ($item, $user): void {
            $this->em->persist($item);
            $this->em->flush();
            $this->audit->log('statistics.record_created', $user, 'PlayerStatistic', ['id' => $item->getId()]);
        });
        return new JsonResponse(['data' => $item->toArray()], 201);
    }

    #[Route('/api/v1/admin/statistics/records/{id}', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, Request $request): JsonResponse
    {
        $user = $this->admin();
        if (!$user) return $this->error('An active administrator account is required.', 403);
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $item = $this->em->find(PlayerStatistic::class, $id);
        if (!$item) return $this->error('Record not found.', 404);
        $this->em->wrapInTransaction(function () use ($item, $user, $id): void {
            $this->em->remove($item);
            $this->audit->log('statistics.record_deleted', $user, 'PlayerStatistic', ['id' => $id]);
        });
        return new JsonResponse(['data' => ['deleted' => true]]);
    }

    private function admin(): ?User
    {
        $user = $this->security->getUser();
        return $user instanceof User && $user->isActive() && $this->security->isGranted('ROLE_ADMIN') ? $user : null;
    }

    private function validToken(Request $request): bool
    {
        return $this->csrf->isTokenValid(new CsrfToken('statistics', $request->headers->get('X-CSRF-Token', '')));
    }

    private function page(Request $request): int
    {
        return min(100000, max(1, $request->query->getInt('page', 1)));
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => ['message' => $message]], $status);
    }
}
