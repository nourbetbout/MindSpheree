<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\AuditLoggerService;
use App\Service\TwoFactorService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/2fa')]
#[IsGranted('ROLE_USER')]
class TwoFactorController extends AbstractController
{
    public function __construct(
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%env(MAILER_DSN)%')]
        private readonly string $mailerDsn,
    ) {
    }

    #[Route('/verify', name: 'app_2fa_verify', methods: ['GET', 'POST'])]
    public function verify(Request $request, TwoFactorService $twoFactorService, AuditLoggerService $auditLogger, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($user->hasCompletedTwoFactorVerification() || $request->getSession()->get('2fa_verified') === true) {
            return $this->redirectToRoute('app_dashboard');
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('verify_2fa', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Jeton CSRF invalide.');
            } elseif ($twoFactorService->verify($user, (string) $request->request->get('code'))) {
                $user->setTwoFactorVerifiedAt(new \DateTime());
                $request->getSession()->set('2fa_verified', true);
                $request->getSession()->remove('2fa_user_id');
                $request->getSession()->remove('2fa_debug_code');
                $request->getSession()->remove('2fa_mail_failed');
                $auditLogger->log($user, 'TWO_FACTOR_SUCCESS');
                $entityManager->flush();
                $this->addFlash('success', 'Compte vérifié. La validation 2FA ne sera plus demandée aux prochaines connexions.');

                return $this->redirectToRoute('app_dashboard');
            } else {
                $auditLogger->log($user, 'TWO_FACTOR_FAILED');
                $entityManager->flush();
                $this->addFlash('error', 'Code invalide ou expiré.');
            }
        }

        return $this->render('security/2fa_verify.html.twig', [
            'debug_otp' => $this->shouldShowDebugOtp($request) ? ($request->getSession()->get('2fa_debug_code') ?: $user->getTwoFactorCode()) : null,
            'local_mailer' => str_starts_with($this->mailerDsn, 'null://'),
            'gmail_pending' => $this->isGmailPending(),
            'brevo_pending' => $this->isBrevoPending(),
            'mail_failed' => $request->getSession()->get('2fa_mail_failed') === true && !$this->isBrevoPending() && !$this->isGmailPending(),
        ]);
    }

    #[Route('/resend', name: 'app_2fa_resend', methods: ['POST'])]
    public function resend(Request $request, TwoFactorService $twoFactorService): Response
    {
        if (!$this->isCsrfTokenValid('resend_2fa', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_2fa_verify');
        }

        /** @var User $user */
        $user = $this->getUser();
        if ($user->hasCompletedTwoFactorVerification()) {
            return $this->redirectToRoute('app_dashboard');
        }

        $code = $twoFactorService->generateAndSend($user);

        if ($twoFactorService->wasLastDeliverySuccessful()) {
            $request->getSession()->remove('2fa_mail_failed');
            $request->getSession()->remove('2fa_debug_code');
            $this->addFlash('success', 'Un nouveau code a été envoyé.');
        } elseif (str_starts_with($this->mailerDsn, 'null://') || $this->isBrevoPending() || $this->isGmailPending()) {
            $request->getSession()->remove('2fa_mail_failed');
            $request->getSession()->set('2fa_debug_code', $code);
            $this->addFlash('success', 'Mode développement: utilisez le code affiché sur la page.');
        } else {
            $request->getSession()->set('2fa_mail_failed', true);
            $request->getSession()->set('2fa_debug_code', $code);
            $this->addFlash('error', 'Le code email n a pas pu etre envoye. Verifiez la configuration SMTP.');
        }

        return $this->redirectToRoute('app_2fa_verify');
    }

    private function shouldShowDebugOtp(Request $request): bool
    {
        if ($request->getSession()->get('2fa_mail_failed') === true) {
            return true;
        }

        return $this->environment === 'dev'
            && (str_starts_with($this->mailerDsn, 'null://') || str_contains($this->mailerDsn, 'CHANGE_ME_APP_PASSWORD') || $this->isGmailPending() || $this->isBrevoPending());
    }

    private function isGmailPending(): bool
    {
        return str_contains($this->mailerDsn, 'GMAIL_APP_PASSWORD');
    }

    private function isBrevoPending(): bool
    {
        return str_contains($this->mailerDsn, 'BREVO_SMTP_LOGIN');
    }
}
