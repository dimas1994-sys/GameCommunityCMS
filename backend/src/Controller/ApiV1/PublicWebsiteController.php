<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\NavigationItem;
use App\Entity\NewsPost;
use App\Entity\Page;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/public')]
final class PublicWebsiteController
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[Route('/navigation', name: 'api_v1_public_navigation', methods: ['GET'])]
    public function navigation(): JsonResponse
    {
        $items = $this->entityManager->getRepository(NavigationItem::class)->findBy(
            ['active' => true],
            ['position' => 'ASC', 'id' => 'ASC'],
        );
        return new JsonResponse(['data' => array_map(static fn (NavigationItem $item) => $item->toArray(), $items)]);
    }

    #[Route('/pages/{slug}', name: 'api_v1_public_page', methods: ['GET'])]
    public function page(string $slug): JsonResponse
    {
        $page = $this->entityManager->getRepository(Page::class)->findOneBy(['slug' => strtolower(trim($slug, '/')), 'status' => 'published']);
        if (!$page) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
        }
        return new JsonResponse(['data' => $page->toArray(true)]);
    }

    #[Route('/news', name: 'api_v1_public_news', methods: ['GET'])]
    public function news(Request $request): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(50, max(1, $request->query->getInt('limit', 10)));
        $query = $this->entityManager->getRepository(NewsPost::class)->createQueryBuilder('n')
            ->andWhere('n.status = :status')
            ->setParameter('status', 'published')
            ->orderBy('n.publishedAt', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery();
        $paginator = new Paginator($query);
        $items = array_map(static fn (NewsPost $post) => $post->toArray(), iterator_to_array($paginator));
        return new JsonResponse(['data' => $items, 'meta' => ['page' => $page, 'limit' => $limit, 'total' => count($paginator)]]);
    }

    #[Route('/news/{slug}', name: 'api_v1_public_news_item', methods: ['GET'])]
    public function newsItem(string $slug): JsonResponse
    {
        $post = $this->entityManager->getRepository(NewsPost::class)->findOneBy(['slug' => strtolower(trim($slug, '/')), 'status' => 'published']);
        if (!$post) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'News post not found.']], 404);
        }
        return new JsonResponse(['data' => $post->toArray()]);
    }

    #[Route('/profiles/{id}', name: 'api_v1_public_profile', methods: ['GET'])]
    public function profile(int $id): JsonResponse
    {
        $user = $this->entityManager->find(User::class, $id);
        if (!$user || !$user->isActive()) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Profile not found.']], 404);
        }
        return new JsonResponse(['data' => [
            'id' => $user->getId(),
            'displayName' => $user->getDisplayName(),
            'avatar' => $user->getAvatar(),
            'roles' => $user->getRoles(),
        ]]);
    }
}
