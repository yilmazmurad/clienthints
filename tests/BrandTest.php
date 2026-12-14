<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YilmazMurad\ClientHints\Brand;

#[CoversClass(Brand::class)]
final class BrandTest extends TestCase
{
    /**
     * @return iterable<array{string, bool}>
     */
    public static function greaseNames(): iterable
    {
        yield ['Not_A Brand', true];
        yield ['Not A(Brand', true];
        yield ['Not)A;Brand', true];
        yield ['Not/A)Brand', true];
        yield ['Not.A/Brand', true];
        yield ['Not:A-Brand', true];
        yield ['Not=A?Brand', true];
        yield ['Not?A_Brand', true];
        yield ['Google Chrome', false];
        yield ['Chromium', false];
        yield ['Notable Brand', false];
    }

    #[DataProvider('greaseNames')]
    public function testGreaseDetection(string $name, bool $grease): void
    {
        self::assertSame($grease, (new Brand($name, '1'))->isGrease());
    }

    public function testMajorVersion(): void
    {
        self::assertSame(131, (new Brand('Google Chrome', '131.0.6778.86'))->majorVersion());
        self::assertSame(24, (new Brand('X', '24'))->majorVersion());
        self::assertNull((new Brand('X', ''))->majorVersion());
    }

    public function testToString(): void
    {
        self::assertSame('Microsoft Edge/131', (string) new Brand('Microsoft Edge', '131'));
    }
}
