<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\NotificationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

class NotificationDropdownController extends AbstractController
{
    public function __invoke(NotificationRepository $notificationRepository): Response
    {
        /** @var User|null $user */
        $user = $this->getUser();

        if (!$user instanceof User) {
            return new Response('');
        }

        $notifications = $notificationRepository->findLatestByUserLimited($user, 6);

        return $this->render('notifications/_navbar_shortcut.html.twig', [
            'notifications' => $notifications,
            'unreadNotificationsCount' => $notificationRepository->countUnreadByUser($user),
            'latestNotification' => $notifications[0] ?? null,
        ]);
    }
}
