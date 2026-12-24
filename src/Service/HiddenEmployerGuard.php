<?php

namespace App\Service;

use App\Entity\Curriculum;
use App\Entity\Experience;
use App\Entity\Link;
use App\Entity\Project;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class HiddenEmployerGuard
{
    public function assertExperience(Experience $experience): void
    {
        if ($experience->isCompanyVisible()) {
            return;
        }

        $texts = [];
        foreach ($experience->getI18n() as $i18n) {
            array_push($texts, $i18n->getLabel(), $i18n->getSlug(), $i18n->getDescription(), $i18n->getCompanySector());
        }

        if ($this->leaks($experience->getCompany()?->getLabel(), $texts)) {
            throw new UnprocessableEntityHttpException('hidden_employer.company_name_leak');
        }
    }

    public function assertProject(Project $project): void
    {
        $texts = [];
        foreach ($project->getI18n() as $i18n) {
            array_push(
                $texts,
                $i18n->getLabel(),
                $i18n->getSlug(),
                $i18n->getDescription(),
                $i18n->getShortDescription(),
                $i18n->getCvDescription(),
                $i18n->getProblem(),
                $i18n->getSolution(),
                $i18n->getResult(),
                $i18n->getRole(),
                $i18n->getCompanySector()
            );
        }

        foreach ($project->getLink() as $link) {
            array_push($texts, $link->getUrl(), $link->getRepositoryUrl());
            foreach ($link->getI18n() as $linkI18n) {
                $texts[] = $linkI18n->getLabel();
            }
        }

        if (!$project->isCompanyVisible() && $this->leaks($project->getCompany()?->getLabel(), $texts)) {
            throw new UnprocessableEntityHttpException('hidden_employer.company_name_leak');
        }

        if (!$project->isSchoolVisible() && $this->leaks($project->getSchool()?->getLabel(), $texts)) {
            throw new UnprocessableEntityHttpException('hidden_employer.school_name_leak');
        }
    }

    public function assertLink(Link $link): void
    {
        $project = $link->getProject();

        if ($project === null) {
            return;
        }

        $texts = [$link->getUrl(), $link->getRepositoryUrl()];
        foreach ($link->getI18n() as $i18n) {
            $texts[] = $i18n->getLabel();
        }

        if (!$project->isCompanyVisible() && $this->leaks($project->getCompany()?->getLabel(), $texts)) {
            throw new UnprocessableEntityHttpException('hidden_employer.company_name_leak');
        }

        if (!$project->isSchoolVisible() && $this->leaks($project->getSchool()?->getLabel(), $texts)) {
            throw new UnprocessableEntityHttpException('hidden_employer.school_name_leak');
        }
    }

    public function assertCurriculum(Curriculum $curriculum): void
    {
        $texts = [$curriculum->getFreelanceCompanyName()];
        $companies = [];
        $schools = [];

        foreach ($curriculum->getExperience() as $experience) {
            if (!$experience->isCompanyVisible()) {
                $companies[] = $experience->getCompany()?->getLabel();
            }
        }

        foreach ($curriculum->getProject() as $project) {
            if (!$project->isCompanyVisible()) {
                $companies[] = $project->getCompany()?->getLabel();
            }
            if (!$project->isSchoolVisible()) {
                $schools[] = $project->getSchool()?->getLabel();
            }
        }

        foreach ($companies as $name) {
            if ($this->leaks($name, $texts)) {
                throw new UnprocessableEntityHttpException('hidden_employer.company_name_leak');
            }
        }

        foreach ($schools as $name) {
            if ($this->leaks($name, $texts)) {
                throw new UnprocessableEntityHttpException('hidden_employer.school_name_leak');
            }
        }
    }

    private function leaks(?string $name, array $texts): bool
    {
        $name = $name === null ? '' : trim($name);

        if ($name === '') {
            return false;
        }

        foreach ($texts as $text) {
            if (is_string($text) && $text !== '' && mb_stripos($text, $name) !== false) {
                return true;
            }
        }

        return false;
    }
}
