<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\GameServer;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ModerationControllerTest extends WebTestCase
{
    public function testRecordsArePrivateValidatedAndAudited(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $admin = (new User())->setEmail("moderation-admin-$suffix@example.test")->setDisplayName('Admin')->setPassword('unused')->setRoles(['ROLE_ADMIN']);
        $user = (new User())->setEmail("moderation-user-$suffix@example.test")->setDisplayName('User')->setPassword('unused');
        $server = (new GameServer())->setName('Test server')->setGame('cs2')->setAddress('127.0.0.1');
        foreach ([$admin, $user, $server] as $entity) $em->persist($entity);
        $em->flush();
        $serverId = $server->getId();
        $adminId = $admin->getId();
        $steamId = '7656119' . random_int(1000000000, 9999999999);
        $playerName = 'Player_100%-' . $suffix;
        $payload = ['type' => 'ban', 'playerId' => $steamId, 'playerName' => $playerName, 'reason' => 'Reason', 'serverId' => $serverId, 'expiresAt' => null];

        $client->request('GET', '/api/v1/admin/moderation/records');
        self::assertResponseStatusCodeSame(401);
        $client->loginUser($user);
        $client->request('GET', '/api/v1/admin/moderation/token');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/api/v1/admin/moderation/records');
        self::assertResponseStatusCodeSame(403);

        $client->loginUser($admin);
        $client->request('GET', '/api/v1/admin/moderation/token');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control'));
        $token = $this->response($client)['data']['token'];
        $this->post($client, '/api/v1/admin/moderation/records', $payload, 'wrong');
        self::assertResponseStatusCodeSame(403);
        $this->post($client, '/api/v1/admin/moderation/records', array_diff_key($payload, ['expiresAt' => true]), $token);
        self::assertResponseStatusCodeSame(422);
        foreach ([
            ['playerId' => 'not-a-steamid'],
            ['type' => 'kick'],
            ['reason' => ' '],
            ['serverId' => -1],
            ['expiresAt' => '2025-02-29T12:00:00Z'],
            ['expiresAt' => '2030-01-01T12:00:00+99:00'],
            ['expiresAt' => '2000-01-01T00:00:00Z'],
        ] as $invalid) {
            $this->post($client, '/api/v1/admin/moderation/records', array_replace($payload, $invalid), $token);
            self::assertResponseStatusCodeSame(422);
        }

        $this->post($client, '/api/v1/admin/moderation/records', $payload, $token);
        self::assertResponseStatusCodeSame(201);
        $record = $this->response($client)['data'];
        $id = $record['id'];
        self::assertSame('recorded', $record['status']);
        self::assertNull($record['expiresAt']);
        self::assertSame('Test server', $record['server']['name']);
        self::assertSame($adminId, $record['createdBy']['id']);

        $expiration = (new \DateTimeImmutable('+1 day', new \DateTimeZone('+06:00')))->setTime(12, 0)->format(DATE_ATOM);
        $this->post($client, '/api/v1/admin/moderation/records', array_replace($payload, ['type' => 'mute', 'playerId' => 'STEAM_0:1:123', 'expiresAt' => $expiration, 'serverId' => null]), $token);
        self::assertResponseStatusCodeSame(201);
        $muteId = $this->response($client)['data']['id'];
        $expectedExpiration = (new \DateTimeImmutable($expiration))->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM);
        self::assertSame($expectedExpiration, $this->response($client)['data']['expiresAt']);

        $timezone = date_default_timezone_get();
        try {
            date_default_timezone_set('Asia/Bangkok');
            $client->request('GET', '/api/v1/admin/moderation/records?q=' . urlencode($playerName));
            self::assertSame($expectedExpiration, $this->response($client)['data'][0]['expiresAt']);
            self::assertSame('recorded', $this->response($client)['data'][0]['status']);
        } finally {
            date_default_timezone_set($timezone);
        }

        $client->request('GET', '/api/v1/admin/moderation/records?q=' . urlencode($steamId));
        self::assertCount(1, $this->response($client)['data']);
        $client->request('GET', '/api/v1/admin/moderation/records?q=' . urlencode($playerName));
        self::assertCount(2, $this->response($client)['data']);
        $client->request('GET', '/api/v1/admin/moderation/records?q=' . urlencode('Player_101%-' . $suffix));
        self::assertCount(0, $this->response($client)['data']);
        $this->post($client, "/api/v1/admin/moderation/records/$id/revoke", ['reason' => ''], $token);
        self::assertResponseStatusCodeSame(422);
        $this->post($client, "/api/v1/admin/moderation/records/$id/revoke", ['reason' => 'Appeal accepted'], $token);
        self::assertResponseIsSuccessful();
        self::assertSame('revoked', $this->response($client)['data']['status']);
        self::assertSame('Appeal accepted', $this->response($client)['data']['revocationReason']);
        self::assertSame($adminId, $this->response($client)['data']['revokedBy']['id']);
        $this->post($client, "/api/v1/admin/moderation/records/$id/revoke", ['reason' => 'Again'], $token);
        self::assertResponseStatusCodeSame(409);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement("UPDATE cms_moderation_records SET expires_at = '2000-01-01 00:00:00' WHERE id = ?", [$muteId]);
        $this->post($client, "/api/v1/admin/moderation/records/$muteId/revoke", ['reason' => 'Too late'], $token);
        self::assertResponseStatusCodeSame(409);
        $client->request('GET', '/api/v1/admin/moderation/records?q=' . urlencode('STEAM_0:1:123'));
        self::assertSame('expired', $this->response($client)['data'][0]['status']);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->remove($em->find(GameServer::class, $serverId));
        $em->flush();
        $client->request('GET', '/api/v1/admin/moderation/records?q=' . urlencode($steamId));
        self::assertSame(['id' => null, 'name' => 'Test server'], $this->response($client)['data'][0]['server']);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(3, (int) $em->getConnection()->fetchOne("SELECT COUNT(*) FROM cms_audit_logs WHERE actor_id = ? AND action IN ('moderation.record_created', 'moderation.record_revoked')", [$adminId]));
    }

    private function post(KernelBrowser $client, string $url, array $data, string $token): void
    {
        $client->request('POST', $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token], content: json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function response(KernelBrowser $client): array
    {
        return json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
