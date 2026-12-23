<?php

namespace App\Tests\Service;

use App\Entity\ServiceOption;
use App\Enum\ServiceOptionKind;
use App\Service\Quote\CatalogHasher;
use PHPUnit\Framework\TestCase;

final class CatalogHasherTest extends TestCase
{
    private function feature(string $code, int $price, bool $active = true, string $weeks = '1.00'): ServiceOption
    {
        return (new ServiceOption())->setKind(ServiceOptionKind::Feature)->setCode($code)->setPrice($price)->setWeeks($weeks)->setIsActive($active);
    }

    public function testHashIsStableAndIndependentOfOrder(): void
    {
        $hasher = new CatalogHasher();
        $a = $this->feature('example-a', 100);
        $b = $this->feature('example-b', 200);

        self::assertSame($hasher->hash([$a, $b]), $hasher->hash([$b, $a]));
        self::assertSame($hasher->hash([$a, $b]), $hasher->hash([$a, $b]));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hasher->hash([$a]));
    }

    public function testHashChangesWithThePriceOrTheDuration(): void
    {
        $hasher = new CatalogHasher();
        $base = $hasher->hash([$this->feature('example-a', 100)]);

        self::assertNotSame($base, $hasher->hash([$this->feature('example-a', 101)]));
        self::assertNotSame($base, $hasher->hash([$this->feature('example-a', 100, true, '1.50')]));
        self::assertNotSame($base, $hasher->hash([$this->feature('example-b', 100)]));
    }

    public function testInactiveOptionsAreIgnored(): void
    {
        $hasher = new CatalogHasher();
        $active = $this->feature('example-a', 100);

        self::assertSame($hasher->hash([$active]), $hasher->hash([$active, $this->feature('example-b', 500, false)]));
    }

    public function testHashChangesWhenAnActiveOptionIsAdded(): void
    {
        $hasher = new CatalogHasher();
        $active = $this->feature('example-a', 100);

        self::assertNotSame($hasher->hash([$active]), $hasher->hash([$active, $this->feature('example-b', 500)]));
    }

    public function testLabelsAndPositionDoNotAffectTheHash(): void
    {
        $hasher = new CatalogHasher();

        self::assertSame(
            $hasher->hash([$this->feature('example-a', 100)->setPosition(1)]),
            $hasher->hash([$this->feature('example-a', 100)->setPosition(9)->setIsExample(true)])
        );
    }
}
