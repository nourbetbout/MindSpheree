<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AccountBlockerService;
use App\Service\AuditLoggerService;
use App\Service\LoginAttemptService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

class LoginFailureHandler implements AuthenticationFailureHandlerInterface
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UserRepository $userRepository,
        private readonly LoginAttemptService $attemptService,
        private readonly AccountBlockerService $accountBlocker,
        private readonly AuditLoggerService $auditLogger,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $email = (string) $request->request->get('_username', '');
        $user = $this->userRepository->findOneBy(['email' => mb_strtolower(trim($email))]);
        $this->attemptService->record($email, $user instanceof User ? $user : null, $request, false, $exception->getMessageKey());

        if ($user instanceof User) {
            $user->incrementFailedLoginAttempts();
            $this->auditLogger->log($user, 'LOGIN_FAILED', ['reason' => $exception->getMessageKey()]);

            if ($user->isAdvancedSecurityEnabled() && $user->getFailedLoginAttempts() >= 5) {
                $this->accountBlocker->block($user, 15, 'Trop de tentatives de connexion echouees');
            }

            $this->entityManager->flush();
        }

        $request->getSession()->getFlashBag()->add('error', 'Identifiants invalides ou compte temporairement bloque.');

        return new RedirectResponse($this->urlGenerator->generate('app_login'));
    }
}
