<?php

namespace App\Entity;

use App\Repository\RendezVousRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: RendezVousRepository::class)]
#[ORM\Table(name: 'rendezvous')]
class RendezVous
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: true)]
    private ?User $user = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'medecin_id', nullable: true)]
    #[Assert\NotNull(['message' => 'Un praticien doit etre selectionne.'])]
    private ?User $medecin = null;

    #[ORM\Column(name: 'date', type: Types::DATETIME_MUTABLE)]
    #[Assert\NotNull(['message' => 'La date du rendez-vous est obligatoire.'])]
    #[Assert\GreaterThan([
        'value' => 'now',
        'message' => 'Le rendez-vous ne peut pas etre dans le passe.',
    ])]
    private ?\DateTimeInterface $date = null;

    #[ORM\Column(name: 'statut', length: 50, nullable: true)]
    #[Assert\Choice([
        'choices' => ['EN_ATTENTE', 'CONFIRME', 'ANNULE', 'TERMINE'],
        'message' => 'Le statut du rendez-vous est invalide.',
    ])]
    private ?string $statut = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\NotBlank(['message' => 'Le motif est obligatoire.'])]
    #[Assert\Length([
        'min' => 3,
        'max' => 500,
        'minMessage' => 'Le motif doit contenir au moins 3 caracteres.',
        'maxMessage' => 'Le motif ne peut pas depasser 500 caracteres.',
    ])]
    private ?string $motif = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\NotBlank(['message' => 'Le type de consultation est obligatoire.'])]
    #[Assert\Choice([
        'choices' => ['presentiel', 'online'],
        'message' => 'Le type doit etre soit presentiel soit online.',
    ])]
    private ?string $type = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->statut = 'EN_ATTENTE';
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; return $this; }
    public function getMedecin(): ?User { return $this->medecin; }
    public function setMedecin(?User $medecin): static { $this->medecin = $medecin; return $this; }
    public function getDate(): ?\DateTimeInterface { return $this->date; }
    public function setDate(\DateTimeInterface $date): static { $this->date = $date; return $this; }
    public function getStatut(): ?string { return $this->statut; }
    public function setStatut(?string $statut): static { $this->statut = $statut; return $this; }
    public function getMotif(): ?string { return $this->motif; }
    public function setMotif(?string $motif): static { $this->motif = $motif; return $this; }
    public function getType(): ?string { return $this->type; }
    public function setType(?string $type): static { $this->type = $type; return $this; }
    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function setCreatedAt(\DateTimeInterface $createdAt): static { $this->createdAt = $createdAt; return $this; }
}
