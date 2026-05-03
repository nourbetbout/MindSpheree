<?php

namespace App\Entity;

use App\Repository\PointsRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PointsRepository::class)]
#[ORM\Table(name: 'points')]
class Points
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'user_id', unique: true)]
    private ?int $userId = null;

    #[ORM\Column(name: 'points_totaux', options: ['default' => 0])]
    private int $pointsTotaux = 0;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $badges = [];

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function setUserId(int $userId): static
    {
        $this->userId = $userId;

        return $this;
    }

    public function getPointsTotaux(): int
    {
        return $this->pointsTotaux;
    }

    public function setPointsTotaux(int $pointsTotaux): static
    {
        $this->pointsTotaux = max(0, $pointsTotaux);

        return $this;
    }

    public function getBadges(): ?array
    {
        return $this->badges;
    }

    public function setBadges(?array $badges): static
    {
        $this->badges = $badges ?? [];

        return $this;
    }
}
