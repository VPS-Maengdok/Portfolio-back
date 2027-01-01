<?php

namespace App\Tests\Functional;

use App\Entity\Country;
use App\Entity\CountryI18n;
use App\Enum\VisaType;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class CountryVisaTypeTest extends DatabaseTestCase
{
    private function send(string $method, string $uri, array $payload): void
    {
        $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json'] + $this->adminHeaders(), content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function payload(array $extra = [], ?array $i18n = null): array
    {
        return array_merge([
            'shortened' => 'KR',
            'i18n' => $i18n ?? [['label' => 'South Korea', 'locale' => $this->locale('en')->getId()]],
        ], $extra);
    }

    private function storedVisaType(int $id): ?string
    {
        return $this->em->getConnection()->fetchOne('SELECT visa_type FROM country WHERE id = ' . $id) ?: null;
    }

    public function testCreatingACountryStoresTheVisaType(): void
    {
        $this->send('POST', '/country/', $this->payload(['visaType' => 'working_holiday']));

        self::assertResponseStatusCodeSame(201);
        self::assertSame('working_holiday', $this->json()['data']['visaType']);
        self::assertSame('working_holiday', $this->storedVisaType($this->json()['data']['id']));
    }

    public function testCreatingACountryWithoutVisaTypeStoresNull(): void
    {
        $this->send('POST', '/country/', $this->payload());

        self::assertResponseStatusCodeSame(201);
        self::assertNull($this->json()['data']['visaType']);
        self::assertNull($this->json()['data']['visaTypeLabel']);
        self::assertNull($this->storedVisaType($this->json()['data']['id']));
    }

    public function testAnUnknownVisaTypeIsRefusedWith422(): void
    {
        $this->send('POST', '/country/', $this->payload(['visaType' => 'tourist']));

        self::assertResponseStatusCodeSame(422);
        self::assertContains('country.visa_type.invalid', array_column($this->json()['data']['violations'], 'key'));
    }

    public function testUpdatingChangesTheVisaTypeAndAnOmittedFieldErasesIt(): void
    {
        $this->send('POST', '/country/', $this->payload(['visaType' => 'student']));
        $created = $this->json()['data'];
        $i18n = [['id' => $created['i18n'][0]['id'], 'label' => 'South Korea', 'locale' => $this->locale('en')->getId()]];

        $this->send('PUT', '/country/' . $created['id'], $this->payload(['visaType' => 'digital_nomad'], $i18n));

        self::assertResponseStatusCodeSame(200);
        self::assertSame('digital_nomad', $this->json()['data']['visaType']);
        self::assertSame('digital_nomad', $this->storedVisaType($created['id']));

        $this->send('PUT', '/country/' . $created['id'], $this->payload([], $i18n));

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->json()['data']['visaType']);
        self::assertNull($this->storedVisaType($created['id']));
    }

    public function testTheCurriculumExposesTheVisaTypeOfItsCountries(): void
    {
        $curriculum = $this->createCurriculumWith();
        $country = (new Country())->setShortened('KR')->setVisaType(VisaType::WorkingHoliday);
        $translation = (new CountryI18n())->setLabel('South Korea')->setLocale($this->locale('en'));
        $country->addI18n($translation);
        $other = (new Country())->setShortened('FR');
        $otherTranslation = (new CountryI18n())->setLabel('France')->setLocale($this->locale('en'));
        $other->addI18n($otherTranslation);
        $this->em->persist($country);
        $this->em->persist($translation);
        $this->em->persist($other);
        $this->em->persist($otherTranslation);
        $this->em->flush();
        $this->em->getConnection()->executeStatement('UPDATE country SET visa_availability_id = ' . (int) $curriculum->getId() . ' WHERE id IN (' . (int) $country->getId() . ', ' . (int) $other->getId() . ')');
        $this->em->clear();

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        $byCode = [];
        foreach ($this->json()['data']['visaAvailableFor'] as $entry) {
            $byCode[$entry['shortened']] = $entry;
        }

        self::assertSame('working_holiday', $byCode['KR']['visaType']);
        self::assertSame('Working Holiday', $byCode['KR']['visaTypeLabel']);
        self::assertNull($byCode['FR']['visaType']);
        self::assertNull($byCode['FR']['visaTypeLabel']);
    }
}
