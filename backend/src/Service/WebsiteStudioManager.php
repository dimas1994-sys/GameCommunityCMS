<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\PageRevision;
use App\Entity\WebsiteDocument;
use Doctrine\ORM\EntityManagerInterface;

final class WebsiteStudioManager
{
    public const COMPONENTS = [
        ['type' => 'section', 'label' => 'Section', 'category' => 'Layout'],
        ['type' => 'container', 'label' => 'Container', 'category' => 'Layout'],
        ['type' => 'row', 'label' => 'Row', 'category' => 'Layout'],
        ['type' => 'columns', 'label' => 'Columns', 'category' => 'Layout'],
        ['type' => 'grid', 'label' => 'Grid', 'category' => 'Layout'],
        ['type' => 'flex', 'label' => 'Flex', 'category' => 'Layout'],
        ['type' => 'text', 'label' => 'Text', 'category' => 'Basic'],
        ['type' => 'image', 'label' => 'Image', 'category' => 'Basic'],
        ['type' => 'video', 'label' => 'Video', 'category' => 'Basic'],
        ['type' => 'button', 'label' => 'Button', 'category' => 'Basic'],
        ['type' => 'card', 'label' => 'Card', 'category' => 'Basic'],
        ['type' => 'table', 'label' => 'Table', 'category' => 'Basic'],
        ['type' => 'form', 'label' => 'Form', 'category' => 'Basic'],
        ['type' => 'tabs', 'label' => 'Tabs', 'category' => 'Basic'],
        ['type' => 'accordion', 'label' => 'Accordion', 'category' => 'Basic'],
        ['type' => 'navigation', 'label' => 'Navigation', 'category' => 'Basic'],
        ['type' => 'server-list', 'label' => 'Server List', 'category' => 'Dynamic'],
        ['type' => 'server-status', 'label' => 'Server Status', 'category' => 'Dynamic'],
        ['type' => 'player-profile', 'label' => 'Player Profile', 'category' => 'Dynamic'],
        ['type' => 'leaderboard', 'label' => 'Leaderboard', 'category' => 'Dynamic'],
        ['type' => 'shop-products', 'label' => 'Shop Products', 'category' => 'Dynamic'],
        ['type' => 'news-list', 'label' => 'News List', 'category' => 'Dynamic'],
        ['type' => 'login-form', 'label' => 'Login Form', 'category' => 'Dynamic'],
        ['type' => 'registration-form', 'label' => 'Registration Form', 'category' => 'Dynamic'],
    ];

    public function __construct(private EntityManagerInterface $entityManager) {}

    public function saveRevision(WebsiteDocument $document, string $action = 'save'): PageRevision
    {
        $latest = $this->entityManager->getRepository(PageRevision::class)
            ->findOneBy(['document' => $document], ['revisionNumber' => 'DESC']);
        $revision = (new PageRevision())
            ->setDocument($document)
            ->setRevisionNumber(($latest?->getRevisionNumber() ?? 0) + 1)
            ->setSnapshot($document->toArray())
            ->setAction($action);
        $this->entityManager->persist($revision);
        $this->entityManager->flush();
        return $revision;
    }

    public function rollback(WebsiteDocument $document, PageRevision $revision): void
    {
        $snapshot = $revision->toArray()['snapshot'];
        $document->setTitle(is_string($snapshot['title'] ?? null) ? $snapshot['title'] : $document->getTitle());
        $document->setSlug(is_string($snapshot['slug'] ?? null) ? $snapshot['slug'] : $document->getSlug());
        $document->setDocument(is_array($snapshot['document'] ?? null) ? $snapshot['document'] : []);
        $this->saveRevision($document, 'rollback');
    }
}
