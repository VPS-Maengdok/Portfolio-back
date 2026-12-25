<?php

namespace App\Service;

use App\DTO\I18n\SkillCategoryI18nDTO;
use App\DTO\SkillCategoryDTO;
use App\Entity\Locale;
use App\Entity\SkillCategory;
use App\Entity\SkillCategoryI18n;
use App\Repository\SkillCategoryI18nRepository;
use App\Repository\SkillCategoryRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class SkillCategoryService
{
    public function __construct(
        private readonly I18nService $i18nService,
        private readonly SkillCategoryRepository $skillCategoryRepository,
        private readonly SkillCategoryI18nRepository $skillCategoryI18nRepository,
        private readonly EntityManagerInterface $em
    ) {}

    public function create(SkillCategoryDTO $dto): SkillCategory
    {
        $this->assertUniqueCode($dto, null);

        $category = $this->hydrate(new SkillCategory(), $dto);
        $this->em->persist($category);

        $this->i18nService->setCollectionOnCreate(
            $category,
            $dto->i18n,
            fn () => new SkillCategoryI18n(),
            fn (SkillCategoryI18n $i18n, SkillCategoryI18nDTO $i18nDTO, Locale $locale) => $this->hydrateI18n($i18n, $i18nDTO, $locale)
        );

        $this->flush();

        return $category;
    }

    public function update(SkillCategory $category, SkillCategoryDTO $dto): SkillCategory
    {
        $this->assertUniqueCode($dto, $category);

        $this->i18nService->removeCollectionOnUpdate($category, $dto->i18n);
        $this->hydrate($category, $dto);
        $this->i18nService->setCollectionOnUpdate(
            $category,
            $dto->i18n,
            fn () => new SkillCategoryI18n(),
            fn (SkillCategoryI18n $i18n, SkillCategoryI18nDTO $i18nDTO, Locale $locale) => $this->hydrateI18n($i18n, $i18nDTO, $locale),
            'skillCategory',
            $this->skillCategoryI18nRepository
        );

        $this->flush();

        return $category;
    }

    public function delete(SkillCategory $category): void
    {
        $this->em->remove($category);
        $this->flush();
    }

    private function flush(): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $exception) {
            $message = $exception->getMessage();

            throw match (true) {
                str_contains($message, 'uniq_skill_category_code') => new ConflictHttpException('skill_category.duplicate_code', $exception),
                str_contains($message, 'uniq_skill_category_i18n_locale') => new ConflictHttpException('i18n.duplicate', $exception),
                default => $exception,
            };
        }
    }

    private function assertUniqueCode(SkillCategoryDTO $dto, ?SkillCategory $current): void
    {
        $existing = $this->skillCategoryRepository->findOneBy(['code' => $dto->code]);

        if ($existing !== null && $existing !== $current) {
            throw new ConflictHttpException('skill_category.duplicate_code');
        }
    }

    private function hydrate(SkillCategory $category, SkillCategoryDTO $dto): SkillCategory
    {
        return $category
            ->setCode($dto->code)
            ->setPosition($dto->position);
    }

    private function hydrateI18n(SkillCategoryI18n $i18n, SkillCategoryI18nDTO $dto, Locale $locale): SkillCategoryI18n
    {
        return $i18n
            ->setLabel($dto->label)
            ->setLocale($locale);
    }
}
