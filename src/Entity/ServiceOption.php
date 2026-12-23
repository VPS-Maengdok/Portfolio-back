<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Enum\ServiceOptionKind;
use App\Repository\ServiceOptionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ServiceOptionRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_service_option_kind_code', columns: ['kind', 'code'])]
#[ORM\HasLifecycleCallbacks]
class ServiceOption
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16, enumType: ServiceOptionKind::class)]
    private ?ServiceOptionKind $kind = null;

    #[ORM\Column(length: 64)]
    private ?string $code = null;

    #[ORM\Column(nullable: true)]
    private ?int $price = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    private ?string $weeks = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 4, scale: 2, nullable: true)]
    private ?string $multiplier = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 4, scale: 2, nullable: true)]
    private ?string $weeksFactor = null;

    #[ORM\Column]
    private bool $isExample = false;

    #[ORM\Column]
    private bool $isActive = true;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\OneToMany(targetEntity: ServiceOptionI18n::class, mappedBy: 'serviceOption', cascade: ['persist'], orphanRemoval: true)]
    private Collection $i18n;

    public function __construct()
    {
        $this->i18n = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKind(): ?ServiceOptionKind
    {
        return $this->kind;
    }

    public function setKind(ServiceOptionKind $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }

    public function getPrice(): ?int
    {
        return $this->price;
    }

    public function setPrice(?int $price): static
    {
        $this->price = $price;

        return $this;
    }

    public function getWeeks(): ?string
    {
        return $this->weeks;
    }

    public function setWeeks(?string $weeks): static
    {
        $this->weeks = $weeks;

        return $this;
    }

    public function getMultiplier(): ?string
    {
        return $this->multiplier;
    }

    public function setMultiplier(?string $multiplier): static
    {
        $this->multiplier = $multiplier;

        return $this;
    }

    public function getWeeksFactor(): ?string
    {
        return $this->weeksFactor;
    }

    public function setWeeksFactor(?string $weeksFactor): static
    {
        $this->weeksFactor = $weeksFactor;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function isExample(): bool
    {
        return $this->isExample;
    }

    public function setIsExample(bool $isExample): static
    {
        $this->isExample = $isExample;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getI18n(): Collection
    {
        return $this->i18n;
    }

    public function addI18n(ServiceOptionI18n $i18n): static
    {
        if (!$this->i18n->contains($i18n)) {
            $this->i18n->add($i18n);
            $i18n->setServiceOption($this);
        }

        return $this;
    }

    public function removeI18n(ServiceOptionI18n $i18n): static
    {
        if ($this->i18n->removeElement($i18n)) {
            if ($i18n->getServiceOption() === $this) {
                $i18n->setServiceOption(null);
            }
        }

        return $this;
    }
}
