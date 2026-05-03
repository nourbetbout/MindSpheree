<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class AccountBlockerService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLoggerService $auditLogger,
        private readonly SecurityNotificationService $notificationService,
    ) {
    }

    public function block(User $user, int $minutes, string $reason): void
    {
        $user->setBlocked(true);
        $user->setBlockedUntil((new \DateTime())->modify(sprintf('+%d minutes', $minutes)));
        $this->auditLogger->log($user, 'ACCOUNT_BLOCKED', ['reason' => $reason, 'minutes' => $minutes]);
        $this->notificationService->send($user, 'Compte temporairement bloqué', 'emails/security/account_blocked.html.twig', [
            'reason' => $reason,
            'blockedUntil' => $user->getBlockedUntil(),
        ]);
    }

    public function unblock(User $user): void
    {
        $user->setBlocked(false)->setBlockedUntil(null)->setFailedLoginAttempts(0);
        $this->auditLogger->log($user, 'ACCOUNT_UNBLOCKED');
        $this->entityManager->flush();
    }
}
