<?php

declare(strict_types=1);

namespace App\Integration;

interface GameBridgeInterface
{
    public function getGameKey(): string;
    public function getCapabilities(): array;
    public function getServerStatus(string $address, int $port): array;
    public function getPlayers(string $address, int $port): array;
    public function getPlayerInformation(string $address, int $port, string $playerId): array;
    public function deliverPrivilege(string $address, int $port, string $playerId, array $payload): array;
    public function revokePrivilege(string $address, int $port, string $playerId, array $payload): array;
    public function issueBan(string $address, int $port, string $playerId, array $payload): array;
    public function removeBan(string $address, int $port, string $playerId): array;
    public function issueMute(string $address, int $port, string $playerId, array $payload): array;
    public function removeMute(string $address, int $port, string $playerId): array;
}
