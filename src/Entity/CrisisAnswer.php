<?php

namespace App\Entity;

use App\Repository\CrisisAnswerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CrisisAnswerRepository::class)]
#[ORM\Table(name: 'crisis_answers')]
class CrisisAnswer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: RapportsIa::class)]
    #[ORM\JoinColumn(name: 'rapport_id', nullable: false, onDelete: 'CASCADE')]
    private ?RapportsIa $rapport = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $question = null;

    #[ORM\Column(nullable: true)]
    private ?int $answerValue = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?int { return $this->id; }
    public function getRapport(): ?RapportsIa { return $this->rapport; }
    public function setRapport(?RapportsIa $rapport): static { $this->rapport = $rapport; return $this; }
    public function getQuestion(): ?string { return $this->question; }
    public function setQuestion(?string $question): static { $this->question = $question; return $this; }
    public function getAnswerValue(): ?int { return $this->answerValue; }
    public function setAnswerValue(?int $answerValue): static { $this->answerValue = $answerValue; return $this; }
    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function setCreatedAt(\DateTimeInterface $createdAt): static { $this->createdAt = $createdAt; return $this; }
}
