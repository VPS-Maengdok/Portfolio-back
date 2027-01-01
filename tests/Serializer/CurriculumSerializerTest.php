<?php

namespace App\Tests\Serializer;

use App\Entity\Curriculum;
use App\Entity\CurriculumI18n;
use App\Entity\Locale;
use App\Serializer\CountrySerializer;
use App\Serializer\CompanySerializer;
use App\Serializer\CurriculumSerializer;
use App\Serializer\EducationSerializer;
use App\Serializer\ExperienceSerializer;
use App\Serializer\LanguageSerializer;
use App\Serializer\LinkSerializer;
use App\Serializer\PictureSerializer;
use App\Serializer\ProjectSerializer;
use App\Serializer\SchoolSerializer;
use App\Serializer\SkillSerializer;
use App\Serializer\StatusSerializer;
use App\Serializer\TagSerializer;
use App\Serializer\TechnologySerializer;
use App\Serializer\WorkTypeSerializer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

final class CurriculumSerializerTest extends TestCase
{
    private function serializer(): CurriculumSerializer
    {
        $country = new CountrySerializer(new IdentityTranslator());
        $school = new SchoolSerializer($country);
        $skill = new SkillSerializer();
        $technology = new TechnologySerializer();
        $link = new LinkSerializer();

        return new CurriculumSerializer(
            $country,
            new EducationSerializer($school, $skill, $technology),
            new ExperienceSerializer(new CompanySerializer($country), $skill, $technology),
            new LanguageSerializer(),
            $link,
            new ProjectSerializer(new CompanySerializer($country), $school, new StatusSerializer(), $skill, $technology, new TagSerializer(), $link, new PictureSerializer()),
            $skill,
            $technology,
            new WorkTypeSerializer(),
            new IdentityTranslator()
        );
    }

    private function curriculum(): Curriculum
    {
        $curriculum = (new Curriculum())
            ->setFirstname('Example')
            ->setLastname('Person')
            ->setCity('Example city')
            ->setIsFreelance(false)
            ->setIsAvailable(true)
            ->setHasVisa(false);
        $curriculum->addI18n((new CurriculumI18n())->setLabel('Example')->setSlug('example')->setLocale(new Locale()));

        return $curriculum;
    }

    public function testTheFlagDefaultsToFalseAndIsIndependentOfTheFreelanceStatus(): void
    {
        $data = $this->serializer()->details($this->curriculum());

        self::assertArrayHasKey('isOpenToFreelance', $data);
        self::assertFalse($data['isOpenToFreelance']);
        self::assertFalse($data['isFreelance']);
        self::assertSame('permanent', $data['contractType']);
    }

    public function testAMissingFreelanceCompanyNameIsExposedAsNullOnEveryVariant(): void
    {
        $serializer = $this->serializer();
        $curriculum = $this->curriculum();

        foreach ([$serializer->details($curriculum), $serializer->details($curriculum, everyLocale: true), $serializer->create($curriculum), $serializer->update($curriculum)] as $data) {
            self::assertArrayHasKey('freelanceCompanyName', $data);
            self::assertNull($data['freelanceCompanyName']);
        }

        self::assertSame('My own studio', $serializer->details($curriculum->setFreelanceCompanyName('My own studio'))['freelanceCompanyName']);
    }

    public function testTheStoredFlagIsSerializedOnEveryVariant(): void
    {
        $serializer = $this->serializer();
        $curriculum = $this->curriculum()->setIsOpenToFreelance(true);

        self::assertTrue($serializer->details($curriculum)['isOpenToFreelance']);
        self::assertTrue($serializer->details($curriculum, everyLocale: true)['isOpenToFreelance']);
        self::assertTrue($serializer->create($curriculum)['isOpenToFreelance']);
        self::assertTrue($serializer->update($curriculum)['isOpenToFreelance']);
        self::assertFalse($serializer->details($curriculum)['isFreelance']);
    }
}
