<?php

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\NotificationPreference;
use App\Entity\User;
use App\Repository\NotificationRepository;
use App\Repository\UserRepository;
use App\Service\GamificationNotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class NotificationApiController extends AbstractController
{
    #[Route('/api/notifications', name: 'api_notifications_list', methods: ['GET'])]
    public function list(
        Request $request,
        UserRepository $userRepository,
        NotificationRepository $notificationRepository,
        GamificationNotificationService $notificationService,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $user = $this->resolveUser($request, $userRepository);
        $notificationService->analyzeAndCreate($user);
        $entityManager->flush();

        return $this->json(array_map(
            fn (Notification $notification): array => $this->serializeNotification($notification),
            $notificationRepository->findByUser($user)
        ));
    }

    #[Route('/api/notifications/unread-count', name: 'api_notifications_unread_count', methods: ['GET'])]
    public function unreadCount(
        Request $request,
        UserRepository $userRepository,
        NotificationRepository $notificationRepository,
        GamificationNotificationService $notificationService,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $user = $this->resolveUser($request, $userRepository);
        $notificationService->analyzeAndCreate($user);
        $entityManager->flush();

        return $this->json(['count' => $notificationRepository->countUnreadByUser($user)]);
    }

    #[Route('/api/notifications/{id}/read', name: 'api_notifications_read', methods: ['POST'])]
    public function read(Notification $notification, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->assertCanAccess($notification->getUser());
        $notification->setStatus(true);
        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route('/api/notifications/read-all', name: 'api_notifications_read_all', methods: ['POST'])]
    public function readAll(
        Request $request,
        UserRepository $userRepository,
        NotificationRepository $notificationRepository,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $user = $this->resolveUser($request, $userRepository);

        foreach ($notificationRepository->findUnreadByUser($user) as $notification) {
            $notification->setStatus(true);
        }

        $entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route('/api/notifications/preferences/{userId}', name: 'api_notifications_preferences_show', methods: ['GET'])]
    public function preferences(
        int $userId,
        UserRepository $userRepository,
        GamificationNotificationService $notificationService,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $user = $this->resolveUserById($userId, $userRepository);
        $preference = $notificationService->getOrCreatePreference($user);
        $entityManager->flush();

        return $this->json($this->serializePreference($preference));
    }

    #[Route('/api/notifications/preferences/{userId}', name: 'api_notifications_preferences_update', methods: ['PUT'])]
    public function updatePreferences(
        int $userId,
        Request $request,
        UserRepository $userRepository,
        GamificationNotificationService $notificationService,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $user = $this->resolveUserById($userId, $userRepository);
        $preference = $notificationService->getOrCreatePreference($user);
        $data = json_decode($request->getContent(), true) ?? [];

        if (array_key_exists('emailEnabled', $data)) {
            $preference->setEmailEnabled((bool) $data['emailEnabled']);
        }

        if (array_key_exists('inAppEnabled', $data)) {
            $preference->setInAppEnabled((bool) $data['inAppEnabled']);
        }

        if (array_key_exists('dailyReminderEnabled', $data)) {
            $preference->setDailyReminderEnabled((bool) $data['dailyReminderEnabled']);
        }

        if (array_key_exists('streakReminderEnabled', $data)) {
            $preference->setStreakReminderEnabled((bool) $data['streakReminderEnabled']);
        }

        $entityManager->flush();

        return $this->json($this->serializePreference($preference));
    }

    private function resolveUser(Request $request, UserRepository $userRepository): User
    {
        $userId = (int) $request->query->get('userId', 0);

        return $this->resolveUserById($userId, $userRepository);
    }

    private function resolveUserById(int $userId, UserRepository $userRepository): User
    {
        /** @var User|null $currentUser */
        $currentUser = $this->getUser();

        if (!$currentUser instanceof User || $currentUser->getId() === null) {
            throw $this->createAccessDeniedException('Utilisateur invalide.');
        }

        if (!\in_array('ROLE_ADMIN', $currentUser->getRoles(), true)) {
            return $currentUser;
        }

        $targetUser = $userId > 0 ? $userRepository->find($userId) : $currentUser;

        if (!$targetUser instanceof User) {
            throw $this->createNotFoundException('Utilisateur introuvable.');
        }

        return $targetUser;
    }

    private function assertCanAccess(?User $owner): void
    {
        /** @var User|null $currentUser */
        $currentUser = $this->getUser();

        if ($currentUser instanceof User && \in_array('ROLE_ADMIN', $currentUser->getRoles(), true)) {
            return;
        }

        if (!$owner instanceof User || !$currentUser instanceof User || $owner->getId() !== $currentUser->getId()) {
            throw $this->createAccessDeniedException('Acces refuse.');
        }
    }

    private function serializeNotification(Notification $notification): array
    {
        return [
            'id' => $notification->getId(),
            'type' => $notification->getType(),
            'title' => $notification->getTitle() ?? 'Notification',
            'message' => $notification->getMessage(),
            'channel' => $notification->getChannel(),
            'actionKey' => $notification->getActionKey(),
            'metadata' => $notification->getMetadata() ?? [],
            'emailSent' => (bool) (($notification->getMetadata() ?? [])['emailSent'] ?? false),
            'emailError' => ($notification->getMetadata() ?? [])['emailError'] ?? null,
            'read' => $notification->isStatus(),
            'createdAt' => $notification->getCreatedAt()?->format(DATE_ATOM),
        ];
    }

    private function serializePreference(NotificationPreference $preference): array
    {
        return [
            'emailEnabled' => $preference->isEmailEnabled(),
            'inAppEnabled' => $preference->isInAppEnabled(),
            'dailyReminderEnabled' => $preference->isDailyReminderEnabled(),
            'streakReminderEnabled' => $preference->isStreakReminderEnabled(),
        ];
    }
}
