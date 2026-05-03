<?php

namespace App\Controller;

use App\Repository\LoginAttemptRepository;
use App\EventSubscriber\LoginCaptchaSubscriber;
use Gregwar\Captcha\CaptchaBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils, LoginAttemptRepository $attemptRepository, Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_dashboard');
        }

        $lastUsername = $authenticationUtils->getLastUsername() ?: (string) $request->getSession()->get('login_captcha_email', '');

        $captchaRequired = $lastUsername !== ''
            && $attemptRepository->countRecentFailures($lastUsername, $request->getClientIp()) >= 3;
        if ($captchaRequired && !$request->getSession()->has('login_captcha_phrase')) {
            $request->getSession()->set('login_captcha_phrase', LoginCaptchaSubscriber::generateCaptchaPhrase());
            $request->getSession()->remove('login_captcha_image');
        }

        if ($captchaRequired && !$request->getSession()->has('login_captcha_image')) {
            $request->getSession()->set(
                'login_captcha_image',
                $this->buildCaptchaImage((string) $request->getSession()->get('login_captcha_phrase'))
            );
        }

        $response = $this->render('security/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'captcha_required' => $captchaRequired,
            'captcha_image' => $request->getSession()->get('login_captcha_image'),
            'failed_attempts' => $captchaRequired ? $attemptRepository->countRecentFailures($lastUsername, $request->getClientIp()) : 0,
        ]);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');

        return $response;
    }

    private function buildCaptchaImage(string $phrase): string
    {
        $builder = new CaptchaBuilder($phrase);
        $builder->build(180, 48);

        return $builder->inline();
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('Cette methode est interceptee par le firewall.');
    }
}
