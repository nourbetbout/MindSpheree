<?php

namespace App\Entity;

use App\Repository\UserFollowRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UserFollowRepository::class)]
#[ORM\Table(name: 'user_follow')]
#[ORM\UniqueConstraint(name: 'UNIQ_USER_FOLLOW_PAIR', columns: ['follower_id', 'followed_id'])]
class UserFollow
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'follower_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $follower = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'followed_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $followed = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?int { return $this->id; }

    public function getFollower(): ?User { return $this->follower; }
    public function setFollower(?User $follower): static { $this->follower = $follower; return $this; }

    public function getFollowed(): ?User { return $this->followed; }
    public function setFollowed(?User $followed): static { $this->followed = $followed; return $this; }

    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function setCreatedAt(\DateTimeInterface $createdAt): static { $this->createdAt = $createdAt; return $this; }
}
