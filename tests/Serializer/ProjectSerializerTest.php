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

    public function testAdminFormatExposesTheDurationInsteadOfTheObject(): void
    {
        $payload = $this->serializer()->details($this->project(), true);

        self::assertSame(4, $payload['durationWeeks']);
        self::assertArrayNotHasKey('caseStudy', $payload);
    }
}
