<?php

namespace App\Entity;

use App\Enum\VisaType;
use App\Repository\CountryRepository;
use App\Entity\Trait\TimestampableTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CountryRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Country
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $shortened = null;

    #[ORM\Column(length: 32, nullable: true, enumType: VisaType::class)]
    private ?VisaType $visaType = null;

    #[ORM\OneToMany(targetEntity: CountryI18n::class, mappedBy: 'country', cascade: ['persist'], orphanRemoval: true)]
    private Collection $i18n;

    #[ORM\OneToMany(targetEntity: School::class, mappedBy: 'country')]
    private Collection $schools;

    #[ORM\OneToMany(targetEntity: Company::class, mappedBy: 'country')]
    private Collection $companies;

    #[ORM\ManyToOne(inversedBy: 'visaAvailableFor')]
    private ?Curriculum $visaAvailability = null;

    #[ORM\ManyToOne(inversedBy: 'expectedCountry')]
    private ?Curriculum $expectedCountry = null;

    public function __construct()
    {
        $this->i18n = new ArrayCollection();
        $this->schools = new ArrayCollection();
        $this->companies = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getShortened(): ?string
    {
        return $this->shortened;
    }

    public function setShortened(string $shortened): static
    {
        $this->shortened = $shortened;

        return $this;
    }

    public function getVisaType(): ?VisaType
    {
        return $this->visaType;
    }

    public function setVisaType(?VisaType $visaType): static
    {
        $this->visaType = $visaType;

        return $this;
    }

    public function getI18n(): Collection
    {
        return $this->i18n;
    }

    public function addI18n(CountryI18n $i18n): static
    {
        if (!$this->i18n->contains($i18n)) {
            $this->i18n->add($i18n);
            $i18n->setCountry($this);
        }

        return $this;
    }

    public function removeI18n(CountryI18n $i18n): static
    {
        if ($this->i18n->removeElement($i18n)) {
            if ($i18n->getCountry() === $this) {
                $i18n->setCountry(null);
            }
        }

        return $this;
    }

    public function getSchools(): Collection
    {
        return $this->schools;
    }

    public function addSchool(School $school): static
    {
        if (!$this->schools->contains($school)) {
            $this->schools->add($school);
            $school->setCountry($this);
        }

        return $this;
    }

    public function removeSchool(School $school): static
    {
        if ($this->schools->removeElement($school)) {
            if ($school->getCountry() === $this) {
                $school->setCountry(null);
            }
        }

        return $this;
    }

    public function getCompanies(): Collection
    {
        return $this->companies;
    }

    public function addCompany(Company $company): static
    {
        if (!$this->companies->contains($company)) {
            $this->companies->add($company);
            $company->setCountry($this);
        }

        return $this;
    }

    public function removeCompany(Company $company): static
    {
        if ($this->companies->removeElement($company)) {
            if ($company->getCountry() === $this) {
                $company->setCountry(null);
            }
        }

        return $this;
    }

    public function getVisaAvailability(): ?Curriculum
    {
        return $this->visaAvailability;
    }

    public function setVisaAvailability(?Curriculum $visaAvailability): static
    {
        $this->visaAvailability = $visaAvailability;

        return $this;
    }

    public function getExpectedCountry(): ?Curriculum
    {
        return $this->expectedCountry;
    }

    public function setExpectedCountry(?Curriculum $expectedCountry): static
    {
        $this->expectedCountry = $expectedCountry;

        return $this;
    }
}
