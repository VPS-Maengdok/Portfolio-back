<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Repository\SkillCategoryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SkillCategoryRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_skill_category_code', columns: ['code'])]
#[ORM\HasLifecycleCallbacks]
class SkillCategory
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64)]
    private ?string $code = null;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\OneToMany(targetEntity: SkillCategoryI18n::class, mappedBy: 'skillCategory', cascade: ['persist'], orphanRemoval: true)]
    private Collection $i18n;

    #[ORM\OneToMany(targetEntity: Skill::class, mappedBy: 'category')]
    private Collection $skills;

    public function __construct()
    {
        $this->i18n = new ArrayCollection();
        $this->skills = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function addI18n(SkillCategoryI18n $i18n): static
    {
        if (!$this->i18n->contains($i18n)) {
            $this->i18n->add($i18n);
            $i18n->setSkillCategory($this);
        }

        return $this;
    }

    public function removeI18n(SkillCategoryI18n $i18n): static
    {
        if ($this->i18n->removeElement($i18n)) {
            if ($i18n->getSkillCategory() === $this) {
                $i18n->setSkillCategory(null);
            }
        }

        return $this;
    }

    public function getSkills(): Collection
    {
        return $this->skills;
    }
}
