<?php

namespace App\Security;

use App\Entity\User;
use App\Service\AccountBlockerService;
use App\Service\AuditLoggerService;
use App\Service\LoginAttemptService;
use App\Service\SecurityRiskService;
use App\Service\TwoFactorService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

class LoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LoginAttemptService $attemptService,
        private readonly AuditLoggerService $auditLogger,
        private readonly SecurityRiskService $riskService,
        private readonly TwoFactorService $twoFactorService,
        private readonly AccountBlockerService $accountBlocker,
        private readonly EntityManagerInterface $entityManager,
        private readonly string $mailerDsn = '',
    ) {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('app_dashboard'));
        }

        $email = (string) $user->getEmail();
        $this->attemptService->record($email, $user, $request, true);
        $risk = ['score' => 0, 'reasons' => []];

        if ($user->isAdvancedSecurityEnabled()) {
            $risk = $this->riskService->evaluate($user, $request);

            if ($risk['score'] >= 50) {
                $this->riskService->createAlert($user, $request, $risk['score'], $risk['reasons']);
            }

            if ($risk['score'] >= 80) {
                $this->accountBlocker->block($user, 15, 'Connexion a risque eleve');
                $this->entityManager->flush();

                return new RedirectResponse($this->urlGenerator->generate('app_login'));
            }
        }

        $user->resetFailedLoginAttempts();
        $user->setLastLoginAt(new \DateTime());
        $user->setLastLoginIp($request->getClientIp());
        $user->setLastUserAgent($request->headers->get('User-Agent'));
        $request->getSession()->remove('login_captcha_phrase');
        $request->getSession()->remove('login_captcha_image');
        $request->getSession()->remove('login_captcha_email');
        $this->auditLogger->log($user, 'LOGIN_SUCCESS', ['risk_score' => $risk['score'], 'reasons' => $risk['reasons']]);

        if (!$user->isAdvancedSecurityEnabled() || $user->hasCompletedTwoFactorVerification()) {
            $request->getSession()->set('2fa_verified', true);
            $this->entityManager->flush();

            return new RedirectResponse($this->urlGenerator->generate('app_dashboard'));
        }

        $code = $this->twoFactorService->generateAndSend($user);
        $request->getSession()->set('2fa_user_id', $user->getId());
        $request->getSession()->set('2fa_verified', false);

        if ($this->twoFactorService->wasLastDeliverySuccessful()) {
            $request->getSession()->remove('2fa_mail_failed');
            $request->getSession()->remove('2fa_debug_code');
        } elseif (str_starts_with($this->mailerDsn, 'null://') || str_contains($this->mailerDsn, 'BREVO_SMTP_LOGIN') || str_contains($this->mailerDsn, 'GMAIL_APP_PASSWORD')) {
            $request->getSession()->remove('2fa_mail_failed');
            $request->getSession()->set('2fa_debug_code', $code);
        } else {
            $request->getSession()->set('2fa_mail_failed', true);
            $request->getSession()->set('2fa_debug_code', $code);
            $request->getSession()->getFlashBag()->add('error', 'Le code email n a pas pu etre envoye. Verifiez la configuration SMTP Gmail.');
        }

        $this->entityManager->flush();

        return new RedirectResponse($this->urlGenerator->generate('app_2fa_verify'));
    }
}
