<?php

declare(strict_types=1);

namespace App\Integration;

use App\Entity\BridgeOperation;
use App\Entity\GameServer;
use Doctrine\ORM\EntityManagerInterface;

final class GameBridgeManager
{
    private array $adapters;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->adapters = [
            'cs16' => new CounterStrike16Adapter(),
            'css' => new CounterStrikeSourceAdapter(),
            'tf2' => new TeamFortress2Adapter(),
            'l4d2' => new Left4Dead2Adapter(),
            'cs2' => new CounterStrike2Adapter(),
        ];
        $this->entityManager = $entityManager;
    }

    private EntityManagerInterface $entityManager;

    public function getAdapter(string $game): ?GameBridgeInterface
    {
        return $this->adapters[strtolower($game)] ?? null;
    }

    public function getAdapters(): array
    {
        return array_map(static fn (GameBridgeInterface $adapter) => [
            'game' => $adapter->getGameKey(),
            'capabilities' => $adapter->getCapabilities(),
        ], array_values($this->adapters));
    }

    public function queryServer(GameServer $server): array
    {
        $operation = (new BridgeOperation())
            ->setOperation('get_server_status')
            ->setServerId($server->getId())
            ->setPayload(['game' => $server->getGame(), 'address' => $server->getAddress(), 'port' => $server->getPort()]);
        $operation->incrementAttempt();
        $this->entityManager->persist($operation);

        $adapter = $this->getAdapter($server->getGame());
        if (!$adapter) {
            $operation->setStatus('failed')->setLastError('Unsupported game adapter.');
            $this->entityManager->flush();
            throw new \InvalidArgumentException('Unsupported game adapter: ' . $server->getGame());
        }

        try {
            $result = $adapter->getServerStatus($server->getAddress(), $server->getPort());
            $server->setStatus('online')
                ->setMap(is_string($result['map'] ?? null) ? $result['map'] : null)
                ->setPlayerCount(is_int($result['playerCount'] ?? null) ? $result['playerCount'] : null)
                ->setMaxPlayers(is_int($result['maxPlayers'] ?? null) ? $result['maxPlayers'] : null)
                ->setLastQueryAt(new \DateTimeImmutable())
                ->setLastSuccessAt(new \DateTimeImmutable())
                ->setAdapterCapabilities($adapter->getCapabilities());
            $operation->setStatus('completed')->setPayload($result);
            $this->entityManager->flush();
            return $result;
        } catch (\Throwable $error) {
            $server->setStatus('offline')->setLastQueryAt(new \DateTimeImmutable());
            $operation->setStatus('failed')->setLastError($error->getMessage());
            $this->entityManager->flush();
            throw $error;
        }
    }
}
