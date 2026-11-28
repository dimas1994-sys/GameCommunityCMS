<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

final class AuditLogger
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RequestStack $requestStack,
    ) {}

    public function log(string $action, ?User $actor = null, ?string $subject = null, array $context = []): void
    {
        $request = $this->requestStack->getCurrentRequest();
        $entry = new AuditLog();
        $entry->setAction($action);
        $entry->setActorId($actor?->getId());
        $entry->setSubject($subject);
        $entry->setContext($context);
        $entry->setIpAddress($request?->getClientIp());
        $this->entityManager->persist($entry);
        $this->entityManager->flush();
    }
}
