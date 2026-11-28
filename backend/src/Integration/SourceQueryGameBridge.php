<?php

declare(strict_types=1);

namespace App\Integration;

use App\Entity\GameServer;

abstract class SourceQueryGameBridge implements GameBridgeInterface
{
    public function getPlayers(string $address, int $port): array
    {
        return ['supported' => false, 'players' => [], 'reason' => 'Player enumeration requires a dedicated SourceMod or HTTP bridge.'];
    }

    public function getPlayerInformation(string $address, int $port, string $playerId): array
    {
        return ['supported' => false, 'reason' => 'Player identity details require a dedicated HTTP bridge.'];
    }

    public function deliverPrivilege(string $address, int $port, string $playerId, array $payload): array
    {
        return $this->unsupportedOperation('privilege delivery');
    }

    public function revokePrivilege(string $address, int $port, string $playerId, array $payload): array
    {
        return $this->unsupportedOperation('privilege revocation');
    }

    public function issueBan(string $address, int $port, string $playerId, array $payload): array
    {
        return $this->unsupportedOperation('ban synchronization');
    }

    public function removeBan(string $address, int $port, string $playerId): array
    {
        return $this->unsupportedOperation('ban removal');
    }

    public function issueMute(string $address, int $port, string $playerId, array $payload): array
    {
        return $this->unsupportedOperation('mute synchronization');
    }

    public function removeMute(string $address, int $port, string $playerId): array
    {
        return $this->unsupportedOperation('mute removal');
    }

    public function getServerStatus(string $address, int $port): array
    {
        $socket = @fsockopen('udp://' . $address, $port, $errorCode, $errorMessage, 2);
        if (!$socket) {
            throw new \RuntimeException("Server query failed: {$errorMessage} ({$errorCode})");
        }
        stream_set_timeout($socket, 2);
        fwrite($socket, "\xFF\xFF\xFF\xFFTSource Engine Query\x00");
        $response = fread($socket, 1400);
        fclose($socket);
        if (!is_string($response) || $response === '' || strlen($response) < 5) {
            throw new \RuntimeException('Server returned an empty or invalid A2S_INFO response.');
        }

        $offset = 5;
        $name = $this->readNullString($response, $offset);
        $map = $this->readNullString($response, $offset);
        $folder = $this->readNullString($response, $offset);
        $game = $this->readNullString($response, $offset);
        if (strlen($response) < $offset + 8) {
            throw new \RuntimeException('Server returned incomplete A2S_INFO data.');
        }
        $offset += 2;
        $players = ord($response[$offset++]);
        $maxPlayers = ord($response[$offset++]);

        return [
            'supported' => true,
            'status' => 'online',
            'name' => $name,
            'map' => $map,
            'folder' => $folder,
            'gameName' => $game,
            'playerCount' => $players,
            'maxPlayers' => $maxPlayers,
        ];
    }

    private function readNullString(string $response, int &$offset): string
    {
        $end = strpos($response, "\0", $offset);
        if ($end === false) {
            $end = strlen($response);
        }
        $value = substr($response, $offset, $end - $offset);
        $offset = min(strlen($response), $end + 1);
        return $value;
    }

    private function unsupportedOperation(string $operation): array
    {
        return ['supported' => false, 'reason' => ucfirst($operation) . ' requires a dedicated HTTP or SourceMod bridge for this adapter.'];
    }
}
