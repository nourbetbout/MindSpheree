<?php

namespace App\Entity;

use App\Repository\StatsUserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StatsUserRepository::class)]
#[ORM\Table(name: 'stats_user')]
class StatsUser
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: true)]
    private ?User $user = null;

    #[ORM\Column(name: 'date', type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $date = null;

    #[ORM\Column(nullable: true)]
    private ?int $humeur = null;

    #[ORM\Column(nullable: true)]
    private ?int $stress = null;

    #[ORM\Column(nullable: true)]
    private ?int $sommeil = null;

    public function getId(): ?int { return $this->id; }

    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; return $this; }

    public function getDate(): ?\DateTimeInterface { return $this->date; }
    public function setDate(\DateTimeInterface $date): static { $this->date = $date; return $this; }

    public function getHumeur(): ?int { return $this->humeur; }
    public function setHumeur(?int $humeur): static { $this->humeur = $humeur; return $this; }

    public function getStress(): ?int { return $this->stress; }
    public function setStress(?int $stress): static { $this->stress = $stress; return $this; }

    public function getSommeil(): ?int { return $this->sommeil; }
    public function setSommeil(?int $sommeil): static { $this->sommeil = $sommeil; return $this; }
}
