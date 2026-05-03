<?php

namespace App\Service;

use App\Entity\SecurityAlert;
use App\Entity\User;
use App\Repository\LoginAttemptRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

class SecurityRiskService
{
    public function __construct(
        private readonly LoginAttemptRepository $attemptRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly SecurityNotificationService $notificationService,
    ) {
    }

    /** @return array{score:int,reasons:list<string>} */
    public function evaluate(User $user, Request $request): array
    {
        $score = 0;
        $reasons = [];
        $ip = $request->getClientIp();
        $agent = (string) $request->headers->get('User-Agent', '');

        if ($user->getLastLoginIp() && $ip && $user->getLastLoginIp() !== $ip) {
            $score += 30;
            $reasons[] = 'NEW_IP';
        }

        if ($user->getLastUserAgent() && $agent !== '' && $user->getLastUserAgent() !== $agent) {
            $score += 30;
            $reasons[] = 'NEW_DEVICE';
        }

        if ($this->attemptRepository->countRecentFailures($user->getEmail() ?? '', $ip) >= 2) {
            $score += 20;
            $reasons[] = 'MULTIPLE_FAILED_LOGIN';
        }

        $hour = (int) (new \DateTime())->format('G');
        if ($hour < 6 || $hour > 23) {
            $score += 20;
            $reasons[] = 'UNUSUAL_HOUR';
        }

        return ['score' => $score, 'reasons' => $reasons];
    }

    /** @param list<string> $reasons */
    public function createAlert(User $user, Request $request, int $score, array $reasons): SecurityAlert
    {
        $alert = (new SecurityAlert())
            ->setUser($user)
            ->setType($score >= 80 ? 'HIGH_RISK_LOGIN' : ($reasons[0] ?? 'NEW_DEVICE'))
            ->setRiskScore($score)
            ->setMessage('Connexion à risque détectée: '.implode(', ', $reasons))
            ->setIpAddress($request->getClientIp())
            ->setUserAgent($request->headers->get('User-Agent'));

        $this->entityManager->persist($alert);
        $this->notificationService->send($user, 'Connexion suspecte détectée', 'emails/security/suspicious_login.html.twig', [
            'score' => $score,
            'reasons' => $reasons,
            'ip' => $request->getClientIp(),
        ]);

        return $alert;
    }
}
