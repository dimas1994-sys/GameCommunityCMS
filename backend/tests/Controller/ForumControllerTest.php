<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ForumPost;
use App\Entity\ForumTopic;
use App\Entity\Setting;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ForumControllerTest extends WebTestCase
{
    public function testForumLifecycleAndAccessControls(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $admin = (new User())->setEmail("forum-admin-$suffix@example.test")->setDisplayName('Admin')->setPassword('unused')->setRoles(['ROLE_ADMIN']);
        $author = (new User())->setEmail("forum-author-$suffix@example.test")->setDisplayName('Author')->setPassword('unused');
        $reader = (new User())->setEmail("forum-reader-$suffix@example.test")->setDisplayName('Reader')->setPassword('unused');
        foreach ([$admin, $author, $reader] as $user) $em->persist($user);
        $setting = $em->find(Setting::class, 'forum.enabled') ?? (new Setting())->setKey('forum.enabled');
        $em->persist($setting->setValue('0'));
        $em->flush();
        $authorId = $author->getId();

        $client->request('GET', '/api/v1/public/forum');
        self::assertFalse($this->response($client)['data']['enabled']);
        $client->request('GET', '/api/v1/public/forum/sections/1/topics');
        self::assertResponseStatusCodeSame(404);

        $client->loginUser($admin);
        $adminToken = $this->token($client);
        $this->post($client, '/api/v1/admin/forum/settings', ['enabled' => true], 'invalid');
        self::assertResponseStatusCodeSame(403);
        $this->post($client, '/api/v1/admin/forum/settings', ['enabled' => true], $adminToken);
        self::assertResponseIsSuccessful();
        $this->post($client, '/api/v1/admin/forum/sections', ['name' => 'General', 'description' => 'Discussion'], $adminToken);
        self::assertResponseStatusCodeSame(201);
        $sectionId = $this->response($client)['data']['id'];

        $client->loginUser($author);
        $authorToken = $this->token($client);
        $this->post($client, '/api/v1/admin/forum/sections', ['name' => 'No', 'description' => ''], $authorToken);
        self::assertResponseStatusCodeSame(403);
        $this->post($client, "/api/v1/forum/sections/$sectionId/topics", ['title' => 'Example 100%', 'body' => '<script>alert(1)</script>'], $authorToken);
        self::assertResponseStatusCodeSame(201);
        $topicId = $this->response($client)['data']['id'];
        $client->request('GET', "/api/v1/public/forum/sections/$sectionId/topics?q=%25");
        self::assertCount(1, $this->response($client)['data']);
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        $postId = $this->response($client)['data']['posts'][0]['id'];
        self::assertSame('<script>alert(1)</script>', $this->response($client)['data']['posts'][0]['body']);
        self::assertFalse($this->response($client)['meta']['hasMore']);

        $client->loginUser($reader);
        $readerToken = $this->token($client);
        $this->post($client, "/api/v1/forum/topics/$topicId/posts", ['body' => 'Hello'], $readerToken);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(1, $this->response($client)['data']['page']);
        $client->request('GET', '/api/v1/forum/notifications');
        self::assertCount(0, $this->response($client)['data']);

        $client->loginUser($author);
        $authorToken = $this->token($client);
        $client->request('GET', '/api/v1/forum/notifications');
        self::assertCount(1, $this->response($client)['data']);
        $notificationId = $this->response($client)['data'][0]['id'];
        $client->loginUser($reader);
        $readerToken = $this->token($client);
        $this->post($client, "/api/v1/forum/notifications/$notificationId/read", [], $readerToken);
        self::assertResponseStatusCodeSame(404);
        $client->loginUser($author);
        $authorToken = $this->token($client);
        $this->post($client, "/api/v1/forum/notifications/$notificationId/read", [], $authorToken);
        self::assertNotNull($this->response($client)['data']['readAt']);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $managedTopic = $em->find(ForumTopic::class, $topicId);
        $managedAuthor = $em->find(User::class, $authorId);
        for ($i = 0; $i < 48; ++$i) $em->persist(new ForumPost($managedTopic, $managedAuthor, 'Page test'));
        $em->flush();
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertCount(50, $this->response($client)['data']['posts']);
        self::assertFalse($this->response($client)['meta']['hasMore']);
        $this->post($client, "/api/v1/forum/topics/$topicId/posts", ['body' => 'Page two'], $authorToken);
        self::assertSame(2, $this->response($client)['data']['page']);
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertTrue($this->response($client)['meta']['hasMore']);
        $client->request('GET', "/api/v1/public/forum/topics/$topicId?page=2");
        self::assertCount(1, $this->response($client)['data']['posts']);

        $client->loginUser($admin);
        $adminToken = $this->token($client);
        $this->post($client, "/api/v1/admin/forum/posts/$postId/visibility", ['hidden' => true], $adminToken);
        self::assertResponseIsSuccessful();
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertNull($this->response($client)['data']['posts'][0]['body']);
        $this->post($client, "/api/v1/admin/forum/topics/$topicId/lock", ['locked' => true], $adminToken);
        self::assertResponseIsSuccessful();
        $client->loginUser($reader);
        $readerToken = $this->token($client);
        $this->post($client, "/api/v1/forum/topics/$topicId/posts", ['body' => 'Blocked'], $readerToken);
        self::assertResponseStatusCodeSame(409);

        $client->loginUser($admin);
        $adminToken = $this->token($client);
        $this->post($client, '/api/v1/admin/forum/settings', ['enabled' => false], $adminToken);
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertResponseStatusCodeSame(404);
        $this->post($client, '/api/v1/admin/forum/settings', ['enabled' => true], $adminToken);
        $client->request('GET', "/api/v1/public/forum/topics/$topicId");
        self::assertResponseIsSuccessful();
    }

    private function token(KernelBrowser $client): string
    {
        $client->request('GET', '/api/v1/forum/token');
        self::assertResponseIsSuccessful();
        return $this->response($client)['data']['token'];
    }

    private function post(KernelBrowser $client, string $url, array $data, string $token): void
    {
        $client->request('POST', $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_FORUM_CSRF' => $token], content: json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function response(KernelBrowser $client): array
    {
        return json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
