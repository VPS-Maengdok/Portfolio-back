<?php

namespace App\Serializer;

use App\Entity\SkillCategory;

final class SkillCategorySerializer extends Serializer
{
    public function list(array $categories, ?int $localeId = null): array
    {
        return array_map(fn (SkillCategory $category) => $this->details($category, false, $localeId), $categories);
    }

    public function details(SkillCategory $category, ?bool $everyLocale = false, ?int $localeId = null): array
    {
        return [
            'id' => $category->getId(),
            'code' => $category->getCode(),
            'position' => $category->getPosition(),
            'i18n' => $everyLocale ?
                $this->i18nComplete($category->getI18n()->toArray()) :
                $this->i18n($category->getI18n(), [], $localeId),
        ];
    }

    public function create(SkillCategory $category): array
    {
        return $this->details($category, true);
    }

    public function update(SkillCategory $category): array
    {
        return $this->details($category, true);
    }
}
