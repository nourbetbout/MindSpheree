<?php

namespace App\Entity;

use App\Repository\PrescriptionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PrescriptionRepository::class)]
#[ORM\Table(name: 'prescriptions')]
class Prescription
{
    public const STATUS_PRESCRIPTION_CREATED = 'PRESCRIPTION_CREATED';
    public const STATUS_SENT_TO_PATIENT = 'SENT_TO_PATIENT';
    public const STATUS_SENT_TO_PARTNER_PHARMACY = 'SENT_TO_PARTNER_PHARMACY';
    public const STATUS_CANCELLED = 'CANCELLED';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'patient_id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'Veuillez choisir un citoyen.')]
    private ?User $patient = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'doctor_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $doctor = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Le contenu de l ordonnance est obligatoire.')]
    #[Assert\Length(min: 3, max: 5000, minMessage: 'Ajoutez au moins le nom d un medicament.', maxMessage: 'L ordonnance ne doit pas depasser {{ limit }} caracteres.')]
    private ?string $content = null;

    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80)]
    private ?string $diagnosticContext = null;

    #[ORM\Column(length: 40)]
    private string $status = self::STATUS_PRESCRIPTION_CREATED;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $medications = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $aiSummary = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $instructions = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $doctorSignature = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $pdfPath = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $expiresAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->expiresAt = (new \DateTime())->modify('+30 days');
    }

    public function getId(): ?int { return $this->id; }
    public function getPatient(): ?User { return $this->patient; }
    public function setPatient(?User $patient): static { $this->patient = $patient; return $this; }
    public function getDoctor(): ?User { return $this->doctor; }
    public function setDoctor(?User $doctor): static { $this->doctor = $doctor; return $this; }
    public function getContent(): ?string { return $this->content; }
    public function setContent(?string $content): static { $this->content = $content; return $this; }
    public function getDiagnosticContext(): ?string { return $this->diagnosticContext; }
    public function setDiagnosticContext(?string $diagnosticContext): static { $this->diagnosticContext = $diagnosticContext; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): static { $this->status = $status; return $this; }
    public function getMedications(): ?array { return $this->medications; }
    public function setMedications(?array $medications): static { $this->medications = $medications; return $this; }
    public function getAiSummary(): ?string { return $this->aiSummary; }
    public function setAiSummary(?string $aiSummary): static { $this->aiSummary = $aiSummary; return $this; }
    public function getInstructions(): ?string { return $this->instructions; }
    public function setInstructions(?string $instructions): static { $this->instructions = $instructions; return $this; }
    public function getDoctorSignature(): ?string { return $this->doctorSignature; }
    public function setDoctorSignature(?string $doctorSignature): static { $this->doctorSignature = $doctorSignature; return $this; }
    public function getPdfPath(): ?string { return $this->pdfPath; }
    public function setPdfPath(?string $pdfPath): static { $this->pdfPath = $pdfPath; return $this; }
    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function setCreatedAt(\DateTimeInterface $createdAt): static { $this->createdAt = $createdAt; return $this; }
    public function getExpiresAt(): ?\DateTimeInterface { return $this->expiresAt; }
    public function setExpiresAt(?\DateTimeInterface $expiresAt): static { $this->expiresAt = $expiresAt; return $this; }
}
