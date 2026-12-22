<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Repository\ServiceOptionI18nRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ServiceOptionI18nRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_service_option_i18n_locale', columns: ['service_option_id', 'locale_id'])]
#[ORM\HasLifecycleCallbacks]
class ServiceOptionI18n
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $label = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Locale $locale = null;

    #[ORM\ManyToOne(inversedBy: 'i18n')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?ServiceOption $serviceOption = null;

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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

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

    public function getServiceOption(): ?ServiceOption
    {
        return $this->serviceOption;
    }

    public function setServiceOption(?ServiceOption $serviceOption): static
    {
        $this->serviceOption = $serviceOption;

        return $this;
    }
}
