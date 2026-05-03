<?php

namespace App\Entity;

use App\Repository\EmotionScanRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EmotionScanRepository::class)]
#[ORM\Table(name: 'emotion_scans')]
class EmotionScan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(length: 40)]
    private ?string $emotion = null;

    #[ORM\Column]
    private float $confidence = 0.0;

    #[ORM\Column]
    private int $points = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $exercise = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; return $this; }
    public function getEmotion(): ?string { return $this->emotion; }
    public function setEmotion(string $emotion): static { $this->emotion = $emotion; return $this; }
    public function getConfidence(): float { return $this->confidence; }
    public function setConfidence(float $confidence): static { $this->confidence = max(0.0, min(1.0, $confidence)); return $this; }
    public function getPoints(): int { return $this->points; }
    public function setPoints(int $points): static { $this->points = max(0, $points); return $this; }
    public function getExercise(): ?string { return $this->exercise; }
    public function setExercise(?string $exercise): static { $this->exercise = $exercise; return $this; }
    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function setCreatedAt(\DateTimeInterface $createdAt): static { $this->createdAt = $createdAt; return $this; }
}
