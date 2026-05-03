<?php

namespace App\Entity;

use App\Repository\PharmacyStockRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PharmacyStockRepository::class)]
#[ORM\Table(name: 'pharmacy_stocks')]
#[ORM\Index(columns: ['medication_normalized'], name: 'IDX_PHARMACY_STOCK_MEDICATION')]
class PharmacyStock
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Pharmacy::class)]
    #[ORM\JoinColumn(name: 'pharmacy_id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'Veuillez choisir une pharmacie.')]
    private ?Pharmacy $pharmacy = null;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank(message: 'Le medicament est obligatoire.')]
    #[Assert\Length(min: 2, max: 160)]
    private ?string $medicationName = null;

    #[ORM\Column(name: 'medication_normalized', length: 160)]
    private ?string $medicationNormalized = null;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100000, notInRangeMessage: 'La quantite doit etre entre {{ min }} et {{ max }}.')]
    private int $quantity = 0;

    #[ORM\Column(length: 60, nullable: true)]
    #[Assert\Length(max: 60)]
    private ?string $dosage = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    #[Assert\PositiveOrZero(message: 'Le prix doit etre positif.')]
    private ?float $price = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $updatedAt = null;

    public function __construct()
    {
        $this->updatedAt = new \DateTime();
    }

    public function getId(): ?int { return $this->id; }
    public function getPharmacy(): ?Pharmacy { return $this->pharmacy; }
    public function setPharmacy(?Pharmacy $pharmacy): static { $this->pharmacy = $pharmacy; return $this; }
    public function getMedicationName(): ?string { return $this->medicationName; }
    public function setMedicationName(?string $medicationName): static
    {
        $this->medicationName = $medicationName;
        $this->medicationNormalized = self::normalizeMedication((string) $medicationName);

        return $this;
    }
    public function getMedicationNormalized(): ?string { return $this->medicationNormalized; }
    public function setMedicationNormalized(?string $medicationNormalized): static { $this->medicationNormalized = $medicationNormalized; return $this; }
    public function getQuantity(): int { return $this->quantity; }
    public function setQuantity(int $quantity): static { $this->quantity = $quantity; return $this; }
    public function getDosage(): ?string { return $this->dosage; }
    public function setDosage(?string $dosage): static { $this->dosage = $dosage; return $this; }
    public function getPrice(): ?float { return $this->price; }
    public function setPrice(?float $price): static { $this->price = $price; return $this; }
    public function getUpdatedAt(): ?\DateTimeInterface { return $this->updatedAt; }
    public function setUpdatedAt(\DateTimeInterface $updatedAt): static { $this->updatedAt = $updatedAt; return $this; }

    public static function normalizeMedication(string $name): string
    {
        $normalized = mb_strtolower(trim($name));
        $normalized = str_replace(['é', 'è', 'ê', 'à', 'ù', 'î', 'ï', 'ô'], ['e', 'e', 'e', 'a', 'u', 'i', 'i', 'o'], $normalized);
        $normalized = preg_replace('/[^a-z0-9]+/', ' ', $normalized) ?? $normalized;

        return trim(preg_replace('/\s+/', ' ', $normalized) ?? $normalized);
    }
}
