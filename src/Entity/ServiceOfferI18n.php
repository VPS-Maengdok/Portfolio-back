<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Repository\ServiceOfferI18nRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ServiceOfferI18nRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_service_offer_i18n_locale', columns: ['service_offer_id', 'locale_id'])]
#[ORM\HasLifecycleCallbacks]
class ServiceOfferI18n
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $label = null;

    #[ORM\Column(type: Types::JSON)]
    private array $items = [];

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Locale $locale = null;

    #[ORM\ManyToOne(inversedBy: 'i18n')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?ServiceOffer $serviceOffer = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getItems(): array
    {
        return $this->items;
    }

    public function setItems(array $items): static
    {
        $this->items = array_values($items);

        return $this;
    }

    public function getLocale(): ?Locale
    {
        return $this->locale;
    }

    public function setLocale(?Locale $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getServiceOffer(): ?ServiceOffer
    {
        return $this->serviceOffer;
    }

    public function setServiceOffer(?ServiceOffer $serviceOffer): static
    {
        $this->serviceOffer = $serviceOffer;

        return $this;
    }
}
