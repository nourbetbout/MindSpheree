<?php

namespace App\Controller;

use App\Repository\LoginAttemptRepository;
use App\Repository\SecurityAlertRepository;
use App\Repository\UserAuditLogRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
class AdminSecurityController extends AbstractController
{
    #[Route('/security-dashboard', name: 'app_admin_security_dashboard', methods: ['GET'])]
    public function dashboard(
        UserRepository $userRepository,
        LoginAttemptRepository $attemptRepository,
        SecurityAlertRepository $alertRepository,
        UserAuditLogRepository $auditLogRepository,
    ): Response {
        $users = $userRepository->findAll();

        return $this->render('admin/security/dashboard.html.twig', [
            'totalUsers' => count($users),
            'blockedUsers' => count(array_filter($users, static fn ($user): bool => $user->isBlocked())),
            'failedToday' => $attemptRepository->countFailedToday(),
            'openAlerts' => $alertRepository->countOpenSuspicious(),
            'alerts' => $alertRepository->findRecent(8),
            'logs' => $auditLogRepository->findRecent(8),
            'recentUsers' => array_slice(array_reverse($users), 0, 8),
        ]);
    }

    #[Route('/security-alerts', name: 'app_admin_security_alerts', methods: ['GET'])]
    public function alerts(SecurityAlertRepository $alertRepository): Response
    {
        return $this->render('admin/security/alerts.html.twig', [
            'alerts' => $alertRepository->findRecent(100),
        ]);
    }

    #[Route('/audit-logs', name: 'app_admin_audit_logs', methods: ['GET'])]
    public function auditLogs(UserAuditLogRepository $auditLogRepository): Response
    {
        return $this->render('admin/security/audit_logs.html.twig', [
            'logs' => $auditLogRepository->findRecent(150),
        ]);
    }
}
