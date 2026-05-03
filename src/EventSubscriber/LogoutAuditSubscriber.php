<?php

namespace App\EventSubscriber;

use App\Entity\User;
use App\Service\AuditLoggerService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

class LogoutAuditSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly AuditLoggerService $auditLogger,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [LogoutEvent::class => 'onLogout'];
    }

    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if ($user instanceof User) {
            $this->auditLogger->log($user, 'LOGOUT');
            $this->entityManager->flush();
        }

        $event->getRequest()->getSession()->remove('2fa_user_id');
        $event->getRequest()->getSession()->remove('2fa_verified');
    }
}
