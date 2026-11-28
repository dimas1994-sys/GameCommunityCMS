<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\NavigationItem;
use App\Entity\NewsPost;
use App\Entity\Page;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/content')]
#[IsGranted('ROLE_ADMIN')]
final class ContentAdminController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AuditLogger $auditLogger,
        private TokenStorageInterface $tokenStorage,
    ) {}

    #[Route('/pages', name: 'api_v1_admin_pages', methods: ['GET', 'POST'])]
    public function pages(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            $data = json_decode((string) $request->getContent(), true);
            $page = $this->makePage(is_array($data) ? $data : []);
            $existing = $this->entityManager->getRepository(Page::class)->findOneBy(['slug' => $page->getSlug()]);
            if ($existing) {
                return new JsonResponse(['error' => ['code' => 'SLUG_EXISTS', 'message' => 'Page slug already exists.']], 409);
            }
            $this->entityManager->persist($page);
            $this->entityManager->flush();
            $this->auditLogger->log('content.page_created', $this->currentUser(), 'Page:' . $page->getId());
            return new JsonResponse(['data' => $page->toArray()], 201);
        }
        $pages = $this->entityManager->getRepository(Page::class)->findBy([], ['id' => 'DESC']);
        return new JsonResponse(['data' => array_map(static fn (Page $page) => $page->toArray(), $pages)]);
    }

    #[Route('/pages/{id}', name: 'api_v1_admin_page_update', methods: ['PUT', 'DELETE'])]
    public function pageUpdate(int $id, Request $request): JsonResponse
    {
        $page = $this->entityManager->find(Page::class, $id);
        if (!$page) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
        }
        if ($request->isMethod('DELETE')) {
            $this->entityManager->remove($page);
            $this->entityManager->flush();
            $this->auditLogger->log('content.page_removed', $this->currentUser(), 'Page:' . $id);
            return new JsonResponse(['data' => ['removed' => true]]);
        }
        $data = json_decode((string) $request->getContent(), true);
        $this->applyPage($page, is_array($data) ? $data : []);
        $this->entityManager->flush();
        $this->auditLogger->log('content.page_updated', $this->currentUser(), 'Page:' . $id);
        return new JsonResponse(['data' => $page->toArray()]);
    }

    #[Route('/news', name: 'api_v1_admin_news', methods: ['GET', 'POST'])]
    public function news(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            $data = json_decode((string) $request->getContent(), true);
            $post = $this->makeNews(is_array($data) ? $data : []);
            $existing = $this->entityManager->getRepository(NewsPost::class)->findOneBy(['slug' => $post->getSlug()]);
            if ($existing) {
                return new JsonResponse(['error' => ['code' => 'SLUG_EXISTS', 'message' => 'News slug already exists.']], 409);
            }
            $this->entityManager->persist($post);
            $this->entityManager->flush();
            $this->auditLogger->log('content.news_created', $this->currentUser(), 'News:' . $post->getId());
            return new JsonResponse(['data' => $post->toArray()], 201);
        }
        $posts = $this->entityManager->getRepository(NewsPost::class)->findBy([], ['id' => 'DESC']);
        return new JsonResponse(['data' => array_map(static fn (NewsPost $post) => $post->toArray(), $posts)]);
    }

    #[Route('/news/{id}', name: 'api_v1_admin_news_update', methods: ['PUT', 'DELETE'])]
    public function newsUpdate(int $id, Request $request): JsonResponse
    {
        $post = $this->entityManager->find(NewsPost::class, $id);
        if (!$post) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'News post not found.']], 404);
        }
        if ($request->isMethod('DELETE')) {
            $this->entityManager->remove($post);
            $this->entityManager->flush();
            $this->auditLogger->log('content.news_removed', $this->currentUser(), 'News:' . $id);
            return new JsonResponse(['data' => ['removed' => true]]);
        }
        $data = json_decode((string) $request->getContent(), true);
        $this->applyNews($post, is_array($data) ? $data : []);
        $this->entityManager->flush();
        $this->auditLogger->log('content.news_updated', $this->currentUser(), 'News:' . $id);
        return new JsonResponse(['data' => $post->toArray()]);
    }

    #[Route('/navigation', name: 'api_v1_admin_navigation', methods: ['GET', 'POST'])]
    public function navigation(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            $data = json_decode((string) $request->getContent(), true);
            $item = (new NavigationItem())
                ->setLabel(is_string($data['label'] ?? null) ? $data['label'] : '')
                ->setUrl(is_string($data['url'] ?? null) ? $data['url'] : '')
                ->setPosition(is_int($data['position'] ?? null) ? $data['position'] : 0)
                ->setActive(($data['active'] ?? true) === true);
            if ($item->getLabel() === '' || $item->getUrl() === '') {
                return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'label and url are required.']], 422);
            }
            $this->entityManager->persist($item);
            $this->entityManager->flush();
            $this->auditLogger->log('content.navigation_created', $this->currentUser(), 'Navigation:' . $item->getId());
            return new JsonResponse(['data' => $item->toArray()], 201);
        }
        $items = $this->entityManager->getRepository(NavigationItem::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']);
        return new JsonResponse(['data' => array_map(static fn (NavigationItem $item) => $item->toArray(), $items)]);
    }

    private function makePage(array $data): Page
    {
        $page = new Page();
        $this->applyPage($page, $data);
        $page->setAuthor($this->currentUser());
        return $page;
    }

    private function applyPage(Page $page, array $data): void
    {
        $title = is_string($data['title'] ?? null) ? trim($data['title']) : '';
        $slug = is_string($data['slug'] ?? null) ? strtolower(trim($data['slug'], '/ ')) : '';
        $content = is_string($data['content'] ?? null) ? $data['content'] : '';
        if ($title === '' || $slug === '' || $content === '') {
            throw new \InvalidArgumentException('title, slug, and content are required.');
        }
        $page->setTitle($title)->setSlug($slug)->setContent($content);
        $page->setMetaTitle(is_string($data['metaTitle'] ?? null) ? $data['metaTitle'] : null);
        $page->setMetaDescription(is_string($data['metaDescription'] ?? null) ? $data['metaDescription'] : null);
        $page->setStatus(is_string($data['status'] ?? null) ? $data['status'] : 'draft');
    }

    private function makeNews(array $data): NewsPost
    {
        $post = new NewsPost();
        $this->applyNews($post, $data);
        $post->setAuthor($this->currentUser());
        return $post;
    }

    private function applyNews(NewsPost $post, array $data): void
    {
        $title = is_string($data['title'] ?? null) ? trim($data['title']) : '';
        $slug = is_string($data['slug'] ?? null) ? strtolower(trim($data['slug'], '/ ')) : '';
        $content = is_string($data['content'] ?? null) ? $data['content'] : '';
        if ($title === '' || $slug === '' || $content === '') {
            throw new \InvalidArgumentException('title, slug, and content are required.');
        }
        $post->setTitle($title)->setSlug($slug)->setExcerpt(is_string($data['excerpt'] ?? null) ? $data['excerpt'] : '')
            ->setContent($content)->setImage(is_string($data['image'] ?? null) ? $data['image'] : null)
            ->setCategory(is_string($data['category'] ?? null) ? $data['category'] : null)
            ->setStatus(is_string($data['status'] ?? null) ? $data['status'] : 'draft');
    }

    private function currentUser(): ?\App\Entity\User
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        return $user instanceof \App\Entity\User ? $user : null;
    }
}
