<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\ForumCategory;
use App\Entity\ForumPost;
use App\Entity\ForumSection;
use App\Entity\ForumTopic;
use App\Entity\Notification;
use App\Entity\Setting;
use App\Entity\User;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class ForumController
{
    public function __construct(
        private EntityManagerInterface $em,
        private Security $security,
        private AuditLogger $audit,
    ) {}

    #[Route('/api/v1/public/forum', methods: ['GET'])]
    public function sections(): JsonResponse
    {
        $enabled = $this->enabled();
        $sections = $enabled ? $this->em->getRepository(ForumSection::class)->findBy([], ['id' => 'ASC']) : [];
        $sections = array_values(array_filter($sections, $this->canRead(...)));
        $visibleCategoryIds = array_filter(array_map(static fn (ForumSection $s) => $s->getCategory()?->getId(), $sections));
        $categories = $enabled ? $this->em->getRepository(ForumCategory::class)->findBy([], ['id' => 'ASC']) : [];
        if (!$this->isAdmin()) {
            $categories = array_values(array_filter($categories, static fn (ForumCategory $c) => in_array($c->getId(), $visibleCategoryIds, true)));
        }
        return $this->privateResponse(['data' => [
            'enabled' => $enabled,
            'categories' => array_map(static fn (ForumCategory $c) => ['id' => $c->getId(), 'name' => $c->getName()], $categories),
            'sections' => array_map($this->sectionArray(...), $sections),
        ]]);
    }

    #[Route('/api/v1/public/forum/sections/{id}/topics', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function topics(int $id, Request $request): JsonResponse
    {
        if (!$this->enabled()) return $this->error('Forum is disabled.', 404);
        $section = $this->em->find(ForumSection::class, $id);
        if (!$section || !$this->canRead($section)) return $this->error('Section not found.', 404);
        $search = trim((string) $request->query->get('q', ''));
        if (mb_strlen($search) > 100) return $this->error('Search is too long.', 422);
        $query = $this->em->getRepository(ForumTopic::class)->createQueryBuilder('t')
            ->where('t.section = :section')->setParameter('section', $section)
            ->orderBy('t.id', 'DESC')->setMaxResults(100);
        if ($search !== '') {
            $query->andWhere('LOWER(t.title) LIKE :search')
                ->setParameter('search', '%' . mb_strtolower(str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search)) . '%');
        }
        return $this->privateResponse(['data' => array_map($this->topicArray(...), $query->getQuery()->getResult())]);
    }

    #[Route('/api/v1/public/forum/topics/{id}', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function topic(int $id, Request $request): JsonResponse
    {
        if (!$this->enabled()) return $this->error('Forum is disabled.', 404);
        $topic = $this->em->find(ForumTopic::class, $id);
        if (!$topic || !$this->canRead($topic->getSection())) return $this->error('Topic not found.', 404);
        $page = min(100000, max(1, $request->query->getInt('page', 1)));
        $posts = $this->em->getRepository(ForumPost::class)->findBy(['topic' => $topic], ['id' => 'ASC'], 51, ($page - 1) * 50);
        $hasMore = count($posts) > 50;
        $posts = array_slice($posts, 0, 50);
        return $this->privateResponse(['data' => [
            'topic' => $this->topicArray($topic),
            'posts' => array_map(static fn (ForumPost $p) => [
                'id' => $p->getId(),
                'author' => ['id' => $p->getAuthor()->getId(), 'displayName' => $p->getAuthor()->getDisplayName()],
                'body' => $p->isHidden() ? null : $p->getBody(),
                'hidden' => $p->isHidden(),
                'createdAt' => $p->getCreatedAt()->format(DATE_ATOM),
            ], $posts),
        ], 'meta' => ['page' => $page, 'hasMore' => $hasMore]]);
    }

    #[Route('/api/v1/forum/token', methods: ['GET'])]
    public function token(Request $request): JsonResponse
    {
        $user = $this->user();
        if (!$user) return $this->error('Authentication required.', 401);
        $session = $request->getSession();
        if (!$session->has('forum_csrf')) $session->set('forum_csrf', bin2hex(random_bytes(32)));
        return $this->privateResponse(['data' => ['token' => $session->get('forum_csrf'), 'user' => ['id' => $user->getId(), 'displayName' => $user->getDisplayName(), 'admin' => $this->isAdmin()]]]);
    }

    #[Route('/api/v1/admin/forum/settings', methods: ['POST'])]
    public function settings(Request $request): JsonResponse
    {
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $data = $this->data($request);
        if (!is_bool($data['enabled'] ?? null)) return $this->error('enabled must be a boolean.', 422);
        $setting = $this->em->find(Setting::class, 'forum.enabled') ?? (new Setting())->setKey('forum.enabled');
        $setting->setValue($data['enabled'] ? '1' : '0');
        $this->em->persist($setting);
        $this->audit->log('forum.settings_changed', $this->user(), 'Forum', ['enabled' => $data['enabled']]);
        return new JsonResponse(['data' => ['enabled' => $data['enabled']]]);
    }

    #[Route('/api/v1/admin/forum/sections', methods: ['POST'])]
    public function createSection(Request $request): JsonResponse
    {
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $data = $this->data($request);
        $name = $this->text($data, 'name', 120);
        $description = $this->text($data, 'description', 500, true);
        if ($name === null || $description === null) return $this->error('Invalid section name or description.', 422);
        $section = new ForumSection($name, $description);
        $this->em->persist($section);
        $this->em->flush();
        $this->audit->log('forum.section_created', $this->user(), 'ForumSection', ['id' => $section->getId()]);
        return new JsonResponse(['data' => ['id' => $section->getId()]], 201);
    }

    #[Route('/api/v1/admin/forum/categories', methods: ['POST'])]
    public function createCategory(Request $request): JsonResponse
    {
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $name = $this->text($this->data($request), 'name', 120);
        if ($name === null) return $this->error('A category name is required.', 422);
        $category = new ForumCategory($name);
        $this->em->wrapInTransaction(function () use ($category): void {
            $this->em->persist($category);
            $this->em->flush();
            $this->audit->log('forum.category_created', $this->user(), 'ForumCategory', ['id' => $category->getId()]);
        });
        return new JsonResponse(['data' => ['id' => $category->getId(), 'name' => $category->getName()]], 201);
    }

    #[Route('/api/v1/admin/forum/categories/{id}', requirements: ['id' => '\d+'], methods: ['PATCH', 'DELETE'])]
    public function category(int $id, Request $request): JsonResponse
    {
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $category = $this->em->find(ForumCategory::class, $id);
        if (!$category) return $this->error('Category not found.', 404);
        if ($request->isMethod('DELETE')) {
            $this->em->wrapInTransaction(function () use ($category, $id): void {
                $this->em->remove($category);
                $this->audit->log('forum.category_deleted', $this->user(), 'ForumCategory', ['id' => $id]);
            });
            return new JsonResponse(['data' => ['deleted' => true]]);
        }
        $name = $this->text($this->data($request), 'name', 120);
        if ($name === null) return $this->error('A category name is required.', 422);
        $category->setName($name);
        $this->audit->log('forum.category_renamed', $this->user(), 'ForumCategory', ['id' => $id]);
        return new JsonResponse(['data' => ['id' => $id, 'name' => $name]]);
    }

    #[Route('/api/v1/admin/forum/sections/{id}', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function configureSection(int $id, Request $request): JsonResponse
    {
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $section = $this->em->find(ForumSection::class, $id);
        if (!$section) return $this->error('Section not found.', 404);
        $data = $this->data($request);
        $name = $this->text($data, 'name', 120);
        $description = $this->text($data, 'description', 500, true);
        $read = $data['readAccess'] ?? null;
        $write = $data['writeAccess'] ?? null;
        $categoryId = $data['categoryId'] ?? null;
        if ($name === null || $description === null || !array_key_exists('categoryId', $data)
            || ($categoryId !== null && (!is_int($categoryId) || $categoryId < 1))
            || !in_array($read, ['public', 'members', 'administrators'], true)
            || !in_array($write, ['members', 'administrators'], true)
            || ($read === 'administrators' && $write !== 'administrators')) {
            return $this->error('Invalid section configuration.', 422);
        }
        $category = $categoryId === null ? null : $this->em->find(ForumCategory::class, $categoryId);
        if ($categoryId !== null && !$category) return $this->error('Category not found.', 422);
        $section->configure($name, $description, $category, $read, $write);
        $this->audit->log('forum.section_configured', $this->user(), 'ForumSection', ['id' => $id, 'categoryId' => $categoryId, 'readAccess' => $read, 'writeAccess' => $write]);
        return new JsonResponse(['data' => $this->sectionArray($section)]);
    }

    #[Route('/api/v1/forum/sections/{id}/topics', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function createTopic(int $id, Request $request): JsonResponse
    {
        if (!$this->enabled()) return $this->error('Forum is disabled.', 404);
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $user = $this->user();
        if (!$user) return $this->error('Authentication required.', 401);
        $section = $this->em->find(ForumSection::class, $id);
        if (!$section || !$this->canRead($section)) return $this->error('Section not found.', 404);
        if (!$this->canWrite($section)) return $this->error('You cannot post in this section.', 403);
        $data = $this->data($request);
        $title = $this->text($data, 'title', 180);
        $body = $this->text($data, 'body', 10000);
        if ($title === null || $body === null) return $this->error('A title and message are required.', 422);
        $topic = new ForumTopic($section, $user, $title);
        $this->em->persist($topic);
        $this->em->persist(new ForumPost($topic, $user, $body));
        $this->em->flush();
        return new JsonResponse(['data' => $this->topicArray($topic)], 201);
    }

    #[Route('/api/v1/forum/topics/{id}/posts', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reply(int $id, Request $request): JsonResponse
    {
        if (!$this->enabled()) return $this->error('Forum is disabled.', 404);
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $user = $this->user();
        if (!$user) return $this->error('Authentication required.', 401);
        $topic = $this->em->find(ForumTopic::class, $id);
        if (!$topic || !$this->canRead($topic->getSection())) return $this->error('Topic not found.', 404);
        if (!$this->canWrite($topic->getSection())) return $this->error('You cannot post in this section.', 403);
        if ($topic->isLocked()) return $this->error('This topic is locked.', 409);
        $body = $this->text($this->data($request), 'body', 10000);
        if ($body === null) return $this->error('A message is required.', 422);
        $this->em->persist(new ForumPost($topic, $user, $body));
        if ($topic->getAuthor()->getId() !== $user->getId()) {
            $this->em->persist(new Notification($topic->getAuthor(), 'New reply to your forum topic: ' . $topic->getTitle(), '/forum?topic=' . $topic->getId()));
        }
        $this->em->flush();
        $count = $this->em->getRepository(ForumPost::class)->count(['topic' => $topic]);
        return new JsonResponse(['data' => ['created' => true, 'page' => (int) ceil($count / 50)]], 201);
    }

    #[Route('/api/v1/admin/forum/topics/{id}/lock', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function lock(int $id, Request $request): JsonResponse
    {
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $locked = $this->data($request)['locked'] ?? null;
        if (!is_bool($locked)) return $this->error('locked must be a boolean.', 422);
        $topic = $this->em->find(ForumTopic::class, $id);
        if (!$topic) return $this->error('Topic not found.', 404);
        $topic->setLocked($locked);
        $this->audit->log('forum.topic_lock_changed', $this->user(), 'ForumTopic', ['id' => $id, 'locked' => $locked]);
        return new JsonResponse(['data' => $this->topicArray($topic)]);
    }

    #[Route('/api/v1/admin/forum/posts/{id}/visibility', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function visibility(int $id, Request $request): JsonResponse
    {
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $hidden = $this->data($request)['hidden'] ?? null;
        if (!is_bool($hidden)) return $this->error('hidden must be a boolean.', 422);
        $post = $this->em->find(ForumPost::class, $id);
        if (!$post) return $this->error('Post not found.', 404);
        $post->setHidden($hidden);
        $this->audit->log('forum.post_visibility_changed', $this->user(), 'ForumPost', ['id' => $id, 'hidden' => $hidden]);
        return new JsonResponse(['data' => ['hidden' => $hidden]]);
    }

    #[Route('/api/v1/forum/notifications', methods: ['GET'])]
    public function notifications(): JsonResponse
    {
        $user = $this->user();
        if (!$user) return $this->error('Authentication required.', 401);
        $items = $this->em->getRepository(Notification::class)->findBy(['recipient' => $user], ['id' => 'DESC'], 100);
        $items = array_values(array_filter($items, $this->notificationVisible(...)));
        return $this->privateResponse(['data' => array_map(static fn (Notification $n) => $n->toArray(), $items)]);
    }

    #[Route('/api/v1/forum/notifications/{id}/read', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function readNotification(int $id, Request $request): JsonResponse
    {
        if (!$this->validToken($request)) return $this->error('Invalid CSRF token.', 403);
        $user = $this->user();
        if (!$user) return $this->error('Authentication required.', 401);
        $notification = $this->em->find(Notification::class, $id);
        if (!$notification || $notification->getRecipient()->getId() !== $user->getId() || !$this->notificationVisible($notification)) return $this->error('Notification not found.', 404);
        $notification->markRead();
        $this->em->flush();
        return $this->privateResponse(['data' => $notification->toArray()]);
    }

    private function enabled(): bool
    {
        return $this->em->find(Setting::class, 'forum.enabled')?->getValue() === '1';
    }

    private function user(): ?User
    {
        $user = $this->security->getUser();
        return $user instanceof User && $user->isActive() ? $user : null;
    }

    private function isAdmin(): bool
    {
        return $this->user() !== null && $this->security->isGranted('ROLE_ADMIN');
    }

    private function canRead(ForumSection $section): bool
    {
        return match ($section->getReadAccess()) {
            'public' => true,
            'members' => $this->user() !== null,
            'administrators' => $this->isAdmin(),
            default => false,
        };
    }

    private function canWrite(ForumSection $section): bool
    {
        if (!$this->user() || !$this->canRead($section)) return false;
        return match ($section->getWriteAccess()) {
            'members' => true,
            'administrators' => $this->isAdmin(),
            default => false,
        };
    }

    private function sectionArray(ForumSection $section): array
    {
        return [
            'id' => $section->getId(),
            'name' => $section->getName(),
            'description' => $section->getDescription(),
            'categoryId' => $section->getCategory()?->getId(),
            'readAccess' => $section->getReadAccess(),
            'writeAccess' => $section->getWriteAccess(),
            'canWrite' => $this->canWrite($section),
        ];
    }

    private function notificationVisible(Notification $notification): bool
    {
        if (!preg_match('#^/forum\?topic=(\d+)$#D', $notification->getUrl(), $matches)) return true;
        if (!$this->enabled()) return false;
        $topic = $this->em->find(ForumTopic::class, (int) $matches[1]);
        return $topic !== null && $this->canRead($topic->getSection());
    }

    private function validToken(Request $request): bool
    {
        $expected = $request->getSession()->get('forum_csrf');
        $actual = $request->headers->get('X-Forum-CSRF');
        return $this->user() !== null && is_string($expected) && is_string($actual) && hash_equals($expected, $actual);
    }

    private function data(Request $request): array
    {
        $data = json_decode($request->getContent(), true);
        return is_array($data) ? $data : [];
    }

    private function text(array $data, string $key, int $maxLength, bool $allowEmpty = false): ?string
    {
        if (!is_string($data[$key] ?? null)) return null;
        $value = trim($data[$key]);
        return mb_strlen($value) <= $maxLength && ($allowEmpty || $value !== '') ? $value : null;
    }

    private function topicArray(ForumTopic $topic): array
    {
        return [
            'id' => $topic->getId(),
            'sectionId' => $topic->getSection()->getId(),
            'title' => $topic->getTitle(),
            'author' => ['id' => $topic->getAuthor()->getId(), 'displayName' => $topic->getAuthor()->getDisplayName()],
            'locked' => $topic->isLocked(),
            'createdAt' => $topic->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    private function error(string $message, int $status): JsonResponse
    {
        return $this->privateResponse(['error' => ['message' => $message]], $status);
    }

    private function privateResponse(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse($data, $status);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
