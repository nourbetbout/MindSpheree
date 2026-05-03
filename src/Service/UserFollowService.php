<?php

namespace App\Service;

use App\Entity\User;
use App\Entity\UserFollow;
use App\Repository\UserFollowRepository;
use Doctrine\ORM\EntityManagerInterface;

class UserFollowService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserFollowRepository $userFollowRepository,
    ) {
    }

    public function follow(User $follower, User $followed): ?UserFollow
    {
        if ($follower->getId() === $followed->getId()) {
            return null;
        }

        $existing = $this->userFollowRepository->findOneByUsers($follower, $followed);
        if ($existing instanceof UserFollow) {
            return $existing;
        }

        $follow = (new UserFollow())
            ->setFollower($follower)
            ->setFollowed($followed);

        $this->entityManager->persist($follow);
        $this->entityManager->flush();

        return $follow;
    }

    public function unfollow(User $follower, User $followed): void
    {
        $existing = $this->userFollowRepository->findOneByUsers($follower, $followed);

        if (!$existing instanceof UserFollow) {
            return;
        }

        $this->entityManager->remove($existing);
        $this->entityManager->flush();
    }
}
