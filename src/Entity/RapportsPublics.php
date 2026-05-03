<?php

namespace App\Entity;

use App\Repository\RapportsPublicsRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RapportsPublicsRepository::class)]
#[ORM\Table(name: 'rapports_publics')]
class RapportsPublics
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'date', type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $date = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $resume = null;

    #[ORM\Column(name: 'tendances', type: Types::TEXT, nullable: true)]
    private ?string $tendancesRaw = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $recommandations = null;

    public function __construct()
    {
        $this->date = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): ?\DateTimeInterface
    {
        return $this->date;
    }

    public function setDate(\DateTimeInterface $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getResume(): ?string
    {
        return $this->resume;
    }

    public function setResume(?string $resume): static
    {
        $this->resume = $resume;

        return $this;
    }

    public function getTendances(): array
    {
        if ($this->tendancesRaw === null || trim($this->tendancesRaw) === '') {
            return [];
        }

        $decoded = json_decode($this->tendancesRaw, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function setTendances(array|string|null $tendances): static
    {
        if (is_array($tendances)) {
            $this->tendancesRaw = json_encode($tendances, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $this->tendancesRaw = $tendances;
        }

        return $this;
    }

    public function getTendancesRaw(): ?string
    {
        return $this->tendancesRaw;
    }

    public function getRecommandations(): ?string
    {
        return $this->recommandations;
    }

    public function setRecommandations(?string $recommandations): static
    {
        $this->recommandations = $recommandations;

        return $this;
    }
}
