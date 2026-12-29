<?php

namespace App\Tests\Functional;

use App\Command\SeedExampleProjectCommand;
use App\Entity\Picture;
use App\Entity\Project;
use App\Entity\ProjectI18n;
use App\Service\Shared\ImageUploadValidator;
use App\Service\Shared\PictureFileStorage;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('database')]
final class SeedExampleProjectCommandTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        if ($connection->isTransactionActive()) {
            $filesystem = new Filesystem();
            foreach ($connection->fetchFirstColumn('SELECT id FROM project WHERE is_example = true') as $id) {
                $filesystem->remove($this->uploadDir() . '/projects/' . $id);
            }
        }

        parent::tearDown();
    }

    public function testItCreatesTheExampleProjectWithItsGallery(): void
    {
        $tester = $this->runCommand();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());

        $project = $this->galleryProject();
        self::assertNotNull($project);
        self::assertTrue($project->isExample());
        self::assertNotNull($project->getStatus());
        self::assertCount(3, $project->getI18n());
        self::assertCount(3, $project->getPicture());

        $slugs = array_map(static fn (ProjectI18n $i18n): string => $i18n->getSlug(), $project->getI18n()->toArray());
        self::assertCount(3, array_unique($slugs));

        foreach ($project->getPicture() as $picture) {
            self::assertCount(3, $picture->getI18n());
            self::assertSame(1600, $picture->getWidth());
            self::assertSame(1000, $picture->getHeight());
            self::assertStringStartsWith('projects/' . $project->getId() . '/', $picture->getPath());

            $file = $this->uploadDir() . '/' . $picture->getPath();
            self::assertFileExists($file);
            self::assertSame(hash_file('sha256', $file), $picture->getSha256());
            self::assertSame(filesize($file), $picture->getBytesSize());
        }
    }

    public function testItIsIdempotent(): void
    {
        $this->runCommand();
        $first = $this->galleryProject();
        $paths = array_map(static fn (Picture $picture): string => $picture->getPath(), $first->getPicture()->toArray());
        $firstId = $first->getId();
        $this->em->clear();

        $tester = $this->runCommand();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString((string) $firstId, $tester->getDisplay());
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
        self::assertSame(3, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM picture WHERE project_id = ?', [$firstId]));

        foreach ($paths as $path) {
            self::assertFileExists($this->uploadDir() . '/' . $path);
        }
    }

    public function testResetRemovesTheOldProjectAndItsFilesThenRecreatesIt(): void
    {
        $this->runCommand();
        $old = $this->galleryProject();
        $oldId = $old->getId();
        $oldPaths = array_map(static fn (Picture $picture): string => $picture->getPath(), $old->getPicture()->toArray());
        $this->em->clear();

        $tester = $this->runCommand(['--reset' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());

        foreach ($oldPaths as $path) {
            self::assertFileDoesNotExist($this->uploadDir() . '/' . $path);
        }

        $this->em->clear();
        $new = $this->galleryProject();
        self::assertNotNull($new);
        self::assertNotSame($oldId, $new->getId());
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
        self::assertCount(3, $new->getPicture());

        foreach ($new->getPicture() as $picture) {
            self::assertFileExists($this->uploadDir() . '/' . $picture->getPath());
        }
    }

    public function testWithoutGalleryCreatesASecondProjectWithoutPictures(): void
    {
        $tester = $this->runCommand(['--without-gallery' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(2, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));

        $bare = $this->em->getRepository(ProjectI18n::class)->findOneBy(['slug' => 'example-project-without-gallery'])?->getProject();
        self::assertNotNull($bare);
        self::assertTrue($bare->isExample());
        self::assertCount(3, $bare->getI18n());
        self::assertCount(0, $bare->getPicture());
    }

    public function testSingleImageCreatesAProjectWithExactlyOnePicture(): void
    {
        $tester = $this->runCommand(['--single-image' => true, '--without-gallery' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(3, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));

        $single = $this->singleImageProject();
        self::assertNotNull($single);
        self::assertTrue($single->isExample());
        self::assertCount(3, $single->getI18n());
        self::assertCount(1, $single->getPicture());

        $picture = $single->getPicture()->first();
        self::assertCount(3, $picture->getI18n());
        self::assertSame(1600, $picture->getWidth());
        self::assertSame(1000, $picture->getHeight());
        self::assertFileExists($this->uploadDir() . '/' . $picture->getPath());
        self::assertCount(3, $this->galleryProject()->getPicture());
    }

    public function testSingleImageIsIdempotentAndResetRecreatesIt(): void
    {
        $this->runCommand(['--single-image' => true]);
        $first = $this->singleImageProject();
        $firstId = $first->getId();
        $oldPath = $first->getPicture()->first()->getPath();
        $this->em->clear();

        $again = $this->runCommand(['--single-image' => true]);

        self::assertSame(Command::SUCCESS, $again->getStatusCode());
        self::assertStringContainsString((string) $firstId, $again->getDisplay());
        self::assertSame(2, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM picture WHERE project_id = ?', [$firstId]));
        self::assertFileExists($this->uploadDir() . '/' . $oldPath);

        $reset = $this->runCommand(['--single-image' => true, '--reset' => true]);

        self::assertSame(Command::SUCCESS, $reset->getStatusCode());
        self::assertFileDoesNotExist($this->uploadDir() . '/' . $oldPath);
        self::assertDirectoryDoesNotExist($this->uploadDir() . '/projects/' . $firstId);

        $this->em->clear();
        $new = $this->singleImageProject();
        self::assertNotNull($new);
        self::assertNotSame($firstId, $new->getId());
        self::assertSame(2, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
        self::assertCount(1, $new->getPicture());
        self::assertFileExists($this->uploadDir() . '/' . $new->getPicture()->first()->getPath());
    }

    public function testResetWithoutSingleImageOptionAlsoDeletesTheSingleImageProject(): void
    {
        $this->runCommand(['--single-image' => true]);
        $this->em->clear();

        $this->runCommand(['--reset' => true]);
        $this->em->clear();

        self::assertNull($this->singleImageProject());
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
    }

    public function testSingleImageIsCreatedAfterTheGalleryProjectAlreadyExists(): void
    {
        $this->runCommand();
        $gallery = $this->galleryProject();
        $galleryId = $gallery->getId();
        $galleryPaths = array_map(static fn (Picture $picture): string => $picture->getPath(), $gallery->getPicture()->toArray());
        $this->em->clear();

        $tester = $this->runCommand(['--single-image' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString((string) $galleryId, $tester->getDisplay());
        self::assertNotNull($this->singleImageProject());
        self::assertSame($galleryId, $this->galleryProject()->getId());
        self::assertSame(4, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM picture WHERE project_id IN (SELECT id FROM project WHERE is_example = true)'));
        self::assertSame(4, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(DISTINCT sha256) FROM picture WHERE project_id IN (SELECT id FROM project WHERE is_example = true)'));

        foreach ($galleryPaths as $path) {
            self::assertFileExists($this->uploadDir() . '/' . $path);
        }

        $third = $this->runCommand(['--single-image' => true, '--without-gallery' => true]);

        self::assertSame(Command::SUCCESS, $third->getStatusCode());
        self::assertSame(3, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
    }

    public function testIncompleteProjectIsDetectedThenRepaired(): void
    {
        $this->runCommand(['--single-image' => true]);
        $gallery = $this->galleryProject();
        $galleryId = $gallery->getId();
        $galleryPaths = array_map(static fn (Picture $picture): string => $picture->getPath(), $gallery->getPicture()->toArray());
        $brokenId = $this->singleImageProject()->getId();
        $this->em->getConnection()->executeStatement('DELETE FROM picture WHERE project_id = ?', [$brokenId]);
        $this->em->clear();

        $detected = $this->runCommand(['--single-image' => true]);

        self::assertNotSame(Command::SUCCESS, $detected->getStatusCode());
        self::assertStringContainsString('example-project-single-image', $this->flat($detected->getDisplay()));
        self::assertStringContainsString('--repair', $this->flat($detected->getDisplay()));
        self::assertSame($brokenId, $this->singleImageProject()->getId());
        self::assertCount(0, $this->singleImageProject()->getPicture());
        $this->em->clear();

        $repaired = $this->runCommand(['--single-image' => true, '--repair' => true]);

        self::assertSame(Command::SUCCESS, $repaired->getStatusCode());
        $this->em->clear();
        $single = $this->singleImageProject();
        self::assertNotSame($brokenId, $single->getId());
        self::assertCount(1, $single->getPicture());
        self::assertCount(3, $single->getPicture()->first()->getI18n());
        self::assertFileExists($this->uploadDir() . '/' . $single->getPicture()->first()->getPath());
        self::assertSame($galleryId, $this->galleryProject()->getId());
        self::assertSame(2, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));

        foreach ($galleryPaths as $path) {
            self::assertFileExists($this->uploadDir() . '/' . $path);
        }

        $again = $this->runCommand(['--single-image' => true]);

        self::assertSame(Command::SUCCESS, $again->getStatusCode());
        self::assertSame($single->getId(), $this->singleImageProject()->getId());
    }

    public function testMissingFileMakesTheProjectIncomplete(): void
    {
        $this->runCommand();
        $gallery = $this->galleryProject();
        $path = $gallery->getPicture()->first()->getPath();
        unlink($this->uploadDir() . '/' . $path);
        $this->em->clear();

        $tester = $this->runCommand();

        self::assertNotSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString($this->flat($path), $this->flat($tester->getDisplay()));
    }

    public function testCountCreatesAVariedSeriesOfProjects(): void
    {
        $tester = $this->runCommand(['--count' => '10']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(11, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
        self::assertSame(10, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(DISTINCT p.creation_date) FROM project p JOIN project_i18n i ON i.project_id = p.id WHERE i.slug LIKE ?', ['example-list-%']));

        foreach (range(1, 10) as $number) {
            $project = $this->seriesProject(sprintf('example-list-%02d', $number));
            self::assertNotNull($project);
            self::assertTrue($project->isExample());
            self::assertCount($number === 6 ? 2 : 3, $project->getI18n());
            self::assertCount($number % 5 === 0 ? 1 : 0, $project->getPicture());

            foreach ($project->getI18n() as $i18n) {
                self::assertSame($number % 3 === 0, $i18n->getShortDescription() === null);
                self::assertSame($number % 2 === 0, $i18n->getProblem() !== null);
                self::assertSame($number === 4, mb_strlen($i18n->getLabel()) > 80);
            }

            foreach ($project->getPicture() as $picture) {
                self::assertFileExists($this->uploadDir() . '/' . $picture->getPath());
            }
        }
    }

    public function testCountIsIdempotentAndCanBeExtended(): void
    {
        $this->runCommand(['--count' => '10']);
        $first = $this->seriesProject('example-list-01')->getId();
        $this->em->clear();

        $again = $this->runCommand(['--count' => '10']);

        self::assertSame(Command::SUCCESS, $again->getStatusCode());
        self::assertSame(11, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
        self::assertSame($first, $this->seriesProject('example-list-01')->getId());

        $extended = $this->runCommand(['--count' => '12']);

        self::assertSame(Command::SUCCESS, $extended->getStatusCode());
        self::assertSame(13, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
        self::assertSame($first, $this->seriesProject('example-list-01')->getId());
    }

    public function testResetRemovesTheSeriesWithItsFilesAndKeepsRealProjects(): void
    {
        $real = $this->createProject('Real project', 'real-project', 'fr', 'en', 'ko');
        $realId = $real->getId();
        $this->em->clear();

        $this->runCommand(['--count' => '10']);
        $withImage = $this->seriesProject('example-list-05');
        $withImageId = $withImage->getId();
        $path = $withImage->getPicture()->first()->getPath();
        $this->em->clear();

        $tester = $this->runCommand(['--reset' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertNull($this->seriesProject('example-list-05'));
        self::assertFileDoesNotExist($this->uploadDir() . '/' . $path);
        self::assertDirectoryDoesNotExist($this->uploadDir() . '/projects/' . $withImageId);
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
        self::assertNotNull($this->em->getRepository(Project::class)->find($realId));
    }

    public function testInvalidCountIsRejected(): void
    {
        foreach (['0', '51', 'abc'] as $value) {
            $tester = $this->runCommand(['--count' => $value]);

            self::assertNotSame(Command::SUCCESS, $tester->getStatusCode());
        }

        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
    }

    public function testItRefusesToRunInProduction(): void
    {
        $container = static::getContainer();
        $command = new SeedExampleProjectCommand(
            $this->em,
            new PictureFileStorage(new Filesystem(), $this->uploadDir()),
            new ImageUploadValidator(),
            new Filesystem(),
            $container->get(TranslatorInterface::class),
            'prod',
            $this->uploadDir(),
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute([]);

        self::assertNotSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('prod', $tester->getDisplay());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM project WHERE is_example = true'));
    }

    private function runCommand(array $input = []): CommandTester
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:seed:example-project'));
        $tester->execute($input);

        return $tester;
    }

    private function seriesProject(string $slug): ?Project
    {
        return $this->em->getRepository(ProjectI18n::class)->findOneBy(['slug' => $slug])?->getProject();
    }

    private function flat(string $text): string
    {
        return preg_replace('/[\s!]+/', '', $text);
    }

    private function galleryProject(): ?Project
    {
        return $this->em->getRepository(ProjectI18n::class)->findOneBy(['slug' => 'example-project'])?->getProject();
    }

    private function singleImageProject(): ?Project
    {
        return $this->em->getRepository(ProjectI18n::class)->findOneBy(['slug' => 'example-project-single-image'])?->getProject();
    }

    private function uploadDir(): string
    {
        return static::getContainer()->getParameter('app.upload_dir');
    }
}
