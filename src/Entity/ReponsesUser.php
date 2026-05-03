<?php

namespace App\Entity;

use App\Repository\ReponsesUserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ReponsesUserRepository::class)]
#[ORM\Table(name: 'reponses_user')]
class ReponsesUser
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

    #[ORM\Column(name: 'questionnaire_id', nullable: true)]
    private ?int $questionnaireId = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $reponses = [];

    public function getId(): ?int { return $this->id; }

    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; return $this; }

    public function getDate(): ?\DateTimeInterface { return $this->date; }
    public function setDate(\DateTimeInterface $date): static { $this->date = $date; return $this; }

    public function getQuestionnaireId(): ?int { return $this->questionnaireId; }
    public function setQuestionnaireId(?int $questionnaireId): static { $this->questionnaireId = $questionnaireId; return $this; }

    public function getReponses(): ?array { return $this->reponses; }
    public function setReponses(?array $reponses): static { $this->reponses = $reponses; return $this; }
}
