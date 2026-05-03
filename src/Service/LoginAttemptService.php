<?php

namespace App\Service;

use App\Entity\LoginAttempt;
use App\Entity\User;
use App\Repository\LoginAttemptRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

class LoginAttemptService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoginAttemptRepository $attemptRepository,
    ) {
    }

    public function record(string $email, ?User $user, Request $request, bool $success, ?string $reason = null): LoginAttempt
    {
        $attempt = (new LoginAttempt())
            ->setEmail($email)
            ->setUser($user)
            ->setIpAddress($request->getClientIp())
            ->setUserAgent($request->headers->get('User-Agent'))
            ->setSuccess($success)
            ->setReason($reason);

        $this->entityManager->persist($attempt);

        return $attempt;
    }

    public function recentFailures(string $email, ?string $ipAddress = null): int
    {
        return $this->attemptRepository->countRecentFailures($email, $ipAddress);
    }
}
