<?php

namespace App\Tests\DTO;

use App\DTO\CompanyDTO;
use App\DTO\I18n\ProjectI18nDTO;
use App\DTO\PictureDTO;
use App\DTO\ProjectDTO;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Uses the validator of the application with the groups used by the controllers.
 */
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
        $dto->label = 'label';
        $dto->slug = $slug;
        $dto->width = 10;
        $dto->height = 10;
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

    public function testDefaultGroupConstraintsAreEnforced(): void
    {
        $dto = new CompanyDTO();
        $dto->label = 'x';
        $dto->city = 'y';
        $dto->country = 1;
        $dto->url = 'javascript:alert(1)';

        self::assertGreaterThan(0, count($this->validator()->validate($dto, null, self::CREATE)));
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
}
