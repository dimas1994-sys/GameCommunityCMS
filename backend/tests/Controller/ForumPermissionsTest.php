<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Setting;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ForumPermissionsTest extends WebTestCase
{
    public function testCategoriesPermissionsAndNotificationPrivacy(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $admin = (new User())->setEmail("forum-permission-admin-$suffix@example.test")->setDisplayName('Admin')->setPassword('unused')->setRoles(['ROLE_ADMIN']);
        $author = (new User())->setEmail("forum-permission-author-$suffix@example.test")->setDisplayName('Author')->setPassword('unused');
        $reader = (new User())->setEmail("forum-permission-reader-$suffix@example.test")->setDisplayName('Reader')->setPassword('unused');
        foreach ([$admin, $author, $reader] as $user) $em->persist($user);
        $setting = $em->find(Setting::class, 'forum.enabled') ?? (new Setting())->setKey('forum.enabled');
        $em->persist($setting->setValue('1'));
        $em->flush();

        $client->loginUser($admin);
        $adminToken = $this->token($client);
        $this->write($client, 'POST', '/api/v1/admin/forum/categories', ['name' => 'Private category'], 'invalid');
        self::assertResponseStatusCodeSame(403);
        $this->write($client, 'POST', '/api/v1/admin/forum/categories', ['name' => 'Private category'], $adminToken);
        self::assertResponseStatusCodeSame(201);
        $categoryId = $this->response($client)['data']['id'];
        $this->write($client, 'PATCH', "/api/v1/admin/forum/categories/$categoryId", ['name' => 'Renamed category'], $adminToken);
        self::assertResponseIsSuccessful();
        $this->write($client, 'POST', '/api/v1/admin/forum/sections', ['name' => 'Section', 'description' => 'Description'], $adminToken);
        $sectionId = $this->response($client)['data']['id'];
        $client->request('GET', '/api/v1/public/forum');
        $section = $this->section($this->response($client)['data']['sections'], $sectionId);
        self::assertSame('public', $section['readAccess']);
        self::assertSame('members', $section['writeAccess']);
        self::assertNull($section['categoryId']);
        self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control'));

        $client->loginUser($author);
        $authorToken = $this->token($client);
        $this->write($client, 'POST', "/api/v1/forum/sections/$sectionId/topics", ['title' => 'Private topic', 'body' => 'Message'], $authorToken);
        self::assertResponseStatusCodeSame(201);
        $topicId = $this->response($client)['data']['id'];
        $client->loginUser($reader);
        $readerToken = $this->token($client);
        $this->write($client, 'POST', "/api/v1/forum/topics/$topicId/posts", ['body' => 'Reply'], $readerToken);
        self::assertResponseStatusCodeSame(201);
        $client->loginUser($author);
        $authorToken = $this->token($client);
        $client->request('GET', '/api/v1/forum/notifications');
        $notificationId = $this->response($client)['data'][0]['id'];

        $client->loginUser($admin);
        $adminToken = $this->token($client);
        $config = ['name' => 'Section', 'description' => 'Description', 'categoryId' => $categoryId, 'readAccess' => 'administrators', 'writeAccess' => 'members'];
        $this->write($client, 'PATCH', "/api/v1/admin/forum/sections/$sectionId", $config, $adminToken);
        self::assertResponseStatusCodeSame(422);
        $config['writeAccess'] = 'administrators';
        $this->write($client, 'PATCH', "/api/v1/admin/forum/sections/$sectionId", $config, $adminToken);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->response($client)['data']['canWrite']);
        $this->write($client, 'POST', "/api/v1/forum/topics/$topicId/posts", ['body' => 'Admin reply'], $adminToken);
        self::assertResponseStatusCodeSame(201);

        $client->restart();
        $client->request('GET', '/api/v1/public/forum');
        self::assertNotContains($sectionId, array_column($this->response($client)['data']['sections'], 'id'));
        self::assertNotContains($categoryId, array_column($this->response($client)['data']['categories'], 'id'));
        $client->request('GET', "/api/v1/public/forum/sections/$sectionId/topics");
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertResponseStatusCodeSame(404);
        $client->loginUser($author);
        $authorToken = $this->token($client);
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/api/v1/forum/notifications');
        self::assertCount(0, $this->response($client)['data']);
        $this->write($client, 'POST', "/api/v1/forum/notifications/$notificationId/read", [], $authorToken);
        self::assertResponseStatusCodeSame(404);
        $this->write($client, 'POST', "/api/v1/forum/topics/$topicId/posts", ['body' => 'No access'], $authorToken);
        self::assertResponseStatusCodeSame(404);
        $this->write($client, 'PATCH', "/api/v1/admin/forum/sections/$sectionId", $config, $authorToken);
        self::assertResponseStatusCodeSame(403);

        $client->loginUser($admin);
        $adminToken = $this->token($client);
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertResponseIsSuccessful();
        $config['readAccess'] = 'members';
        $this->write($client, 'PATCH', "/api/v1/admin/forum/sections/$sectionId", $config, $adminToken);
        self::assertResponseIsSuccessful();
        $client->restart();
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertResponseStatusCodeSame(404);
        $client->loginUser($author);
        $authorToken = $this->token($client);
        $client->request('GET', '/api/v1/public/forum');
        $section = $this->section($this->response($client)['data']['sections'], $sectionId);
        self::assertFalse($section['canWrite']);
        self::assertSame($categoryId, $section['categoryId']);
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertResponseIsSuccessful();
        $client->request('GET', '/api/v1/forum/notifications');
        self::assertContains($notificationId, array_column($this->response($client)['data'], 'id'));
        $this->write($client, 'POST', "/api/v1/forum/topics/$topicId/posts", ['body' => 'No posting'], $authorToken);
        self::assertResponseStatusCodeSame(403);
        $this->write($client, 'POST', "/api/v1/forum/sections/$sectionId/topics", ['title' => 'No', 'body' => 'No'], $authorToken);
        self::assertResponseStatusCodeSame(403);

        $client->loginUser($admin);
        $adminToken = $this->token($client);
        $config['readAccess'] = 'public';
        $this->write($client, 'PATCH', "/api/v1/admin/forum/sections/$sectionId", $config, $adminToken);
        $this->write($client, 'DELETE', "/api/v1/admin/forum/categories/$categoryId", null, $adminToken);
        self::assertResponseIsSuccessful();
        $client->restart();
        $client->request('GET', '/api/v1/public/forum');
        $section = $this->section($this->response($client)['data']['sections'], $sectionId);
        self::assertNull($section['categoryId']);
        self::assertSame('administrators', $section['writeAccess']);
        self::assertFalse($section['canWrite']);
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertResponseIsSuccessful();
        $client->loginUser($admin);
        $adminToken = $this->token($client);
        $config['categoryId'] = null;
        $config['writeAccess'] = 'members';
        $this->write($client, 'PATCH', "/api/v1/admin/forum/sections/$sectionId", $config, $adminToken);
        self::assertResponseIsSuccessful();
        $client->loginUser($author);
        $authorToken = $this->token($client);
        $this->write($client, 'POST', "/api/v1/forum/topics/$topicId/posts", ['body' => 'Posting restored'], $authorToken);
        self::assertResponseStatusCodeSame(201);
    }

    private function section(array $sections, int $id): array
    {
        foreach ($sections as $section) {
            if ($section['id'] === $id) return $section;
        }
        self::fail('Section not found in response.');
    }

    private function token(KernelBrowser $client): string
    {
        $client->request('GET', '/api/v1/forum/token');
        self::assertResponseIsSuccessful();
        return $this->response($client)['data']['token'];
    }

    private function write(KernelBrowser $client, string $method, string $url, ?array $data, string $token): void
    {
        $client->request($method, $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_FORUM_CSRF' => $token], content: $data === null ? '' : json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function response(KernelBrowser $client): array
    {
        return json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
