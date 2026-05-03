<?php

namespace App\Service;

use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;

class SecurityNotificationService
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly string $fromEmail = 'security@mindsphere.local',
    ) {
    }

    /** @param array<string, mixed> $context */
    public function send(User $user, string $subject, string $template, array $context = []): bool
    {
        if (!$user->getEmail()) {
            return false;
        }

        try {
            $this->mailer->send(
                (new TemplatedEmail())
                    ->from($this->fromEmail)
                    ->to($user->getEmail())
                    ->subject($subject)
                    ->htmlTemplate($template)
                    ->context($context + ['user' => $user])
            );

            return true;
        } catch (\Throwable $exception) {
            $this->logger->error('Security email could not be sent.', [
                'subject' => $subject,
                'to' => $user->getEmail(),
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
