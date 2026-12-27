<?php

namespace App\Tests\DTO;

use App\DTO\CompanyDTO;
use App\DTO\I18n\LinkI18nDTO;
use App\DTO\LinkDTO;
use App\DTO\I18n\ProjectI18nDTO;
use App\DTO\PictureDTO;
use App\DTO\SchoolDTO;
use App\DTO\ProjectDTO;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class DtoValidationTest extends KernelTestCase
{
    private const CREATE = ['Default', 'create'];

    private function validator(): ValidatorInterface
    {
        return static::getContainer()->get('validator');
    }

    private function picture(string $slug, ?int $project = 1): PictureDTO
    {
        $dto = new PictureDTO();
        $dto->slug = $slug;
        $dto->project = $project;

        return $dto;
    }

    public static function badSlugs(): iterable
    {
        yield 'traversal' => ['../../etc/passwd'];
        yield 'slash' => ['a/b'];
        yield 'dots' => ['..'];
        yield 'uppercase' => ['Photo'];
        yield 'space' => ['my photo'];
        yield 'null byte' => ["a\0b"];
    }

    #[DataProvider('badSlugs')]
    public function testPictureSlugRejectsPathCharacters(string $slug): void
    {
        $violations = $this->validator()->validate($this->picture($slug), null, self::CREATE);

        self::assertGreaterThan(0, count($violations));
    }

    public function testPictureWithValidSlugPasses(): void
    {
        self::assertCount(0, $this->validator()->validate($this->picture('my-photo-2'), null, self::CREATE));
    }

    public function testPictureRequiresProject(): void
    {
        self::assertGreaterThan(0, count($this->validator()->validate($this->picture('ok', null), null, self::CREATE)));
    }

    public function testUninitializedPropertiesAreReportedNotFatal(): void
    {
        $violations = $this->validator()->validate(new PictureDTO(), null, self::CREATE);

        $paths = array_map(fn ($violation) => $violation->getPropertyPath(), iterator_to_array($violations));
        sort($paths);

        self::assertSame(['project', 'slug'], $paths);
    }

    public function testSlugIsOptionalOnUpdate(): void
    {
        $dto = new PictureDTO();
        $dto->project = 2;

        self::assertCount(0, $this->validator()->validate($dto, null, ['Default', 'update']));
    }

    public function testPictureSlugErrorUsesStableKey(): void
    {
        $violations = $this->validator()->validate($this->picture('Bad Slug'), null, self::CREATE);

        self::assertSame('picture.slug.invalid', $violations[0]->getMessageTemplate());
    }

    public function testDefaultGroupConstraintsAreEnforced(): void
    {
        $dto = new CompanyDTO();
        $dto->label = 'x';
        $dto->city = 'y';
        $dto->country = 1;
        $dto->url = 'javascript:alert(1)';

        self::assertGreaterThan(0, count($this->validator()->validate($dto, null, self::CREATE)));
    }

    public function testCompanyUrlRequiresATopLevelDomain(): void
    {
        $dto = new CompanyDTO();
        $dto->label = 'x';
        $dto->city = 'y';
        $dto->country = 1;

        $dto->url = 'https://example.com/path';
        self::assertCount(0, $this->validator()->validate($dto, null, self::CREATE));

        $dto->url = 'http://localhost';
        self::assertGreaterThan(0, count($this->validator()->validate($dto, null, self::CREATE)));
    }

    public function testLinkUrlsDefaultToNullAndAreOptional(): void
    {
        $i18n = new LinkI18nDTO();
        $i18n->label = 'x';
        $i18n->locale = 1;

        $dto = new LinkDTO();
        $dto->icon = 'github';
        $dto->isProject = false;
        $dto->i18n = [$i18n];

        self::assertNull($dto->url);
        self::assertNull($dto->repositoryUrl);
        self::assertCount(0, $this->validator()->validate($dto, null, self::CREATE));
        self::assertCount(0, $this->validator()->validate($dto, null, ['Default', 'update']));
    }

    public function testCompanyUrlIsOptionalAndDefaultsToNull(): void
    {
        $dto = new CompanyDTO();
        $dto->label = 'x';
        $dto->city = 'y';
        $dto->country = 1;

        self::assertNull($dto->url);
        self::assertCount(0, $this->validator()->validate($dto, null, self::CREATE));
        self::assertCount(0, $this->validator()->validate($dto, null, ['Default', 'update']));
    }

    public function testCompanyInvalidUrlUsesStableKey(): void
    {
        $dto = new CompanyDTO();
        $dto->label = 'x';
        $dto->city = 'y';
        $dto->country = 1;
        $dto->url = 'javascript:alert(1)';

        $violations = $this->validator()->validate($dto, null, self::CREATE);

        self::assertCount(1, $violations);
        self::assertSame('url', $violations[0]->getPropertyPath());
        self::assertSame('company.url.invalid', $violations[0]->getMessageTemplate());
    }

    public function testSchoolUrlIsOptionalOnCreateAndUpdate(): void
    {
        $dto = new SchoolDTO();
        $dto->label = 'x';
        $dto->city = 'y';
        $dto->country = 1;

        self::assertCount(0, $this->validator()->validate($dto, null, self::CREATE));
        self::assertCount(0, $this->validator()->validate($dto, null, ['Default', 'update']));

        $dto->url = null;
        self::assertCount(0, $this->validator()->validate($dto, null, self::CREATE));
        self::assertCount(0, $this->validator()->validate($dto, null, ['Default', 'update']));
    }

    public function testSchoolInvalidUrlIsRejectedWithStableKey(): void
    {
        $dto = new SchoolDTO();
        $dto->label = 'x';
        $dto->city = 'y';
        $dto->country = 1;
        $dto->url = 'javascript:alert(1)';

        foreach ([self::CREATE, ['Default', 'update']] as $groups) {
            $violations = $this->validator()->validate($dto, null, $groups);

            self::assertCount(1, $violations);
            self::assertSame('url', $violations[0]->getPropertyPath());
            self::assertSame('school.url.invalid', $violations[0]->getMessageTemplate());
        }

        $dto->url = 'https://example.com/path';
        self::assertCount(0, $this->validator()->validate($dto, null, self::CREATE));
    }

    public function testFalseBooleanIsAccepted(): void
    {
        $i18n = new ProjectI18nDTO();
        $i18n->label = 'a';
        $i18n->slug = 'a';
        $i18n->description = 'd';
        $i18n->shortDescription = 's';
        $i18n->cvDescription = 'c';
        $i18n->locale = 1;

        $dto = new ProjectDTO();
        $dto->creationDate = new \DateTimeImmutable('2024-01-01');
        $dto->isHidden = false;
        $dto->status = 1;
        $dto->i18n = [$i18n];

        self::assertCount(0, $this->validator()->validate($dto, null, self::CREATE));

        $dto->isHidden = null;
        self::assertGreaterThan(0, count($this->validator()->validate($dto, null, self::CREATE)));
    }

    private function caseStudyProject(): ProjectDTO
    {
        $i18n = new ProjectI18nDTO();
        $i18n->label = 'a';
        $i18n->slug = 'a';
        $i18n->description = 'd';
        $i18n->shortDescription = 's';
        $i18n->cvDescription = 'c';
        $i18n->locale = 1;

        $dto = new ProjectDTO();
        $dto->creationDate = new \DateTimeImmutable('2024-01-01');
        $dto->isHidden = false;
        $dto->status = 1;
        $dto->i18n = [$i18n];

        return $dto;
    }

    public function testCaseStudyFieldsAreOptional(): void
    {
        self::assertCount(0, $this->validator()->validate($this->caseStudyProject(), null, self::CREATE));
    }

    public function testCaseStudyFieldsAreAcceptedWhenValid(): void
    {
        $dto = $this->caseStudyProject();
        $dto->durationWeeks = 12;
        $dto->i18n[0]->problem = 'Problem';
        $dto->i18n[0]->solution = 'Solution';
        $dto->i18n[0]->result = 'Result';
        $dto->i18n[0]->role = 'Lead developer';

        self::assertCount(0, $this->validator()->validate($dto, null, self::CREATE));
    }

    public function testDurationWeeksOutOfRangeIsRejectedWithATranslationKey(): void
    {
        foreach ([0, -3, 521] as $weeks) {
            $dto = $this->caseStudyProject();
            $dto->durationWeeks = $weeks;

            $violations = $this->validator()->validate($dto, null, self::CREATE);

            self::assertCount(1, $violations);
            self::assertSame('durationWeeks', $violations[0]->getPropertyPath());
            self::assertSame('project.duration_weeks.invalid', $violations[0]->getMessageTemplate());
        }
    }

    public function testTooLongCaseStudyTextsAreRejected(): void
    {
        $dto = $this->caseStudyProject();
        $dto->i18n[0]->problem = str_repeat('a', 10001);
        $dto->i18n[0]->role = str_repeat('a', 256);

        $templates = [];
        foreach ($this->validator()->validate($dto, null, self::CREATE) as $violation) {
            $templates[] = $violation->getMessageTemplate();
        }
        sort($templates);

        self::assertSame(['project.case_study.role_too_long', 'project.case_study.too_long'], $templates);
    }
}
