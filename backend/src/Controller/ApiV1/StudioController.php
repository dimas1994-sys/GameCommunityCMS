<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\PageRevision;
use App\Entity\WebsiteDocument;
use App\Service\AuditLogger;
use App\Service\WebsiteStudioManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/studio')]
#[IsGranted('ROLE_ADMIN')]
final class StudioController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WebsiteStudioManager $studioManager,
        private AuditLogger $auditLogger,
        private TokenStorageInterface $tokenStorage,
    ) {}

    #[Route('/components', name: 'api_v1_studio_components', methods: ['GET'])]
    public function components(): JsonResponse
    {
        return new JsonResponse(['data' => WebsiteStudioManager::COMPONENTS]);
    }

    #[Route('/documents', name: 'api_v1_studio_documents', methods: ['GET', 'POST'])]
    public function documents(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            $data = json_decode((string) $request->getContent(), true);
            $title = is_string($data['title'] ?? null) ? trim($data['title']) : '';
            $slug = is_string($data['slug'] ?? null) ? strtolower(trim($data['slug'], '/ ')) : '';
            if ($title === '' || $slug === '') {
                return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'title and slug are required.']], 422);
            }
            $existing = $this->entityManager->getRepository(WebsiteDocument::class)->findOneBy(['slug' => $slug]);
            if ($existing) {
                return new JsonResponse(['error' => ['code' => 'SLUG_EXISTS', 'message' => 'Document slug already exists.']], 409);
            }
            $document = (new WebsiteDocument())->setTitle($title)->setSlug($slug);
            $documentData = is_array($data['document'] ?? null) ? $data['document'] : [];
            $documentData['metadata'] = [
                'title' => $title,
                'description' => is_string($data['metaDescription'] ?? null) ? $data['metaDescription'] : '',
                'slug' => $slug,
            ];
            $document->setDocument($documentData);
            $this->entityManager->persist($document);
            $this->entityManager->flush();
            $this->studioManager->saveRevision($document, 'create');
            $this->auditLogger->log('studio.document_created', $this->currentUser(), 'Document:' . $document->getId());
            return new JsonResponse(['data' => $document->toArray()], 201);
        }
        $documents = $this->entityManager->getRepository(WebsiteDocument::class)->findBy([], ['updatedAt' => 'DESC']);
        return new JsonResponse(['data' => array_map(static fn (WebsiteDocument $document) => $document->toArray(), $documents)]);
    }

    #[Route('/documents/{id}', name: 'api_v1_studio_document', methods: ['GET', 'PUT', 'DELETE'])]
    public function document(int $id, Request $request): JsonResponse
    {
        $document = $this->entityManager->find(WebsiteDocument::class, $id);
        if (!$document) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Document not found.']], 404);
        }
        if ($request->isMethod('DELETE')) {
            $this->entityManager->remove($document);
            $this->entityManager->flush();
            $this->auditLogger->log('studio.document_removed', $this->currentUser(), 'Document:' . $id);
            return new JsonResponse(['data' => ['removed' => true]]);
        }
        if ($request->isMethod('PUT')) {
            $data = json_decode((string) $request->getContent(), true);
            $title = is_string($data['title'] ?? null) ? trim($data['title']) : $document->getTitle();
            $slug = is_string($data['slug'] ?? null) ? strtolower(trim($data['slug'], '/ ')) : $document->getSlug();
            $duplicate = $this->entityManager->getRepository(WebsiteDocument::class)->findOneBy(['slug' => $slug]);
            if ($duplicate && $duplicate->getId() !== $document->getId()) {
                return new JsonResponse(['error' => ['code' => 'SLUG_EXISTS', 'message' => 'Document slug already exists.']], 409);
            }
            $document->setTitle($title)->setSlug($slug);
            if (is_array($data['document'] ?? null)) {
                $document->setDocument($data['document']);
            }
            $this->entityManager->flush();
            $this->studioManager->saveRevision($document, 'save');
            $this->auditLogger->log('studio.document_saved', $this->currentUser(), 'Document:' . $id);
        }
        return new JsonResponse(['data' => $document->toArray()]);
    }

    #[Route('/documents/{id}/publish', name: 'api_v1_studio_publish', methods: ['POST'])]
    public function publish(int $id): JsonResponse
    {
        $document = $this->entityManager->find(WebsiteDocument::class, $id);
        if (!$document) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Document not found.']], 404);
        }
        $document->setStatus('published');
        $this->entityManager->flush();
        $this->studioManager->saveRevision($document, 'publish');
        $this->auditLogger->log('studio.document_published', $this->currentUser(), 'Document:' . $id);
        return new JsonResponse(['data' => $document->toArray()]);
    }

    #[Route('/documents/{id}/duplicate', name: 'api_v1_studio_duplicate', methods: ['POST'])]
    public function duplicate(int $id): JsonResponse
    {
        $source = $this->entityManager->find(WebsiteDocument::class, $id);
        if (!$source) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Document not found.']], 404);
        }
        $baseSlug = $source->getSlug() . '-copy';
        $slug = $baseSlug;
        $counter = 2;
        while ($this->entityManager->getRepository(WebsiteDocument::class)->findOneBy(['slug' => $slug])) {
            $slug = $baseSlug . '-' . $counter++;
        }
        $copy = (new WebsiteDocument())
            ->setTitle($source->getTitle() . ' Copy')
            ->setSlug($slug)
            ->setDocument($source->getDocument());
        $this->entityManager->persist($copy);
        $this->entityManager->flush();
        $this->studioManager->saveRevision($copy, 'duplicate');
        $this->auditLogger->log('studio.document_duplicated', $this->currentUser(), 'Document:' . $id);
        return new JsonResponse(['data' => $copy->toArray()], 201);
    }

    #[Route('/documents/{id}/revisions', name: 'api_v1_studio_revisions', methods: ['GET'])]
    public function revisions(int $id): JsonResponse
    {
        $document = $this->entityManager->find(WebsiteDocument::class, $id);
        if (!$document) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Document not found.']], 404);
        }
        $revisions = $this->entityManager->getRepository(PageRevision::class)->findBy(['document' => $document], ['revisionNumber' => 'DESC']);
        return new JsonResponse(['data' => array_map(static fn (PageRevision $revision) => $revision->toArray(), $revisions)]);
    }

    #[Route('/documents/{id}/revisions/{revisionId}/rollback', name: 'api_v1_studio_rollback', methods: ['POST'])]
    public function rollback(int $id, int $revisionId): JsonResponse
    {
        $document = $this->entityManager->find(WebsiteDocument::class, $id);
        $revision = $this->entityManager->find(PageRevision::class, $revisionId);
        if (!$document || !$revision) {
            return new JsonResponse(['error' => ['code' => 'NOT_FOUND', 'message' => 'Document or revision not found.']], 404);
        }
        $snapshotDocument = $revision->toArray()['snapshot']['id'] ?? null;
        if ($snapshotDocument !== null && $snapshotDocument !== $document->getId()) {
            return new JsonResponse(['error' => ['code' => 'REVISION_MISMATCH', 'message' => 'Revision belongs to another document.']], 409);
        }
        $this->studioManager->rollback($document, $revision);
        $this->entityManager->flush();
        $this->auditLogger->log('studio.document_rolled_back', $this->currentUser(), 'Document:' . $id);
        return new JsonResponse(['data' => $document->toArray()]);
    }

    private function currentUser(): ?\App\Entity\User
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        return $user instanceof \App\Entity\User ? $user : null;
    }
}
