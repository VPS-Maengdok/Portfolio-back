<?php

namespace App\Tests\Functional;

use App\Entity\Curriculum;
use App\Entity\CurriculumI18n;
use App\Entity\SkillCategory;
use App\Entity\SkillCategoryI18n;
use App\Enum\ContractType;
use PHPUnit\Framework\Attributes\Group;

#[Group('database')]
final class SkillCategoryTest extends DatabaseTestCase
{
    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->suffix = bin2hex(random_bytes(4));
    }

    private function category(string $code, int $position, string ...$localeCodes): SkillCategory
    {
        $category = (new SkillCategory())->setCode($code . '-' . $this->suffix)->setPosition($position);
        $this->em->persist($category);

        foreach ($localeCodes as $localeCode) {
            $translation = (new SkillCategoryI18n())->setLabel($code . ' ' . $localeCode)->setLocale($this->locale($localeCode));
            $category->addI18n($translation);
            $this->em->persist($translation);
        }

        $this->em->flush();
        $this->em->clear();

        return $category;
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'code' => 'example-' . $this->suffix,
            'position' => 4,
            'i18n' => [
                ['label' => 'Example', 'locale' => $this->locale('en')->getId()],
                ['label' => 'Exemple', 'locale' => $this->locale('fr')->getId()],
            ],
        ], $override);
    }

    private function send(string $method, string $uri, array $content, array $headers = []): void
    {
        $this->client->request($method, $uri, server: array_merge(['CONTENT_TYPE' => 'application/json'], $headers), content: json_encode($content, JSON_THROW_ON_ERROR));
    }

    public function testCategoriesAreListedByPositionInTheRequestedLanguageWithoutAuthentication(): void
    {
        $second = $this->category('second', 902, 'en', 'fr');
        $first = $this->category('first', 901, 'en', 'fr');

        $this->client->request('GET', '/skill-category/?locale=fr');

        self::assertResponseStatusCodeSame(200);
        $ours = array_values(array_filter($this->json()['data'], fn (array $entry) => in_array($entry['id'], [$first->getId(), $second->getId()], true)));
        self::assertSame([$first->getId(), $second->getId()], array_column($ours, 'id'));
        self::assertSame('first fr', $ours[0]['i18n']['label']);
    }

    public function testWritesAreReservedToAdministrators(): void
    {
        $category = $this->category('locked', 903, 'en');
        $user = ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->createToken(['ROLE_USER'])];

        foreach ([['POST', '/skill-category/'], ['PUT', '/skill-category/' . $category->getId()], ['DELETE', '/skill-category/' . $category->getId()]] as [$method, $uri]) {
            $this->send($method, $uri, $this->payload());
            self::assertResponseStatusCodeSame(401, $method);
            self::assertSame('error.unauthorized', $this->json()['request']['key']);

            $this->send($method, $uri, $this->payload(), $user);
            self::assertResponseStatusCodeSame(403, $method);
        }
    }

    public function testAdministratorCreatesUpdatesAndDeletesACategory(): void
    {
        $admin = $this->adminHeaders();

        $this->send('POST', '/skill-category/', $this->payload(), $admin);
        self::assertResponseStatusCodeSame(200);
        $created = $this->json()['data'];
        self::assertSame('example-' . $this->suffix, $created['code']);
        self::assertCount(2, $created['i18n']);

        $keep = array_map(fn (array $i18n) => ['id' => $i18n['id'], 'label' => $i18n['label'] . ' bis', 'locale' => $i18n['locale']], $created['i18n']);
        $this->send('PUT', '/skill-category/' . $created['id'], $this->payload(['position' => 9, 'i18n' => $keep]), $admin);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(9, $this->json()['data']['position']);

        $this->client->request('GET', '/skill-category/' . $created['id'] . '?fromForm=true', server: $admin);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(2, $this->json()['data']['i18n']);

        $this->client->request('DELETE', '/skill-category/' . $created['id'], server: $admin);
        self::assertResponseStatusCodeSame(200);

        $this->client->request('GET', '/skill-category/' . $created['id'] . '?locale=en');
        self::assertResponseStatusCodeSame(404);
    }

    public function testDuplicateCodeIsAConflict(): void
    {
        $admin = $this->adminHeaders();
        $this->send('POST', '/skill-category/', $this->payload(), $admin);
        self::assertResponseStatusCodeSame(200);

        $this->send('POST', '/skill-category/', $this->payload(), $admin);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('skill_category.duplicate_code', $this->json()['request']['key']);
    }

    public function testInvalidCodeIsUnprocessable(): void
    {
        $this->send('POST', '/skill-category/', $this->payload(['code' => 'Not Valid']), $this->adminHeaders());

        self::assertResponseStatusCodeSame(422);
        self::assertContains('skill_category.code.invalid', array_column($this->json()['data']['violations'], 'key'));
    }

    public function testSkillCarriesItsCategoryAndKeepsItsRowWhenTheCategoryIsDeleted(): void
    {
        $category = $this->category('tools', 904, 'en');
        $curriculum = $this->createCurriculumWith();
        $admin = $this->adminHeaders();

        $this->send('POST', '/skill/', [
            'curriculum' => $curriculum->getId(),
            'category' => $category->getId(),
            'i18n' => [['label' => 'Example skill', 'locale' => $this->locale('en')->getId()]],
        ], $admin);
        self::assertResponseStatusCodeSame(200);
        $skillId = $this->json()['data']['id'];
        self::assertSame($category->getId(), $this->json()['data']['category']['id']);

        $this->client->request('GET', '/skill/?locale=en');
        $listed = array_values(array_filter($this->json()['data'], fn (array $entry) => $entry['id'] === $skillId));
        self::assertSame('tools-' . $this->suffix, $listed[0]['category']['code']);

        $this->client->request('DELETE', '/skill-category/' . $category->getId(), server: $admin);
        self::assertResponseStatusCodeSame(200);

        $this->client->request('GET', '/skill/' . $skillId . '?locale=en');
        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->json()['data']['category']);
    }

    public function testSkillListAndDetailCarryTheirCategoryTranslations(): void
    {
        $tools = $this->category('tools', 905, 'en', 'fr');
        $english = $this->category('english-only', 906, 'en');
        $curriculum = $this->createCurriculumWith();
        $admin = $this->adminHeaders();
        $ids = [];

        foreach ([[$tools, 'First skill'], [$tools, 'Second skill'], [$english, 'Third skill'], [null, 'Fourth skill']] as [$category, $label]) {
            $this->send('POST', '/skill/', array_filter([
                'curriculum' => $curriculum->getId(),
                'category' => $category?->getId(),
                'i18n' => [['label' => $label, 'locale' => $this->locale('fr')->getId()]],
            ]), $admin);
            self::assertResponseStatusCodeSame(200);
            $ids[$label] = $this->json()['data']['id'];
        }
        $this->em->clear();

        $this->client->request('GET', '/skill/?locale=fr');
        self::assertResponseStatusCodeSame(200);
        $byId = array_column($this->json()['data'], null, 'id');

        self::assertSame('tools fr', $byId[$ids['First skill']]['category']['i18n']['label']);
        self::assertSame('tools fr', $byId[$ids['Second skill']]['category']['i18n']['label']);
        self::assertSame('english-only en', $byId[$ids['Third skill']]['category']['i18n']['label']);
        self::assertNull($byId[$ids['Fourth skill']]['category']);

        $this->em->clear();
        $this->client->request('GET', '/skill/' . $ids['First skill'] . '?locale=fr');
        self::assertSame('tools fr', $this->json()['data']['category']['i18n']['label']);
    }

    public function testSkillWithAnUnknownCategoryIsRefused(): void
    {
        $curriculum = $this->createCurriculumWith();

        $this->send('POST', '/skill/', [
            'curriculum' => $curriculum->getId(),
            'category' => 999999999,
            'i18n' => [['label' => 'Example skill', 'locale' => $this->locale('en')->getId()]],
        ], $this->adminHeaders());

        self::assertResponseStatusCodeSame(404);
        self::assertSame('relation.not_found', $this->json()['request']['key']);
    }

    public function testCurriculumDefaultsToPermanentAndTranslatesTheContractLabel(): void
    {
        $curriculum = $this->createCurriculumWith();
        $stored = $this->em->getRepository(Curriculum::class)->find($curriculum->getId());

        foreach (['fr', 'ko'] as $code) {
            $translation = (new CurriculumI18n())->setLabel('Curriculum ' . $code)->setSlug('curriculum-' . $code)->setLocale($this->locale($code));
            $stored->addI18n($translation);
            $this->em->persist($translation);
        }

        $this->em->flush();
        $this->em->clear();
        $expected = ['fr' => 'CDI', 'en' => 'Permanent contract', 'ko' => '정규직'];

        foreach ($expected as $code => $label) {
            $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=' . $code);
            self::assertResponseStatusCodeSame(200);
            self::assertSame('permanent', $this->json()['data']['contractType']);
            self::assertSame($label, $this->json()['data']['contractTypeLabel'], $code);
        }
    }

    public function testStoredContractTypeIsReturned(): void
    {
        $curriculum = $this->createCurriculumWith();
        $this->em->getConnection()->executeStatement("UPDATE curriculum SET contract_type = '" . ContractType::Freelance->value . "' WHERE id = " . (int) $curriculum->getId());

        $this->client->request('GET', '/curriculum/' . $curriculum->getId() . '?locale=en');

        self::assertSame('freelance', $this->json()['data']['contractType']);
        self::assertSame('Freelance', $this->json()['data']['contractTypeLabel']);
    }
}
