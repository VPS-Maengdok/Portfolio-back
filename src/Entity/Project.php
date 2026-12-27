<?php

namespace App\Entity;

use App\Repository\ProjectRepository;
use App\Entity\Trait\TimestampableTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Project
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $creationDate = null;

    #[ORM\Column]
    private ?bool $isHidden = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $isExample = false;

    #[ORM\Column(options: ['default' => true])]
    private bool $isCompanyVisible = true;

    #[ORM\Column(options: ['default' => true])]
    private bool $isSchoolVisible = true;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $durationWeeks = null;

    #[ORM\ManyToMany(targetEntity: Technology::class, inversedBy: 'projects')]
    private Collection $technology;

    #[ORM\ManyToMany(targetEntity: Tag::class, inversedBy: 'projects')]
    private Collection $tag;

    #[ORM\ManyToOne(inversedBy: 'projects')]
    private ?Status $status = null;

    #[ORM\OneToMany(targetEntity: Picture::class, mappedBy: 'project')]
    private Collection $picture;

    #[ORM\ManyToMany(targetEntity: Skill::class, inversedBy: 'projects')]
    private Collection $skill;

    #[ORM\ManyToOne(inversedBy: 'projects')]
    private ?Company $company = null;

    #[ORM\ManyToOne(inversedBy: 'projects')]
    private ?School $school = null;

    #[ORM\OneToMany(targetEntity: Link::class, mappedBy: 'project')]
    private Collection $link;

    #[ORM\OneToMany(targetEntity: ProjectI18n::class, mappedBy: 'project', cascade: ['persist'], orphanRemoval: true)]
    private Collection $i18n;

    #[ORM\ManyToOne(inversedBy: 'project')]
    private ?Curriculum $curriculum = null;

    public function __construct()
    {
        $this->technology = new ArrayCollection();
        $this->tag = new ArrayCollection();
        $this->picture = new ArrayCollection();
        $this->skill = new ArrayCollection();
        $this->link = new ArrayCollection();
        $this->i18n = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreationDate(): ?\DateTimeImmutable
    {
        return $this->creationDate;
    }

    public function setCreationDate(?\DateTimeImmutable $creationDate): static
    {
        $this->creationDate = $creationDate;

        return $this;
    }

    public function getDurationWeeks(): ?int
    {
        return $this->durationWeeks;
    }

    public function setDurationWeeks(?int $durationWeeks): static
    {
        $this->durationWeeks = $durationWeeks;

        return $this;
    }

    public function isHidden(): ?bool
    {
        return $this->isHidden;
    }

    public function setIsHidden(bool $isHidden): static
    {
        $this->isHidden = $isHidden;

        return $this;
    }

    public function getTechnology(): Collection
    {
        return $this->technology;
    }

    public function addTechnology(Technology $technology): static
    {
        if (!$this->technology->contains($technology)) {
            $this->technology->add($technology);
        }

        return $this;
    }

    public function removeTechnology(Technology $technology): static
    {
        $this->technology->removeElement($technology);

        return $this;
    }

    public function getTag(): Collection
    {
        return $this->tag;
    }

    public function addTag(Tag $tag): static
    {
        if (!$this->tag->contains($tag)) {
            $this->tag->add($tag);
        }

        return $this;
    }

    public function removeTag(Tag $tag): static
    {
        $this->tag->removeElement($tag);

        return $this;
    }

    public function getStatus(): ?Status
    {
        return $this->status;
    }

    public function setStatus(?Status $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getPicture(): Collection
    {
        return $this->picture;
    }

    public function addPicture(Picture $picture): static
    {
        if (!$this->picture->contains($picture)) {
            $this->picture->add($picture);
            $picture->setProject($this);
        }

        return $this;
    }

    public function removePicture(Picture $picture): static
    {
        if ($this->picture->removeElement($picture)) {
            if ($picture->getProject() === $this) {
                $picture->setProject(null);
            }
        }

        return $this;
    }

    public function getSkill(): Collection
    {
        return $this->skill;
    }

    public function addSkill(Skill $skill): static
    {
        if (!$this->skill->contains($skill)) {
            $this->skill->add($skill);
        }

        return $this;
    }

    public function removeSkill(Skill $skill): static
    {
        $this->skill->removeElement($skill);

        return $this;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function setCompany(?Company $company): static
    {
        $this->company = $company;

        return $this;
    }

    public function getSchool(): ?School
    {
        return $this->school;
    }

    public function setSchool(?School $school): static
    {
        $this->school = $school;

        return $this;
    }

    public function getLink(): Collection
    {
        return $this->link;
    }

    public function addLink(Link $link): static
    {
        if (!$this->link->contains($link)) {
            $this->link->add($link);
            $link->setProject($this);
        }

        return $this;
    }

    public function removeLink(Link $link): static
    {
        if ($this->link->removeElement($link)) {
            if ($link->getProject() === $this) {
                $link->setProject(null);
            }
        }

        return $this;
    }

    public function getI18n(): Collection
    {
        return $this->i18n;
    }

    public function addI18n(ProjectI18n $i18n): static
    {
        if (!$this->i18n->contains($i18n)) {
            $this->i18n->add($i18n);
            $i18n->setProject($this);
        }

        return $this;
    }

    public function removeI18n(ProjectI18n $i18n): static
    {
        if ($this->i18n->removeElement($i18n)) {
            if ($i18n->getProject() === $this) {
                $i18n->setProject(null);
            }
        }

        return $this;
    }

    public function getCurriculum(): ?Curriculum
    {
        return $this->curriculum;
    }

    public function setCurriculum(?Curriculum $curriculum): static
    {
        $this->curriculum = $curriculum;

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

    public function isCompanyVisible(): bool
    {
        return $this->isCompanyVisible;
    }

    public function setIsCompanyVisible(bool $isCompanyVisible): static
    {
        $this->isCompanyVisible = $isCompanyVisible;

        return $this;
    }

    public function isSchoolVisible(): bool
    {
        return $this->isSchoolVisible;
    }

    public function setIsSchoolVisible(bool $isSchoolVisible): static
    {
        $this->isSchoolVisible = $isSchoolVisible;

        return $this;
    }
}
