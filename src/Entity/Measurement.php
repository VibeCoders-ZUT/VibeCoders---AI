<?php

namespace App\Entity;

use App\Repository\MeasurementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MeasurementRepository::class)]
#[ORM\Index(name: 'IDX_MEASUREMENT_DATE', columns: ['date'])]
class Measurement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'measurement.error.date_required')]
    private ?\DateTimeImmutable $date = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'measurement.error.must_be_positive')]
    private ?float $weight = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'measurement.error.must_be_positive')]
    private ?float $arm = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'measurement.error.must_be_positive')]
    private ?float $chest = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'measurement.error.must_be_positive')]
    private ?float $waist = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'measurement.error.must_be_positive')]
    private ?float $thigh = null;

    #[ORM\ManyToOne(inversedBy: 'measurements')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getWeight(): ?float
    {
        return $this->weight;
    }

    public function setWeight(?float $weight): static
    {
        $this->weight = $weight;

        return $this;
    }

    public function getArm(): ?float
    {
        return $this->arm;
    }

    public function setArm(?float $arm): static
    {
        $this->arm = $arm;

        return $this;
    }

    public function getChest(): ?float
    {
        return $this->chest;
    }

    public function setChest(?float $chest): static
    {
        $this->chest = $chest;

        return $this;
    }

    public function getWaist(): ?float
    {
        return $this->waist;
    }

    public function setWaist(?float $waist): static
    {
        $this->waist = $waist;

        return $this;
    }

    public function getThigh(): ?float
    {
        return $this->thigh;
    }

    public function setThigh(?float $thigh): static
    {
        $this->thigh = $thigh;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function hasAnyValue(): bool
    {
        return $this->weight !== null
            || $this->arm !== null
            || $this->chest !== null
            || $this->waist !== null
            || $this->thigh !== null;
    }
}
