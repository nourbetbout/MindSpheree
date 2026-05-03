<?php

namespace App\Entity;

use App\Repository\PharmacyOrderItemRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PharmacyOrderItemRepository::class)]
#[ORM\Table(name: 'pharmacy_order_items')]
class PharmacyOrderItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: PharmacyOrder::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'pharmacy_order_id', nullable: false, onDelete: 'CASCADE')]
    private ?PharmacyOrder $pharmacyOrder = null;

    #[ORM\Column(length: 160)]
    private ?string $medicineName = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $available = false;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $price = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function getId(): ?int { return $this->id; }
    public function getPharmacyOrder(): ?PharmacyOrder { return $this->pharmacyOrder; }
    public function setPharmacyOrder(?PharmacyOrder $pharmacyOrder): static { $this->pharmacyOrder = $pharmacyOrder; return $this; }
    public function getMedicineName(): ?string { return $this->medicineName; }
    public function setMedicineName(?string $medicineName): static { $this->medicineName = $medicineName; return $this; }
    public function isAvailable(): bool { return $this->available; }
    public function setAvailable(bool $available): static { $this->available = $available; return $this; }
    public function getPrice(): ?float { return $this->price; }
    public function setPrice(?float $price): static { $this->price = $price; return $this; }
    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $note): static { $this->note = $note; return $this; }
}
