<?php

namespace App\Tests\Serializer;

use App\Entity\Locale;
use App\Entity\Project;
use App\Entity\ProjectI18n;
use App\Serializer\CompanySerializer;
use App\Serializer\CountrySerializer;
use App\Serializer\LinkSerializer;
use App\Serializer\ProjectSerializer;
use App\Serializer\SchoolSerializer;
use App\Serializer\SkillSerializer;
use App\Serializer\StatusSerializer;
use App\Serializer\TagSerializer;
use App\Serializer\TechnologySerializer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProjectSerializerTest extends TestCase
{
    private function serializer(): ProjectSerializer
    {
        $country = new CountrySerializer();

        return new ProjectSerializer(
            new CompanySerializer($country),
            new SchoolSerializer($country),
            new StatusSerializer(),
            new SkillSerializer(),
            new TechnologySerializer(),
            new TagSerializer(),
            new LinkSerializer(),
        );
    }

    private function project(): Project
    {
        $project = (new Project())->setIsHidden(false)->setDurationWeeks(4);
        $project->addI18n(
            (new ProjectI18n())
                ->setLabel('Label')
                ->setSlug('label')
                ->setLocale(new Locale())
                ->setProblem('Problem')
        );

        return $project;
    }

    public function testCvFormatHasNoCaseStudy(): void
    {
        self::assertArrayNotHasKey('caseStudy', $this->serializer()->details($this->project(), false, 'cv'));
    }

    public function testListFormatExposesTheBooleanInsteadOfTheObject(): void
    {
        $payload = $this->serializer()->details($this->project(), false, 'list');

        self::assertTrue($payload['hasCaseStudy']);
        self::assertArrayNotHasKey('caseStudy', $payload);
    }

    public function testListFormatReportsAnEmptyCaseStudyAsFalse(): void
    {
        $payload = $this->serializer()->details((new Project())->setIsHidden(false), false, 'list');

        self::assertFalse($payload['hasCaseStudy']);
    }

    public function testCvFormatHasNeitherTheObjectNorTheBoolean(): void
    {
        $payload = $this->serializer()->details($this->project(), false, 'cv');

        self::assertArrayNotHasKey('hasCaseStudy', $payload);
        self::assertArrayNotHasKey('caseStudy', $payload);
    }

    public function testDetailsFormatHasTheCaseStudy(): void
    {
        $caseStudy = $this->serializer()->details($this->project())['caseStudy'];

        self::assertSame(4, $caseStudy['durationWeeks']);
        self::assertSame('Problem', $caseStudy['problem']);
        self::assertNull($caseStudy['role']);
    }

    public function testAlternatesAreExposedOnlyWhenProvided(): void
    {
        $alternates = [['locale' => 'en', 'slug' => 'label'], ['locale' => 'fr', 'slug' => 'libelle']];

        self::assertArrayNotHasKey('alternates', $this->serializer()->details($this->project()));
        self::assertSame($alternates, $this->serializer()->details($this->project(), false, 'details', null, $alternates)['alternates']);
    }

    public function testEmptyCaseStudyIsNull(): void
    {
        $project = (new Project())->setIsHidden(false);

        self::assertNull($this->serializer()->details($project)['caseStudy']);
    }

    private function projectWith(?int $durationWeeks, array $fields): Project
    {
        $project = (new Project())->setIsHidden(false)->setDurationWeeks($durationWeeks);
        $project->addI18n(
            (new ProjectI18n())
                ->setLabel('Label')
                ->setSlug('label')
                ->setLocale(new Locale())
                ->setProblem($fields['problem'] ?? null)
                ->setSolution($fields['solution'] ?? null)
                ->setResult($fields['result'] ?? null)
                ->setRole($fields['role'] ?? null)
        );

        return $project;
    }

    public static function emptyCaseStudies(): iterable
    {
        yield 'nothing' => [null, []];
        yield 'empty strings' => [null, ['problem' => '', 'solution' => '', 'result' => '', 'role' => '']];
        yield 'whitespace' => [null, ['problem' => '   ', 'solution' => "\n\t", 'result' => ' ', 'role' => '  ']];
        yield 'zero duration alone' => [0, []];
        yield 'zero duration with blanks' => [0, ['problem' => ' ', 'role' => '']];
    }

    #[DataProvider('emptyCaseStudies')]
    public function testCaseStudyWithoutDisplayableContentIsNull(?int $durationWeeks, array $fields): void
    {
        $project = $this->projectWith($durationWeeks, $fields);

        self::assertNull($this->serializer()->details($project)['caseStudy']);
        self::assertFalse($this->serializer()->details($project, false, 'list')['hasCaseStudy']);
    }

    public static function filledCaseStudies(): iterable
    {
        yield 'duration alone' => [3, []];
        yield 'problem alone' => [null, ['problem' => 'Problem']];
        yield 'solution alone' => [0, ['solution' => 'Solution']];
        yield 'result alone' => [null, ['result' => 'Result']];
        yield 'role alone' => [null, ['role' => 'Role']];
        yield 'padded text' => [null, ['role' => ' Role ']];
    }

    #[DataProvider('filledCaseStudies')]
    public function testCaseStudyWithDisplayableContentIsAnObject(?int $durationWeeks, array $fields): void
    {
        $project = $this->projectWith($durationWeeks, $fields);
        $caseStudy = $this->serializer()->details($project)['caseStudy'];

        self::assertIsArray($caseStudy);
        self::assertSame(['durationWeeks', 'problem', 'solution', 'result', 'role'], array_keys($caseStudy));
        self::assertSame($durationWeeks, $caseStudy['durationWeeks']);
        self::assertTrue($this->serializer()->details($project, false, 'list')['hasCaseStudy']);
    }

    public function testAdminFormatExposesTheDurationInsteadOfTheObject(): void
    {
        $payload = $this->serializer()->details($this->project(), true);

        self::assertSame(4, $payload['durationWeeks']);
        self::assertArrayNotHasKey('caseStudy', $payload);
    }
}
