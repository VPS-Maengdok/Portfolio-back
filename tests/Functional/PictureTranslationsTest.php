<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[Group('database')]
final class PictureTranslationsTest extends DatabaseTestCase
{
    private array $createdIds = [];

    protected function tearDown(): void
    {
        foreach ($this->createdIds as $id) {
            $this->client->request('DELETE', '/picture/' . $id, server: $this->adminHeaders());
        }

        parent::tearDown();
    }

    private function upload(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'picture-');
        $image = imagecreatetruecolor(8, 8);
        imagefill($image, 0, 0, imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        imagesetpixel($image, 0, 0, imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        imagepng($image, $path);

        return new UploadedFile($path, 'capture.png', null, null, true);
    }

    private function translations(array $alts): array
    {
        $rows = [];
        foreach ($alts as $code => $alt) {
            $rows[] = ['alt' => $alt, 'locale' => (string) $this->locale($code)->getId()];
        }

        return $rows;
    }

    private function post(string $uri, array $parameters, bool $withFile = true): void
    {
        $this->client->request('POST', $uri, $parameters, $withFile ? ['file' => $this->upload()] : [], $this->adminHeaders());
    }

    private function createPicture(int $projectId, array $alts): array
    {
        $this->post('/picture/', ['slug' => 'capture-' . bin2hex(random_bytes(3)), 'project' => (string) $projectId, 'i18n' => $this->translations($alts)]);

        self::assertResponseStatusCodeSame(201);
        $data = $this->json()['data'];
        $this->createdIds[] = $data['id'];

        return $data;
    }

    public function testCreationStoresOneTranslationPerLocaleAndReturnsThemAll(): void
    {
        $project = $this->createProject('Example', 'example', 'fr', 'en', 'ko');

        $data = $this->createPicture($project->getId(), ['fr' => 'Capture', 'en' => 'Screenshot', 'ko' => '스크린샷']);

        self::assertCount(3, $data['i18n']);
        self::assertSame(['Capture', 'Screenshot', '스크린샷'], array_column($data['i18n'], 'alt'));
        self::assertArrayNotHasKey('alt', $data);
    }

    public function testTheUrlIsTheConfiguredBaseFollowedByThePath(): void
    {
        $project = $this->createProject('Example', 'example', 'en');

        $data = $this->createPicture($project->getId(), ['en' => 'Screenshot']);

        self::assertSame('https://back.example.test/uploads/' . $data['path'], $data['url']);
        self::assertMatchesRegularExpression('#^projects/' . $project->getId() . '/[a-f0-9]{32}\.webp$#', $data['path']);
    }

    public function testEachLocaleReadsItsOwnAlt(): void
    {
        $project = $this->createProject('Example', 'example', 'fr', 'en', 'ko');
        $picture = $this->createPicture($project->getId(), ['fr' => 'Capture', 'en' => 'Screenshot', 'ko' => '스크린샷']);

        foreach (['fr' => 'Capture', 'en' => 'Screenshot', 'ko' => '스크린샷'] as $code => $alt) {
            $this->client->request('GET', '/picture/' . $picture['id'] . '?locale=' . $code);

            self::assertResponseStatusCodeSame(200);
            self::assertSame($alt, $this->json()['data']['alt']);

            $this->client->request('GET', '/project/' . $project->getId() . '?locale=' . $code);

            self::assertResponseStatusCodeSame(200);
            self::assertSame($alt, $this->json()['data']['picture'][0]['alt']);
            self::assertSame($picture['url'], $this->json()['data']['picture'][0]['url']);
        }
    }

    public function testTheListReadsTheAltInTheRequestedLocale(): void
    {
        $project = $this->createProject('Example', 'example', 'fr', 'en');
        $picture = $this->createPicture($project->getId(), ['fr' => 'Capture', 'en' => 'Screenshot']);

        $this->client->request('GET', '/picture/?locale=en');

        self::assertResponseStatusCodeSame(200);
        $entries = array_values(array_filter($this->json()['data'], static fn (array $entry): bool => $entry['id'] === $picture['id']));
        self::assertSame('Screenshot', $entries[0]['alt']);
    }

    public function testAProjectWithoutPictureHasAnEmptyList(): void
    {
        $project = $this->createProject('Example', 'example', 'en');

        $this->client->request('GET', '/project/' . $project->getId() . '?locale=en');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->json()['data']['picture']);

        $this->client->request('GET', '/project/?locale=en');

        $entries = array_values(array_filter($this->json()['data'], static fn (array $entry): bool => $entry['id'] === $project->getId()));
        self::assertSame([], $entries[0]['picture']);
    }

    public function testAnUpdateReplacesAnExistingTranslationAndAddsAMissingOne(): void
    {
        $project = $this->createProject('Example', 'example', 'fr', 'en', 'ko');
        $picture = $this->createPicture($project->getId(), ['fr' => 'Capture', 'en' => 'Screenshot']);

        $this->post('/picture/' . $picture['id'], ['project' => (string) $project->getId(), 'i18n' => $this->translations(['en' => 'Screenshot of the app', 'ko' => '스크린샷'])], false);

        self::assertResponseStatusCodeSame(200);
        $byLocale = [];
        foreach ($this->json()['data']['i18n'] as $row) {
            $byLocale[$row['locale']] = $row['alt'];
        }
        self::assertSame('Capture', $byLocale[$this->locale('fr')->getId()]);
        self::assertSame('Screenshot of the app', $byLocale[$this->locale('en')->getId()]);
        self::assertSame('스크린샷', $byLocale[$this->locale('ko')->getId()]);
        self::assertSame($picture['path'], $this->json()['data']['path']);
    }

    public function testAnUpdateOfAnExistingLocaleChangesTheTranslationInPlace(): void
    {
        $project = $this->createProject('Example', 'example', 'fr', 'en');
        $picture = $this->createPicture($project->getId(), ['fr' => 'Capture', 'en' => 'Screenshot']);
        $before = $this->em->getConnection()->fetchAllAssociative('SELECT id, alt FROM picture_i18n WHERE picture_id = ' . $picture['id'] . ' ORDER BY id');

        $this->post('/picture/' . $picture['id'], ['project' => (string) $project->getId(), 'i18n' => $this->translations(['en' => 'Screenshot of the app'])], false);

        self::assertResponseStatusCodeSame(200);
        $after = $this->em->getConnection()->fetchAllAssociative('SELECT id, alt FROM picture_i18n WHERE picture_id = ' . $picture['id'] . ' ORDER BY id');
        self::assertCount(2, $after);
        self::assertSame(array_column($before, 'id'), array_column($after, 'id'));
        self::assertSame(['Capture', 'Screenshot of the app'], array_column($after, 'alt'));
    }

    public function testAnUpdateWithoutTranslationsKeepsTheExistingOnes(): void
    {
        $project = $this->createProject('Example', 'example', 'en');
        $picture = $this->createPicture($project->getId(), ['en' => 'Screenshot']);

        $this->post('/picture/' . $picture['id'], ['project' => (string) $project->getId()], false);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['Screenshot'], array_column($this->json()['data']['i18n'], 'alt'));
    }

    public function testARepeatedLocaleIsRefused(): void
    {
        $project = $this->createProject('Example', 'example', 'en');
        $en = (string) $this->locale('en')->getId();

        $this->post('/picture/', ['slug' => 'capture', 'project' => (string) $project->getId(), 'i18n' => [['alt' => 'One', 'locale' => $en], ['alt' => 'Two', 'locale' => $en]]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('error.validation_failed', $this->json()['request']['key']);
        self::assertSame('i18n.duplicate_locale', $this->json()['data']['violations'][0]['key']);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM picture'));
    }

    public function testABlankAltIsRefused(): void
    {
        $project = $this->createProject('Example', 'example', 'en');

        $this->post('/picture/', ['slug' => 'capture', 'project' => (string) $project->getId(), 'i18n' => [['alt' => '', 'locale' => (string) $this->locale('en')->getId()]]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('i18n[0].alt', $this->json()['data']['violations'][0]['path']);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM picture'));
    }

    public function testTranslationsAreDeletedWithThePicture(): void
    {
        $project = $this->createProject('Example', 'example', 'en');
        $picture = $this->createPicture($project->getId(), ['en' => 'Screenshot']);

        $this->client->request('DELETE', '/picture/' . $picture['id'], server: $this->adminHeaders());

        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM picture_i18n WHERE picture_id = ' . $picture['id']));
        $this->createdIds = [];
    }
}
