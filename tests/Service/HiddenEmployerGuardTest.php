<?php

namespace App\Tests\Service;

use App\Entity\Company;
use App\Entity\Experience;
use App\Entity\ExperienceI18n;
use App\Entity\Link;
use App\Entity\Locale;
use App\Entity\Project;
use App\Entity\ProjectI18n;
use App\Entity\School;
use App\Service\HiddenEmployerGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class HiddenEmployerGuardTest extends TestCase
{
    private function experience(bool $visible, string $description, string $slug = 'developer'): Experience
    {
        $experience = (new Experience())->setIsCompanyVisible($visible)->setCompany((new Company())->setLabel('Zorgblat Industries'));
        $experience->addI18n((new ExperienceI18n())->setLabel('Developer')->setSlug($slug)->setDescription($description)->setLocale(new Locale()));

        return $experience;
    }

    private function project(bool $companyVisible = false, bool $schoolVisible = false, string $text = 'Neutral text', ?Link $link = null): Project
    {
        $project = (new Project())
            ->setIsCompanyVisible($companyVisible)
            ->setIsSchoolVisible($schoolVisible)
            ->setCompany((new Company())->setLabel('Zorgblat Industries'))
            ->setSchool((new School())->setLabel('Quuxville Institute'));
        $project->addI18n((new ProjectI18n())->setLabel('Label')->setSlug('label')->setDescription($text)->setLocale(new Locale()));

        if ($link !== null) {
            $project->addLink($link);
        }

        return $project;
    }

    private function assertRefused(callable $check, string $key): void
    {
        try {
            $check();
            self::fail('The write must be refused');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertSame($key, $exception->getMessage());
        }
    }

    public function testNameInADescriptionIsRefusedIgnoringTheCase(): void
    {
        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertExperience($this->experience(false, 'Worked at ZORGBLAT industries on tools')), 'hidden_employer.company_name_leak');
    }

    public function testNameInASlugIsRefused(): void
    {
        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertExperience($this->experience(false, 'Neutral', 'developer-zorgblat industries')), 'hidden_employer.company_name_leak');
    }

    public function testVisibleCompanyMayBeNamed(): void
    {
        (new HiddenEmployerGuard())->assertExperience($this->experience(true, 'Worked at Zorgblat Industries'));

        self::assertTrue(true);
    }

    public function testNeutralTextIsAccepted(): void
    {
        (new HiddenEmployerGuard())->assertExperience($this->experience(false, 'Worked for a web agency'));
        (new HiddenEmployerGuard())->assertProject($this->project());

        self::assertTrue(true);
    }

    public function testProjectCompanyNameInATextIsRefused(): void
    {
        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertProject($this->project(text: 'Built for zorgblat industries')), 'hidden_employer.company_name_leak');
    }

    public function testProjectSchoolNameInATextIsRefused(): void
    {
        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertProject($this->project(companyVisible: true, text: 'School project at Quuxville Institute')), 'hidden_employer.school_name_leak');
    }

    public function testVisibleSchoolMayBeNamed(): void
    {
        (new HiddenEmployerGuard())->assertProject($this->project(schoolVisible: true, text: 'School project at Quuxville Institute'));

        self::assertTrue(true);
    }

    public function testNameInALinkUrlIsRefused(): void
    {
        $link = (new Link())->setUrl('https://example.test/Zorgblat Industries/repo');

        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertProject($this->project(link: $link)), 'hidden_employer.company_name_leak');
    }

    public function testNameInALinkRepositoryUrlIsRefused(): void
    {
        $link = (new Link())->setRepositoryUrl('https://example.test/quuxville institute');

        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertProject($this->project(companyVisible: true, link: $link)), 'hidden_employer.school_name_leak');
    }

    public function testMissingOrBlankCompanyNeverMatches(): void
    {
        $project = (new Project())->setIsCompanyVisible(false)->setIsSchoolVisible(false)->setCompany((new Company())->setLabel('  '));
        $project->addI18n((new ProjectI18n())->setLabel('Label')->setSlug('label')->setLocale(new Locale()));

        (new HiddenEmployerGuard())->assertProject($project);

        self::assertTrue(true);
    }
}
