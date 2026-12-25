<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Repository\SkillCategoryI18nRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SkillCategoryI18nRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_skill_category_i18n_locale', columns: ['skill_category_id', 'locale_id'])]
#[ORM\HasLifecycleCallbacks]
class SkillCategoryI18n
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $label = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Locale $locale = null;

    #[ORM\ManyToOne(inversedBy: 'i18n')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?SkillCategory $skillCategory = null;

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

    public function getLocale(): ?Locale
    {
        return $this->locale;
    }

    public function setLocale(?Locale $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getSkillCategory(): ?SkillCategory
    {
        return $this->skillCategory;
    }

    public function setSkillCategory(?SkillCategory $skillCategory): static
    {
        $this->skillCategory = $skillCategory;

        return $this;
    }
}
