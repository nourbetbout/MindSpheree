<?php

namespace App\Service;

use App\Entity\Defi;
use App\Entity\Emotion;
use App\Entity\Notification;
use App\Entity\NotificationPreference;
use App\Entity\Points;
use App\Entity\User;
use App\Repository\NotificationPreferenceRepository;
use App\Repository\NotificationRepository;
use App\Repository\PointsRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class GamificationNotificationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PointsRepository $pointsRepository,
        private readonly NotificationRepository $notificationRepository,
        private readonly NotificationPreferenceRepository $preferenceRepository,
        private readonly GamificationService $gamificationService,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly string $fromEmail = 'notifications@mindsphere.local',
    ) {
    }

    /**
     * @return Notification[]
     */
    public function analyzeAndCreate(User $user): array
    {
        $preference = $this->getOrCreatePreference($user);
        $points = $this->pointsRepository->findOneByUserId((int) $user->getId());

        if (!$preference->isInAppEnabled() && !$preference->isEmailEnabled()) {
            return [];
        }

        $created = [];
        $pointsTotal = $points?->getPointsTotaux() ?? 0;
        $level = intdiv($pointsTotal, 500) + 1;
        $activityToday = $this->hasActivityToday($user);

        if ($preference->isDailyReminderEnabled() && !$activityToday) {
            $created[] = $this->createOnceToday(
                $user,
                $preference,
                'daily_reminder',
                'daily-reminder',
                'Rappel quotidien',
                'Prenez quelques minutes aujourd hui pour une activite bien-etre.',
                ['activityToday' => false, 'points' => $pointsTotal]
            );
        }

        if ($preference->isStreakReminderEnabled() && $pointsTotal > 0 && !$activityToday) {
            $created[] = $this->createOnceToday(
                $user,
                $preference,
                'streak_alert',
                'streak-risk',
                'Votre serie vous attend',
                'Une activite aujourd hui aide a garder votre dynamique.',
                ['activityToday' => false, 'points' => $pointsTotal]
            );
        }

        if ($pointsTotal >= 500) {
            $created[] = $this->createOnceEver(
                $user,
                $preference,
                'level_up',
                'level-'.$level,
                'Niveau '.$level.' atteint',
                'Bravo, votre progression vous fait passer au niveau '.$level.'.',
                ['level' => $level, 'points' => $pointsTotal]
            );
        }

        foreach ($this->unlockedBadges($points) as $badge) {
            $name = (string) ($badge['name'] ?? 'Badge');
            $created[] = $this->createOnceEver(
                $user,
                $preference,
                'badge_unlocked',
                'badge-'.$name,
                'Badge debloque',
                'Vous avez debloque le badge '.$name.'.',
                ['badge' => $badge]
            );
        }

        $latestEmotion = $this->findLatestEmotion($user);
        $stress = $latestEmotion?->getStress() ?? 0;
        if ($stress >= 8) {
            $created[] = $this->createOnceToday(
                $user,
                $preference,
                'wellbeing_suggestion',
                'high-stress',
                'Suggestion bien-etre',
                'Votre stress semble eleve. Essayez une respiration guidee ou une courte pause.',
                ['stress' => $stress, 'humeur' => $latestEmotion?->getHumeur()]
            );
        }

        $this->sendMissingEmailNotificationsForToday($user, $preference);
        $this->entityManager->flush();

        return array_values(array_filter($created));
    }

    public function getOrCreatePreference(User $user): NotificationPreference
    {
        $preference = $this->preferenceRepository->findOneByUser($user);

        if (!$preference instanceof NotificationPreference) {
            $preference = new NotificationPreference();
            $preference->setUser($user);
            $this->entityManager->persist($preference);
        }

        return $preference;
    }

    private function createOnceToday(
        User $user,
        NotificationPreference $preference,
        string $type,
        string $actionKey,
        string $title,
        string $message,
        array $metadata = []
    ): ?Notification {
        if ($this->notificationRepository->existsForUserAndActionToday($user, $actionKey)) {
            return null;
        }

        return $this->createNotification($user, $preference, $type, $actionKey, $title, $message, $metadata);
    }

    private function createOnceEver(
        User $user,
        NotificationPreference $preference,
        string $type,
        string $actionKey,
        string $title,
        string $message,
        array $metadata = []
    ): ?Notification {
        if ($this->notificationRepository->existsForUserAndAction($user, $actionKey)) {
            return null;
        }

        return $this->createNotification($user, $preference, $type, $actionKey, $title, $message, $metadata);
    }

    private function createNotification(
        User $user,
        NotificationPreference $preference,
        string $type,
        string $actionKey,
        string $title,
        string $message,
        array $metadata = []
    ): ?Notification {
        if (!$preference->isInAppEnabled() && !$preference->isEmailEnabled()) {
            return null;
        }

        $notification = (new Notification())
            ->setUser($user)
            ->setType($type)
            ->setChannel($this->channelForPreference($preference))
            ->setActionKey($actionKey)
            ->setTitle($title)
            ->setMessage($message)
            ->setMetadata($metadata)
            ->setStatus(!$preference->isInAppEnabled());

        $this->entityManager->persist($notification);

        if ($preference->isEmailEnabled() && $user->getEmail()) {
            $this->deliverNotificationEmail($notification, $user, $metadata);
        }

        return $notification;
    }

    private function sendMissingEmailNotificationsForToday(User $user, NotificationPreference $preference): void
    {
        if (!$preference->isEmailEnabled() || !$user->getEmail()) {
            return;
        }

        foreach ($this->notificationRepository->findCreatedSinceByUser($user, new \DateTime('today')) as $notification) {
            $metadata = $notification->getMetadata() ?? [];

            if (($metadata['emailSent'] ?? false) === true || !$this->canRetryEmail($metadata)) {
                continue;
            }

            $this->deliverNotificationEmail($notification, $user, $metadata);
        }
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function canRetryEmail(array $metadata): bool
    {
        if (!isset($metadata['emailAttemptedAt'])) {
            return true;
        }

        try {
            return new \DateTime((string) $metadata['emailAttemptedAt']) <= (new \DateTime())->modify('-10 minutes');
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function deliverNotificationEmail(Notification $notification, User $user, array $metadata): void
    {
        $metadata['emailAttemptedAt'] = (new \DateTime())->format(DATE_ATOM);

        try {
            $this->sendEmailNotification(
                $user,
                $notification->getTitle() ?? 'Notification MindSphere',
                $notification->getMessage() ?? '',
                $metadata
            );
            unset($metadata['emailError']);
            $metadata['emailSent'] = true;
        } catch (\Throwable $exception) {
            $metadata['emailSent'] = false;
            $metadata['emailError'] = $exception->getMessage();
            $this->logger->error('Gamification notification email could not be sent.', [
                'notificationId' => $notification->getId(),
                'userId' => $user->getId(),
                'email' => $user->getEmail(),
                'title' => $notification->getTitle(),
                'error' => $exception->getMessage(),
            ]);
        }

        $notification->setMetadata($metadata);
    }

    private function channelForPreference(NotificationPreference $preference): string
    {
        if ($preference->isInAppEnabled() && $preference->isEmailEnabled()) {
            return 'in_app,email';
        }

        return $preference->isInAppEnabled() ? 'in_app' : 'email';
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function sendEmailNotification(User $user, string $title, string $message, array $metadata = []): void
    {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

        $html = <<<HTML
            <div style="font-family:Arial,sans-serif;background:#f6fbfa;padding:24px;color:#102a43">
                <div style="max-width:560px;margin:auto;background:#ffffff;border:1px solid #dfe9ec;border-radius:16px;padding:24px">
                    <p style="margin:0 0 8px;color:#008878;font-weight:700">MindSphere Gamification</p>
                    <h1 style="font-size:24px;margin:0 0 14px;color:#0d2741">{$safeTitle}</h1>
                    <p style="font-size:16px;line-height:1.6;margin:0 0 20px">{$safeMessage}</p>
                    <p style="margin:0;color:#526b86;font-size:13px">Cette notification a ete envoyee selon vos preferences MindSphere.</p>
                </div>
            </div>
        HTML;

        $email = (new Email())
            ->from($this->fromEmail)
            ->to((string) $user->getEmail())
            ->subject('[MindSphere] '.$title)
            ->text($message)
            ->html($html);

        $this->mailer->send($email);
    }

    private function hasActivityToday(User $user): bool
    {
        $start = new \DateTime('today');
        $end = (clone $start)->modify('+1 day');

        $defiCount = (int) $this->entityManager->getRepository(Defi::class)->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->andWhere('d.userId = :userId')
            ->andWhere('d.date >= :start')
            ->andWhere('d.date < :end')
            ->setParameter('userId', $user->getId())
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleScalarResult();

        return $defiCount > 0 || $this->findLatestEmotion($user)?->getDate()?->format('Y-m-d') === $start->format('Y-m-d');
    }

    private function findLatestEmotion(User $user): ?Emotion
    {
        return $this->entityManager->getRepository(Emotion::class)->createQueryBuilder('e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.date', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function unlockedBadges(?Points $points): array
    {
        if (!$points instanceof Points) {
            return [];
        }

        $badges = $points->getBadges() ?? [];
        if ($badges !== []) {
            return $badges;
        }

        return array_values(array_filter(
            $this->gamificationService->getAllBadges(),
            static fn (array $badge): bool => $points->getPointsTotaux() >= (int) $badge['points']
        ));
    }
}
