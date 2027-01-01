<?php

namespace App\Tests\Serializer;

use App\Entity\Company;
use App\Entity\Experience;
use App\Entity\ExperienceI18n;
use App\Entity\Locale;
use App\Entity\Project;
use App\Entity\ProjectI18n;
use App\Entity\School;
use App\Serializer\CompanySerializer;
use App\Serializer\CountrySerializer;
use App\Serializer\ExperienceSerializer;
use App\Serializer\LinkSerializer;
use App\Serializer\PictureSerializer;
use App\Serializer\ProjectSerializer;
use App\Serializer\SchoolSerializer;
use App\Serializer\SkillSerializer;
use App\Serializer\StatusSerializer;
use App\Serializer\TagSerializer;
use App\Serializer\TechnologySerializer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

final class HiddenEmployerSerializerTest extends TestCase
{
    private const COMPANY = 'Zorgblat Industries';
    private const SCHOOL = 'Quuxville Institute';

    private function experienceSerializer(): ExperienceSerializer
    {
        return new ExperienceSerializer(new CompanySerializer(new CountrySerializer(new IdentityTranslator())), new SkillSerializer(), new TechnologySerializer());
    }

    private function projectSerializer(): ProjectSerializer
    {
        $country = new CountrySerializer(new IdentityTranslator());

        return new ProjectSerializer(
            new CompanySerializer($country),
            new SchoolSerializer($country),
            new StatusSerializer(),
            new SkillSerializer(),
            new TechnologySerializer(),
            new TagSerializer(),
            new LinkSerializer(),
            new PictureSerializer('https://files.example.test/uploads'),
        );
    }

    private function experience(bool $visible): Experience
    {
        $experience = (new Experience())
            ->setIsCurrentWork(false)
            ->setIsCompanyVisible($visible)
            ->setCompany((new Company())->setLabel(self::COMPANY)->setUrl('https://zorgblat.example.test')->setCity('Example city'));
        $experience->addI18n((new ExperienceI18n())->setLabel('Developer')->setSlug('developer')->setLocale(new Locale())->setCompanySector('web agency'));

        return $experience;
    }

    private function project(bool $companyVisible, bool $schoolVisible): Project
    {
        $project = (new Project())
            ->setIsHidden(false)
            ->setIsCompanyVisible($companyVisible)
            ->setIsSchoolVisible($schoolVisible)
            ->setCompany((new Company())->setLabel(self::COMPANY)->setUrl('https://zorgblat.example.test')->setCity('Example city'))
            ->setSchool((new School())->setLabel(self::SCHOOL)->setUrl('https://quuxville.example.test')->setCity('Example city'));
        $project->addI18n((new ProjectI18n())->setLabel('Label')->setSlug('label')->setLocale(new Locale())->setCompanySector('web agency'));

        return $project;
    }

    public function testHiddenCompanyIsNullInEveryPublicExperienceOutput(): void
    {
        $serializer = $this->experienceSerializer();
        $experience = $this->experience(false);

        foreach ([$serializer->details($experience), $serializer->list([$experience])[0]] as $payload) {
            self::assertFalse($payload['isCompanyVisible']);
            self::assertNull($payload['company']);
            self::assertSame('web agency', $payload['i18n']['companySector']);
            self::assertStringNotContainsString('Zorgblat', json_encode($payload));
            self::assertStringNotContainsString('zorgblat', json_encode($payload));
        }
    }

    public function testVisibleCompanyIsStillSerialized(): void
    {
        $payload = $this->experienceSerializer()->details($this->experience(true));

        self::assertTrue($payload['isCompanyVisible']);
        self::assertSame(self::COMPANY, $payload['company']['label']);
    }

    public function testAdministrationExperienceOutputKeepsTheRealCompanyAndTheFlag(): void
    {
        foreach ([$this->experienceSerializer()->create($this->experience(false)), $this->experienceSerializer()->details($this->experience(false), true)] as $payload) {
            self::assertFalse($payload['isCompanyVisible']);
            self::assertSame(self::COMPANY, $payload['company']['label']);
        }
    }

    public function testHiddenCompanyAndSchoolAreNullInEveryPublicProjectFormat(): void
    {
        $serializer = $this->projectSerializer();

        foreach (['list', 'details', 'cv'] as $format) {
            $payload = $serializer->details($this->project(false, false), false, $format);

            self::assertFalse($payload['isCompanyVisible']);
            self::assertFalse($payload['isSchoolVisible']);
            self::assertNull($payload['company']);
            self::assertNull($payload['school']);
            self::assertSame('web agency', $payload['i18n']['companySector']);
            self::assertStringNotContainsStringIgnoringCase('zorgblat', json_encode($payload));
            self::assertStringNotContainsStringIgnoringCase('quuxville', json_encode($payload));
        }
    }

    public function testCompanyAndSchoolFlagsAreIndependent(): void
    {
        $payload = $this->projectSerializer()->details($this->project(false, true));

        self::assertNull($payload['company']);
        self::assertSame(self::SCHOOL, $payload['school']['label']);
    }

    public function testAdministrationProjectOutputKeepsTheRealNamesAndTheFlags(): void
    {
        $payload = $this->projectSerializer()->update($this->project(false, false));

        self::assertFalse($payload['isCompanyVisible']);
        self::assertFalse($payload['isSchoolVisible']);
        self::assertSame(self::COMPANY, $payload['company']['label']);
        self::assertSame(self::SCHOOL, $payload['school']['label']);
        self::assertSame('web agency', $payload['i18n'][0]['companySector']);
    }
}
