<?php
// src/Entity/RapportsIa.php

namespace App\Entity;

use App\Repository\RapportsIaRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RapportsIaRepository::class)]
#[ORM\Table(name: 'rapports_ia')]
class RapportsIa
{
    public const RISK_LOW = 'LOW';
    public const RISK_MODERATE = 'MODERATE';
    public const RISK_HIGH = 'HIGH';
    public const RISK_CRITICAL = 'CRITICAL';

    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_URGENT_REVIEW = 'URGENT_REVIEW';
    public const STATUS_REVIEWED = 'REVIEWED';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: true)]
    private ?User $user = null;

    #[ORM\Column(name: 'date', type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $date = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $resume = null;

    #[ORM\Column(name: 'score_risque', nullable: true)]
    private ?int $scoreRisque = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $recommandations = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $metadata = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $doctorNote = null;

    #[ORM\Column(nullable: true)]
    private ?bool $validatedByDoctor = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $riskLevel = self::RISK_LOW;

    #[ORM\Column(length: 40, options: ['default' => self::STATUS_COMPLETED])]
    private string $status = self::STATUS_COMPLETED;

    #[ORM\Column(options: ['default' => false])]
    private bool $crisisDetected = false;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $doctorNotifiedAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $reviewedAt = null;

    public function getId(): ?int { return $this->id; }

    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; return $this; }

    public function getDate(): ?\DateTimeInterface { return $this->date; }
    public function setDate(\DateTimeInterface $date): static { $this->date = $date; return $this; }

    public function getResume(): ?string { return $this->resume; }
    public function setResume(?string $resume): static { $this->resume = $resume; return $this; }

    public function getScoreRisque(): ?int { return $this->scoreRisque; }
    public function setScoreRisque(?int $scoreRisque): static { $this->scoreRisque = $scoreRisque; return $this; }

    public function getRecommandations(): ?string { return $this->recommandations; }
    public function setRecommandations(?string $recommandations): static { $this->recommandations = $recommandations; return $this; }

    public function getMetadata(): ?array { return $this->metadata; }
    public function setMetadata(?array $metadata): static { $this->metadata = $metadata; return $this; }

    public function getDoctorNote(): ?string { return $this->doctorNote; }
    public function setDoctorNote(?string $doctorNote): static { $this->doctorNote = $doctorNote; return $this; }

    public function isValidatedByDoctor(): ?bool { return $this->validatedByDoctor; }
    public function setValidatedByDoctor(?bool $validatedByDoctor): static { $this->validatedByDoctor = $validatedByDoctor; return $this; }
    public function getRiskLevel(): ?string { return $this->riskLevel; }
    public function setRiskLevel(?string $riskLevel): static { $this->riskLevel = $riskLevel; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): static { $this->status = $status; return $this; }
    public function isCrisisDetected(): bool { return $this->crisisDetected; }
    public function setCrisisDetected(bool $crisisDetected): static { $this->crisisDetected = $crisisDetected; return $this; }
    public function getDoctorNotifiedAt(): ?\DateTimeInterface { return $this->doctorNotifiedAt; }
    public function setDoctorNotifiedAt(?\DateTimeInterface $doctorNotifiedAt): static { $this->doctorNotifiedAt = $doctorNotifiedAt; return $this; }
    public function getReviewedAt(): ?\DateTimeInterface { return $this->reviewedAt; }
    public function setReviewedAt(?\DateTimeInterface $reviewedAt): static { $this->reviewedAt = $reviewedAt; return $this; }
}
