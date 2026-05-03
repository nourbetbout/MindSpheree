<?php

namespace App\Service;

use App\Entity\User;
use App\Entity\UserAuditLog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

class AuditLoggerService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestStack $requestStack,
    ) {
    }

    /** @param array<string, mixed> $details */
    public function log(?User $user, string $action, array $details = [], bool $flush = false): UserAuditLog
    {
        $request = $this->requestStack->getCurrentRequest();
        $log = (new UserAuditLog())
            ->setUser($user)
            ->setAction($action)
            ->setIpAddress($request?->getClientIp())
            ->setUserAgent($request?->headers->get('User-Agent'))
            ->setDetails($details);

        $this->entityManager->persist($log);
        if ($flush) {
            $this->entityManager->flush();
        }

        return $log;
    }
}
