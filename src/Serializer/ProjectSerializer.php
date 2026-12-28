<?php

namespace App\Serializer;

use App\Entity\Project;
use Doctrine\Common\Collections\Collection;

final class ProjectSerializer extends Serializer
{
    public function __construct(
        private readonly CompanySerializer $companySerializer,
        private readonly SchoolSerializer $schoolSerializer,
        private readonly StatusSerializer $statusSerializer,
        private readonly SkillSerializer $skillSerializer,
        private readonly TechnologySerializer $technologySerializer,
        private readonly TagSerializer $tagSerializer,
        private readonly LinkSerializer $linkSerializer,
        private readonly PictureSerializer $pictureSerializer,
    ) {}

    public function list(
        array $projects,
        ?string $format = 'list',
        ?int $localeId = null,
    ): array {
        return array_map(function ($project) use ($format, $localeId) {
            return $this->details($project, format: $format, localeId: $localeId);
        }, $projects);
    }

    public function details(
        Project $project,
        ?bool $everyLocale = false,
        ?string $format = 'details',
        ?int $localeId = null,
        ?array $alternates = null,
    ): array {
        $payload = [
            'id' => $project->getId(),
            'isHidden' => $project->isHidden(),
            'isExample' => $project->isExample(),
            'isCompanyVisible' => $project->isCompanyVisible(),
            'isSchoolVisible' => $project->isSchoolVisible(),
            'i18n' => $everyLocale ?
                $this->getI18n($project->getI18n(), 'admin') :
                $this->getI18n($project->getI18n(), $format, $localeId),
            'company' => $this->visibleRelation($project->getCompany(), $project->isCompanyVisible(), (bool) $everyLocale, fn ($company) => $this->companySerializer->details($company)),
            'school' => $this->visibleRelation($project->getSchool(), $project->isSchoolVisible(), (bool) $everyLocale, fn ($school) => $this->schoolSerializer->details($school)),
            'status' => $project->getStatus()
                ? $this->statusSerializer->details($project->getStatus(), false, $localeId)
                : null,
            'skill' => $project->getSkill()
                ? $this->skillSerializer->list($project->getSkill()->toArray(), $localeId)
                : [],
            'technology' => $project->getTechnology()
                ? $this->technologySerializer->list($project->getTechnology()->toArray())
                : [],
            'tag' => $project->getTag()
                ? $this->tagSerializer->list($project->getTag()->toArray(), $localeId)
                : [],
            'picture' => $project->getPicture() ? $this->pictureSerializer->list($project->getPicture()->toArray(), $localeId) : [],
            'link' => $project->getLink()
                ? $this->linkSerializer->list($project->getLink()->toArray(), $localeId)
                : [],
            'creationDate' => $project->getCreationDate() ? $project->getCreationDate()->format('Y-m-d') : null,
            'curriculum' => $project?->getCurriculum()?->getId(),
        ];

        if ($everyLocale) {
            $payload['durationWeeks'] = $project->getDurationWeeks();
        } elseif ($format === 'list') {
            $payload['hasCaseStudy'] = $this->caseStudy($project, $localeId) !== null;
        } elseif ($format !== 'cv') {
            $payload['caseStudy'] = $this->caseStudy($project, $localeId);
        }

        if ($alternates !== null) {
            $payload['alternates'] = $alternates;
        }

        return $payload;
    }

    public function create(Project $project): array
    {
        return $this->details($project, true);
    }

    public function update(Project $project): array
    {
        return $this->details($project, true);
    }

    private function caseStudy(Project $project, ?int $localeId): ?array
    {
        $translation = $this->first18nWithLocale($project->getI18n(), $localeId);

        $durationWeeks = $project->getDurationWeeks();
        $texts = [
            'problem' => $translation?->getProblem(),
            'solution' => $translation?->getSolution(),
            'result' => $translation?->getResult(),
            'role' => $translation?->getRole(),
        ];

        $hasText = array_filter($texts, fn ($value): bool => $this->hasDisplayableText($value)) !== [];

        if (!$hasText && !(is_int($durationWeeks) && $durationWeeks > 0)) {
            return null;
        }

        return ['durationWeeks' => $durationWeeks] + $texts;
    }

    private function hasDisplayableText(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        return preg_match('/\A[\x{0009}-\x{000D}\x{0020}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]*\z/u', $value) !== 1;
    }

    private function getI18n(Collection $i18n, string $format, ?int $localeId = null): array
    {
        return match ($format) {
            'list' => $this->i18n($i18n, ['shortDescription', 'slug', 'companySector']),
            'details' => $this->i18n($i18n, ['description', 'shortDescription', 'slug', 'companySector']),
            'cv' => $this->i18n($i18n, ['cvDescription', 'slug', 'companySector']),
            'admin' => $this->i18nComplete($i18n->toArray(), ['description', 'shortDescription', 'cvDescription', 'slug', 'problem', 'solution', 'result', 'role', 'companySector'])
        };
    }
}
