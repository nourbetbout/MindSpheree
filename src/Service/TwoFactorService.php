<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class TwoFactorService
{
    private bool $lastDeliverySuccessful = false;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SecurityNotificationService $notificationService,
    ) {
    }

    public function generateAndSend(User $user): string
    {
        $code = (string) random_int(100000, 999999);
        $user->setTwoFactorCode($code);
        $user->setTwoFactorCodeExpiresAt((new \DateTime())->modify('+5 minutes'));
        $this->entityManager->flush();

        $this->lastDeliverySuccessful = $this->notificationService->send($user, 'Code de vérification MindSphere', 'emails/security/otp.html.twig', [
            'code' => $code,
            'expiresAt' => $user->getTwoFactorCodeExpiresAt(),
        ]);

        return $code;
    }

    public function wasLastDeliverySuccessful(): bool
    {
        return $this->lastDeliverySuccessful;
    }

    public function verify(User $user, string $code): bool
    {
        if (!$user->getTwoFactorCode() || !$user->getTwoFactorCodeExpiresAt()) {
            return false;
        }

        if ($user->getTwoFactorCodeExpiresAt() < new \DateTime()) {
            return false;
        }

        if (!hash_equals($user->getTwoFactorCode(), trim($code))) {
            return false;
        }

        $user->setTwoFactorCode(null)->setTwoFactorCodeExpiresAt(null);
        $this->entityManager->flush();

        return true;
    }
}
