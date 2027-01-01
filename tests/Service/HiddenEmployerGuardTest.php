<?php

namespace App\Tests\Service;

use App\Entity\Company;
use App\Entity\Curriculum;
use App\Entity\Experience;
use App\Entity\ExperienceI18n;
use App\Entity\Link;
use App\Entity\LinkI18n;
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

    private function koreanExperience(string $description, string $slug): Experience
    {
        $experience = (new Experience())->setIsCompanyVisible(false)->setCompany((new Company())->setLabel('조그블랫 산업'));
        $experience->addI18n((new ExperienceI18n())->setLabel('개발자')->setSlug($slug)->setDescription($description)->setLocale(new Locale()));

        return $experience;
    }

    public function testHangulCompanyNameInATextIsRefused(): void
    {
        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertExperience($this->koreanExperience('조그블랫 산업에서 도구를 만들었습니다', 'developer')), 'hidden_employer.company_name_leak');
    }

    public function testHangulCompanyNameInASlugIsRefused(): void
    {
        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertExperience($this->koreanExperience('도구를 만들었습니다', 'developer-조그블랫 산업')), 'hidden_employer.company_name_leak');
    }

    public function testNeutralHangulTextIsAccepted(): void
    {
        (new HiddenEmployerGuard())->assertExperience($this->koreanExperience('웹 에이전시에서 도구를 만들었습니다', 'developer'));

        self::assertTrue(true);
    }

    private function linkOf(?Project $project, ?string $url = null, ?string $repositoryUrl = null, ?string $label = null): Link
    {
        $link = (new Link())->setUrl($url)->setRepositoryUrl($repositoryUrl)->setProject($project);

        if ($label !== null) {
            $link->addI18n((new LinkI18n())->setLabel($label)->setLocale(new Locale()));
        }

        return $link;
    }

    public function testLinkUrlWithTheHiddenCompanyNameIsRefused(): void
    {
        $link = $this->linkOf($this->project(), 'https://example.test/ZORGBLAT industries');

        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertLink($link), 'hidden_employer.company_name_leak');
    }

    public function testLinkLabelWithTheHiddenCompanyNameIsRefused(): void
    {
        $link = $this->linkOf($this->project(), 'https://example.test/repo', null, 'Site of zorgblat industries');

        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertLink($link), 'hidden_employer.company_name_leak');
    }

    public function testLinkRepositoryUrlWithTheHiddenSchoolNameIsRefused(): void
    {
        $link = $this->linkOf($this->project(companyVisible: true), null, 'https://example.test/quuxville institute');

        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertLink($link), 'hidden_employer.school_name_leak');
    }

    public function testNeutralLinkAndLinkWithoutProjectAreAccepted(): void
    {
        $guard = new HiddenEmployerGuard();
        $guard->assertLink($this->linkOf($this->project(), 'https://example.test/repo', null, 'Repository'));
        $guard->assertLink($this->linkOf(null, 'https://example.test/zorgblat industries', null, 'zorgblat industries'));
        $guard->assertLink($this->linkOf($this->project(true, true), 'https://example.test/zorgblat industries'));

        self::assertTrue(true);
    }

    private function curriculum(?string $freelanceName, ?Experience $experience = null, ?Project $project = null): Curriculum
    {
        $curriculum = (new Curriculum())->setFreelanceCompanyName($freelanceName);

        if ($experience !== null) {
            $curriculum->addExperience($experience);
        }

        if ($project !== null) {
            $curriculum->addProject($project);
        }

        return $curriculum;
    }

    public function testFreelanceNameWithAHiddenExperienceCompanyIsRefused(): void
    {
        $curriculum = $this->curriculum('Zorgblat Industries Studio', $this->experience(false, 'Neutral'));

        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertCurriculum($curriculum), 'hidden_employer.company_name_leak');
    }

    public function testMissingFreelanceNameIsAcceptedEvenWithHiddenCompaniesAndSchools(): void
    {
        $guard = new HiddenEmployerGuard();
        $guard->assertCurriculum($this->curriculum(null, $this->experience(false, 'Neutral'), $this->project()));
        $guard->assertCurriculum($this->curriculum('', $this->experience(false, 'Neutral')));

        self::assertTrue(true);
    }

    public function testFreelanceNameWithAHiddenProjectCompanyOrSchoolIsRefused(): void
    {
        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertCurriculum($this->curriculum('zorgblat industries', null, $this->project())), 'hidden_employer.company_name_leak');
        $this->assertRefused(fn () => (new HiddenEmployerGuard())->assertCurriculum($this->curriculum('QUUXVILLE institute', null, $this->project(companyVisible: true))), 'hidden_employer.school_name_leak');
    }

    public function testFreelanceNameIsAcceptedWhenNothingMatchesOrTheNameIsVisible(): void
    {
        $guard = new HiddenEmployerGuard();
        $guard->assertCurriculum($this->curriculum('My own studio', $this->experience(false, 'Neutral'), $this->project()));
        $guard->assertCurriculum($this->curriculum('Zorgblat Industries', $this->experience(true, 'Neutral')));
        $guard->assertCurriculum($this->curriculum(null, $this->experience(false, 'Neutral')));

        self::assertTrue(true);
    }
}
