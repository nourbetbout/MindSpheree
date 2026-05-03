<?php

namespace App\Entity;

use App\Repository\PharmacyOrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PharmacyOrderRepository::class)]
#[ORM\Table(name: 'pharmacy_orders')]
class PharmacyOrder
{
    public const STATUS_SENT_TO_PHARMACY = 'SENT_TO_PHARMACY';
    public const STATUS_SENT_TO_PARTNER_PHARMACY = 'SENT_TO_PARTNER_PHARMACY';
    public const STATUS_ACCEPTED_BY_PHARMACY = 'ACCEPTED_BY_PHARMACY';
    public const STATUS_REFUSED_BY_PHARMACY = 'REFUSED_BY_PHARMACY';
    public const STATUS_MEDICATION_UNAVAILABLE = 'MEDICATION_UNAVAILABLE';
    public const STATUS_ALTERNATIVE_PROPOSED = 'ALTERNATIVE_PROPOSED';
    public const STATUS_PREPARING = 'PREPARING';
    public const STATUS_READY_FOR_PICKUP = 'READY_FOR_PICKUP';
    public const STATUS_OUT_FOR_DELIVERY = 'OUT_FOR_DELIVERY';
    public const STATUS_DELIVERED = 'DELIVERED';
    public const STATUS_CANCELLED = 'CANCELLED';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Prescription::class)]
    #[ORM\JoinColumn(name: 'prescription_id', nullable: false, onDelete: 'CASCADE')]
    private ?Prescription $prescription = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'patient_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $patient = null;

    #[ORM\ManyToOne(targetEntity: Pharmacy::class)]
    #[ORM\JoinColumn(name: 'pharmacy_id', nullable: false, onDelete: 'CASCADE')]
    private ?Pharmacy $pharmacy = null;

    #[ORM\Column(length: 40)]
    private string $status = self::STATUS_SENT_TO_PARTNER_PHARMACY;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $deliveryType = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $deliveryAddress = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $city = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $deliveryNotes = null;

    #[ORM\Column(length: 40)]
    private string $paymentMethod = 'CASH_ON_DELIVERY';

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $totalPrice = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $deliveryFee = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $estimatedTime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $patientConsentAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $pharmacyNote = null;

    /** @var Collection<int, PharmacyOrderItem> */
    #[ORM\OneToMany(mappedBy: 'pharmacyOrder', targetEntity: PharmacyOrderItem::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $items;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->patientConsentAt = new \DateTime();
        $this->items = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getPrescription(): ?Prescription { return $this->prescription; }
    public function setPrescription(?Prescription $prescription): static { $this->prescription = $prescription; return $this; }
    public function getPatient(): ?User { return $this->patient; }
    public function setPatient(?User $patient): static { $this->patient = $patient; return $this; }
    public function getPharmacy(): ?Pharmacy { return $this->pharmacy; }
    public function setPharmacy(?Pharmacy $pharmacy): static { $this->pharmacy = $pharmacy; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): static { $this->status = $status; $this->updatedAt = new \DateTime(); return $this; }
    public function getDeliveryType(): ?string { return $this->deliveryType; }
    public function setDeliveryType(?string $deliveryType): static { $this->deliveryType = $deliveryType; return $this; }
    public function getDeliveryAddress(): ?string { return $this->deliveryAddress; }
    public function setDeliveryAddress(?string $deliveryAddress): static { $this->deliveryAddress = $deliveryAddress; return $this; }
    public function getCity(): ?string { return $this->city; }
    public function setCity(?string $city): static { $this->city = $city; return $this; }
    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $phone): static { $this->phone = $phone; return $this; }
    public function getDeliveryNotes(): ?string { return $this->deliveryNotes; }
    public function setDeliveryNotes(?string $deliveryNotes): static { $this->deliveryNotes = $deliveryNotes; return $this; }
    public function getPaymentMethod(): string { return $this->paymentMethod; }
    public function setPaymentMethod(string $paymentMethod): static { $this->paymentMethod = $paymentMethod; return $this; }
    public function getTotalPrice(): ?float { return $this->totalPrice; }
    public function setTotalPrice(?float $totalPrice): static { $this->totalPrice = $totalPrice; return $this; }
    public function getDeliveryFee(): ?float { return $this->deliveryFee; }
    public function setDeliveryFee(?float $deliveryFee): static { $this->deliveryFee = $deliveryFee; return $this; }
    public function getEstimatedTime(): ?string { return $this->estimatedTime; }
    public function setEstimatedTime(?string $estimatedTime): static { $this->estimatedTime = $estimatedTime; return $this; }
    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function getUpdatedAt(): ?\DateTimeInterface { return $this->updatedAt; }
    public function getPatientConsentAt(): ?\DateTimeInterface { return $this->patientConsentAt; }
    public function getPharmacyNote(): ?string { return $this->pharmacyNote; }
    public function setPharmacyNote(?string $pharmacyNote): static { $this->pharmacyNote = $pharmacyNote; return $this; }

    /** @return Collection<int, PharmacyOrderItem> */
    public function getItems(): Collection { return $this->items; }
    public function addItem(PharmacyOrderItem $item): static
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
            $item->setPharmacyOrder($this);
        }

        return $this;
    }
}
