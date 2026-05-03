<?php

namespace App\Controller;

use App\Entity\Post;
use App\Entity\User;
use App\Repository\PostRepository;
use App\Repository\UserFollowRepository;
use App\Service\ForumNotificationService;
use App\Service\UserFollowService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/forum/user')]
class ForumUserController extends AbstractController
{
    #[Route('/{id}', name: 'app_forum_user_profile', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function profile(User $user, PostRepository $postRepository, UserFollowRepository $followRepository): Response
    {
        /** @var User|null $currentUser */
        $currentUser = $this->getUser();

        return $this->render('forum/user_profile.html.twig', [
            'profileUser' => $user,
            'posts' => $postRepository->findBy(['author' => $user], ['createdAt' => 'DESC']),
            'isFollowing' => $currentUser instanceof User && $currentUser->getId() !== $user->getId()
                ? $followRepository->isFollowing($currentUser, $user)
                : false,
            'followersCount' => $followRepository->countFollowers($user),
            'followingCount' => $followRepository->countFollowing($user),
        ]);
    }

    #[Route('/{id}/follow', name: 'app_forum_user_follow', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_USER')]
    public function follow(User $user, Request $request, UserFollowService $followService, UserFollowRepository $followRepository, ForumNotificationService $notificationService): Response
    {
        /** @var User $currentUser */
        $currentUser = $this->getUser();

        if ($this->isCsrfTokenValid('follow_user_'.$user->getId(), (string) $request->request->get('_token'))) {
            $wasFollowing = $followRepository->isFollowing($currentUser, $user);
            $followService->follow($currentUser, $user);
            if (!$wasFollowing) {
                $notificationService->notifyFollow($currentUser, $user);
            }
        }

        return $this->redirectToRoute('app_forum_user_profile', ['id' => $user->getId()]);
    }

    #[Route('/{id}/unfollow', name: 'app_forum_user_unfollow', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_USER')]
    public function unfollow(User $user, Request $request, UserFollowService $followService): Response
    {
        /** @var User $currentUser */
        $currentUser = $this->getUser();

        if ($this->isCsrfTokenValid('unfollow_user_'.$user->getId(), (string) $request->request->get('_token'))) {
            $followService->unfollow($currentUser, $user);
        }

        return $this->redirectToRoute('app_forum_user_profile', ['id' => $user->getId()]);
    }
}
