<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\GameServer;
use App\Entity\PlayerStatistic;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StatisticsControllerTest extends WebTestCase
{
    public function testManualSnapshotsLeaderboardsAndHistory(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $admin = (new User())->setEmail("stats-admin-$suffix@example.test")->setDisplayName('Admin')->setPassword('unused')->setRoles(['ROLE_ADMIN']);
        $user = (new User())->setEmail("stats-user-$suffix@example.test")->setDisplayName('User')->setPassword('unused');
        $server = (new GameServer())->setName("Stats server $suffix")->setGame('cs2')->setAddress('127.0.0.1');
        $other = (new GameServer())->setName("Other server $suffix")->setGame('cs2')->setAddress('127.0.0.2');
        foreach ([$admin, $user, $server, $other] as $entity) $em->persist($entity);
        $em->flush();
        $serverId = $server->getId();
        $otherId = $other->getId();
        $adminId = $admin->getId();
        $playerA = '7656119' . random_int(1000000000, 9999999999);
        $playerB = 'STEAM_0:1:' . random_int(100000, 999999);
        $playerC = '[U:1:' . random_int(100000, 999999) . ']';
        $payload = ['serverId' => $serverId, 'playerId' => $playerA, 'playerName' => 'Player A', 'playtimeSeconds' => 100, 'kills' => 30, 'deaths' => null, 'source' => 'Manually entered log', 'observedAt' => '2020-01-01T12:00:00+06:00'];

        $client->request('GET', '/api/v1/admin/statistics/records');
        self::assertResponseStatusCodeSame(401);
        $client->loginUser($user);
        $client->request('GET', '/api/v1/admin/statistics/token');
        self::assertResponseStatusCodeSame(403);
        $client->loginUser($admin);
        $client->request('GET', '/api/v1/admin/statistics/token');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control'));
        $token = $this->response($client)['data']['token'];
        $this->write($client, 'POST', '/api/v1/admin/statistics/records', $payload, 'wrong');
        self::assertResponseStatusCodeSame(403);
        foreach ([
            ['serverId' => -1],
            ['playerId' => 'invalid'],
            ['source' => ' '],
            ['kills' => -1],
            ['kills' => 1.5],
            ['kills' => 2147483648],
            ['observedAt' => '2020-02-30T12:00:00Z'],
            ['observedAt' => '2099-01-01T12:00:00Z'],
            ['kills' => null, 'deaths' => null, 'playtimeSeconds' => null],
        ] as $invalid) {
            $this->write($client, 'POST', '/api/v1/admin/statistics/records', array_replace($payload, $invalid), $token);
            self::assertResponseStatusCodeSame(422);
        }
        $this->write($client, 'POST', '/api/v1/admin/statistics/records', array_diff_key($payload, ['kills' => true]), $token);
        self::assertResponseStatusCodeSame(422);

        $this->write($client, 'POST', '/api/v1/admin/statistics/records', $payload, $token);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('2020-01-01T06:00:00+00:00', $this->response($client)['data']['observedAt']);
        $newA = array_replace($payload, ['playtimeSeconds' => 0, 'kills' => null, 'observedAt' => '2021-01-01T00:00:00Z']);
        $this->write($client, 'POST', '/api/v1/admin/statistics/records', $newA, $token);
        self::assertResponseStatusCodeSame(201);
        $this->write($client, 'POST', '/api/v1/admin/statistics/records', array_replace($payload, ['playerId' => $playerB, 'playerName' => 'Player B', 'kills' => 20, 'playtimeSeconds' => 60, 'observedAt' => '2022-01-01T00:00:00Z']), $token);
        self::assertResponseStatusCodeSame(201);
        $this->write($client, 'POST', '/api/v1/admin/statistics/records', array_replace($payload, ['playerId' => $playerC, 'playerName' => null, 'kills' => null, 'playtimeSeconds' => null, 'deaths' => 5]), $token);
        self::assertResponseStatusCodeSame(201);
        $this->write($client, 'POST', '/api/v1/admin/statistics/records', array_replace($payload, ['serverId' => $otherId, 'kills' => 999]), $token);
        self::assertResponseStatusCodeSame(201);

        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/leaderboard?metric=kills");
        $rows = $this->response($client)['data'];
        self::assertCount(1, $rows);
        self::assertSame($playerB, $rows[0]['playerId']);
        self::assertSame(20, $rows[0]['kills']);
        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/leaderboard?metric=playtime");
        $rows = $this->response($client)['data'];
        self::assertSame([$playerB, $playerA], array_column($rows, 'playerId'));
        self::assertSame(0, $rows[1]['playtimeSeconds']);
        self::assertNull($rows[1]['kills']);
        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/leaderboard?metric=deaths");
        self::assertSame($playerC, $this->response($client)['data'][0]['playerId']);
        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/leaderboard?metric=invalid");
        self::assertResponseStatusCodeSame(422);

        $this->write($client, 'POST', '/api/v1/admin/statistics/records', array_replace($newA, ['kills' => 10, 'playtimeSeconds' => null]), $token);
        $latestId = $this->response($client)['data']['id'];
        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/leaderboard?metric=kills");
        self::assertSame([$playerB, $playerA], array_column($this->response($client)['data'], 'playerId'));
        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/history?playerId=" . urlencode($playerA));
        $history = $this->response($client)['data'];
        self::assertCount(3, $history);
        self::assertSame([10, null, 30], array_column($history, 'kills'));
        self::assertArrayNotHasKey('createdBy', $history[0]);
        self::assertSame('Manually entered log', $history[0]['source']);
        $timezone = date_default_timezone_get();
        try {
            date_default_timezone_set('Asia/Bangkok');
            $client->request('GET', "/api/v1/public/statistics/servers/$serverId/history?playerId=" . urlencode($playerA));
            self::assertSame('2021-01-01T00:00:00+00:00', $this->response($client)['data'][0]['observedAt']);
        } finally {
            date_default_timezone_set($timezone);
        }

        $this->write($client, 'DELETE', "/api/v1/admin/statistics/records/$latestId", null, 'wrong');
        self::assertResponseStatusCodeSame(403);
        $this->write($client, 'DELETE', "/api/v1/admin/statistics/records/$latestId", null, $token);
        self::assertResponseIsSuccessful();
        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/leaderboard?metric=kills");
        self::assertSame([$playerB], array_column($this->response($client)['data'], 'playerId'));
        $this->write($client, 'POST', '/api/v1/admin/statistics/records', array_replace($payload, ['playerId' => $playerC, 'playerName' => null, 'kills' => 0, 'playtimeSeconds' => null, 'deaths' => 5]), $token);
        self::assertResponseStatusCodeSame(201);
        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/leaderboard?metric=kills");
        self::assertSame([$playerB, $playerC], array_column($this->response($client)['data'], 'playerId'));
        self::assertSame(0, $this->response($client)['data'][1]['kills']);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $managedServer = $em->find(GameServer::class, $serverId);
        $managedAdmin = $em->find(User::class, $adminId);
        for ($i = 0; $i < 51; ++$i) {
            $em->persist(new PlayerStatistic($managedServer, sprintf('STEAM_1:0:%d', $i), null, null, $i, null, 'Pagination test', new \DateTimeImmutable('2020-01-01T00:00:00Z'), $managedAdmin));
        }
        $em->flush();
        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/leaderboard?metric=kills");
        self::assertCount(50, $this->response($client)['data']);
        self::assertTrue($this->response($client)['meta']['hasMore']);
        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/leaderboard?metric=kills&page=2");
        self::assertSame(51, $this->response($client)['data'][0]['position']);
        self::assertFalse($this->response($client)['meta']['hasMore']);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(8, (int) $em->getConnection()->fetchOne("SELECT COUNT(*) FROM cms_audit_logs WHERE actor_id = ? AND action IN ('statistics.record_created', 'statistics.record_deleted')", [$adminId]));
        $em->remove($em->find(GameServer::class, $serverId));
        $em->flush();
        $client->request('GET', "/api/v1/public/statistics/servers/$serverId/leaderboard");
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/api/v1/admin/statistics/records');
        $deletedServerRows = array_filter($this->response($client)['data'], static fn (array $r): bool => $r['server']['name'] === "Stats server $suffix");
        self::assertNotEmpty($deletedServerRows);
        self::assertNull(array_values($deletedServerRows)[0]['server']['id']);
    }

    private function write(KernelBrowser $client, string $method, string $url, ?array $data, string $token): void
    {
        $client->request($method, $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token], content: $data === null ? '' : json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function response(KernelBrowser $client): array
    {
        return json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
