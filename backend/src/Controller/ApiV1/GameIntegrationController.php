<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\BridgeOperation;
use App\Entity\GameServer;
use App\Integration\GameBridgeManager;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/integrations')]
#[IsGranted('ROLE_ADMIN')]
final class GameIntegrationController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GameBridgeManager $bridgeManager,
        private AuditLogger $auditLogger,
    ) {}

    #[Route('/adapters', name: 'api_v1_integration_adapters', methods: ['GET'])]
    public function adapters(): JsonResponse
    {
        return new JsonResponse(['data' => $this->bridgeManager->getAdapters()]);
    }

    #[Route('/servers', name: 'api_v1_integration_servers', methods: ['GET', 'POST'])]
    public function servers(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            $data = json_decode((string) $request->getContent(), true);
            $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
            $game = is_string($data['game'] ?? null) ? strtolower(trim($data['game'])) : '';
            $address = is_string($data['address'] ?? null) ? trim($data['address']) : '';
            $port = is_int($data['port'] ?? null) ? $data['port'] : 0;
            if ($name === '' || !$this->bridgeManager->getAdapter($game) || $address === '' || $port < 1 || $port > 65535) {
                return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Name, supported game, address, and valid port are required.']], 422);
            }
            $server = (new GameServer())
                ->setName($name)
                ->setGame($game)
                ->setAddress($address)
                ->setPort($port)
                ->setAdapterCapabilities($this->bridgeManager->getAdapter($game)->getCapabilities());
            $this->entityManager->persist($server);
            $this->entityManager->flush();
            $this->auditLogger->log('integration.server_created', null, 'Server:' . $server->getId());
            return new JsonResponse(['data' => $server->toArray()], 201);
        }
        $servers = $this->entityManager->getRepository(GameServer::class)->findBy([], ['id' => 'DESC']);
        return new JsonResponse(['data' => array_map(static fn (GameServer $server) => $server->toArray(), $servers)]);
    }

    #[Route('/servers/{id}', name: 'api_v1_integration_server', methods: ['DELETE'])]
    public function removeServer(int $id): JsonResponse
    {
        $server = $this->entityManager->find(GameServer::class, $id);
        if (!$server) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Server not found.']], 404);
        }
        $this->entityManager->remove($server);
        $this->entityManager->flush();
        $this->auditLogger->log('integration.server_removed', null, 'Server:' . $id);
        return new JsonResponse(['data' => ['removed' => true]]);
    }

    #[Route('/servers/{id}/query', name: 'api_v1_integration_server_query', methods: ['POST'])]
    public function queryServer(int $id): JsonResponse
    {
        $server = $this->entityManager->find(GameServer::class, $id);
        if (!$server) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Server not found.']], 404);
        }
        try {
            $result = $this->bridgeManager->queryServer($server);
            $this->auditLogger->log('integration.server_queried', null, 'Server:' . $id);
            return new JsonResponse(['data' => $server->toArray(), 'meta' => $result]);
        } catch (\Throwable $error) {
            return new JsonResponse(['error' => ['code' => 'SERVER_QUERY_FAILED', 'message' => $error->getMessage()]], 502);
        }
    }

    #[Route('/operations', name: 'api_v1_integration_operations', methods: ['GET'])]
    public function operations(): JsonResponse
    {
        $operations = $this->entityManager->getRepository(BridgeOperation::class)->findBy([], ['createdAt' => 'DESC'], 100);
        return new JsonResponse(['data' => array_map(static fn (BridgeOperation $operation) => $operation->toArray(), $operations)]);
    }
}
