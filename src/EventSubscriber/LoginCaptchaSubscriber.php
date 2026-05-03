<?php

namespace App\EventSubscriber;

use App\Repository\LoginAttemptRepository;
use Gregwar\Captcha\PhraseBuilder;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class LoginCaptchaSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly LoginAttemptRepository $attemptRepository,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onKernelRequest', 8]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->isMethod('POST') || $request->attributes->get('_route') !== 'app_login') {
            return;
        }

        $email = $this->normalizeEmail((string) $request->request->get('_username', ''));
        $request->getSession()->set('login_captcha_email', $email);

        if ($this->attemptRepository->countRecentFailures($email, $request->getClientIp()) < 3) {
            return;
        }

        $expected = $this->normalizeCaptcha((string) $request->getSession()->get('login_captcha_phrase', ''));
        $provided = $this->normalizeCaptcha((string) $request->request->get('captcha', ''));

        if ($expected !== '' && hash_equals($expected, $provided)) {
            $request->getSession()->remove('login_captcha_phrase');
            $request->getSession()->remove('login_captcha_image');

            return;
        }

        if ($expected === '') {
            $request->getSession()->set('login_captcha_phrase', self::generateCaptchaPhrase());
        }

        $request->getSession()->getFlashBag()->add('error', 'Captcha obligatoire ou incorrect.');
        $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_login')));
    }

    public static function generateCaptchaPhrase(): string
    {
        return (new PhraseBuilder(5, '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'))->build();
    }

    private function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function normalizeCaptcha(string $captcha): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($captcha)) ?? '';
    }
}
