<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Repository\ServiceOfferRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ServiceOfferRepository::class)]
#[ORM\HasLifecycleCallbacks]
class ServiceOffer
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $priceFrom = 0;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $period = null;

    #[ORM\Column]
    private bool $isHighlighted = false;

    #[ORM\Column]
    private bool $isExample = false;

    #[ORM\Column]
    private bool $isActive = true;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\OneToMany(targetEntity: ServiceOfferI18n::class, mappedBy: 'serviceOffer', cascade: ['persist'], orphanRemoval: true)]
    private Collection $i18n;

    public function __construct()
    {
        $this->i18n = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPriceFrom(): int
    {
        return $this->priceFrom;
    }

    public function setPriceFrom(int $priceFrom): static
    {
        $this->priceFrom = $priceFrom;

        return $this;
    }

    public function getPeriod(): ?string
    {
        return $this->period;
    }

    public function setPeriod(?string $period): static
    {
        $this->period = $period;

        return $this;
    }

    public function isHighlighted(): bool
    {
        return $this->isHighlighted;
    }

    public function setIsHighlighted(bool $isHighlighted): static
    {
        $this->isHighlighted = $isHighlighted;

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

    public function addI18n(ServiceOfferI18n $i18n): static
    {
        if (!$this->i18n->contains($i18n)) {
            $this->i18n->add($i18n);
            $i18n->setServiceOffer($this);
        }

        return $this;
    }

    public function removeI18n(ServiceOfferI18n $i18n): static
    {
        if ($this->i18n->removeElement($i18n)) {
            if ($i18n->getServiceOffer() === $this) {
                $i18n->setServiceOffer(null);
            }
        }

        return $this;
    }
}
