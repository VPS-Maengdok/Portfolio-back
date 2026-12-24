<?php

namespace App\Tests\Functional;

use App\Entity\Education;
use App\Entity\EducationI18n;
use App\Entity\Skill;
use App\Entity\SkillI18n;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class EducationLocaleTest extends DatabaseTestCase
{
    private function seed(): int
    {
        $education = (new Education())->setStartingDate(new \DateTimeImmutable('2018-01-01'));
        $skill = new Skill();
        $this->em->persist($education);
        $this->em->persist($skill);

        foreach (['fr', 'en'] as $code) {
            $translation = (new EducationI18n())->setLabel('Course ' . $code)->setDiploma('Diploma')->setSlug('course-' . $code)->setLocale($this->locale($code));
            $education->addI18n($translation);
            $this->em->persist($translation);
        }

        $skillI18n = (new SkillI18n())->setLabel('Skill fr')->setLocale($this->locale('fr'));
        $skill->addI18n($skillI18n);
        $this->em->persist($skillI18n);
        $education->addSkill($skill);

        $this->em->flush();
        $id = $education->getId();
        $this->em->clear();

        return $id;
    }

    public function testEducationStaysListedWhenItsSkillHasNoTranslationInTheLocale(): void
    {
        $id = $this->seed();

        $this->client->request('GET', '/education/?locale=en');

        self::assertResponseStatusCodeSame(200);
        $entries = array_values(array_filter($this->json()['data'], static fn (array $entry): bool => $entry['id'] === $id));
        self::assertCount(1, $entries);
        self::assertSame('Course en', $entries[0]['i18n']['label']);
        self::assertCount(1, $entries[0]['skill']);
        self::assertSame([], $entries[0]['skill'][0]['i18n']);
    }

    public function testDetailsStaysAvailableWhenItsSkillHasNoTranslationInTheLocale(): void
    {
        $id = $this->seed();

        $this->client->request('GET', '/education/' . $id . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->json()['data']['skill'][0]['i18n']);
    }

    public function testSkillTranslationIsReturnedInItsOwnLocale(): void
    {
        $id = $this->seed();

        $this->client->request('GET', '/education/' . $id . '?locale=fr');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('Skill fr', $this->json()['data']['skill'][0]['i18n']['label']);
    }
}
