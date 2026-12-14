<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YilmazMurad\ClientHints\Hint;

#[CoversClass(Hint::class)]
final class HintTest extends TestCase
{
    public function testLookupIsCaseInsensitive(): void
    {
        self::assertSame(Hint::UA_MODEL, Hint::fromHeaderName('sec-ch-ua-model'));
        self::assertSame(Hint::UA_WOW64, Hint::fromHeaderName(' SEC-CH-UA-WOW64 '));
        self::assertSame(Hint::DPR_LEGACY, Hint::fromHeaderName('dpr'));
        self::assertNull(Hint::fromHeaderName('User-Agent'));
    }

    public function testTokenIsLowerCaseHeaderName(): void
    {
        self::assertSame('sec-ch-ua-full-version-list', Hint::UA_FULL_VERSION_LIST->token());
        self::assertSame('Sec-CH-UA-Full-Version-List', Hint::UA_FULL_VERSION_LIST->headerName());
    }

    /**
     * @return iterable<array{Hint, string}>
     */
    public static function features(): iterable
    {
        yield [Hint::UA, 'ch-ua'];
        yield [Hint::UA_ARCH, 'ch-ua-arch'];
        yield [Hint::DPR, 'ch-dpr'];
        yield [Hint::DPR_LEGACY, 'ch-dpr'];
        yield [Hint::VIEWPORT_WIDTH_LEGACY, 'ch-viewport-width'];
        yield [Hint::SAVE_DATA, 'ch-save-data'];
        yield [Hint::ECT, 'ch-ect'];
        yield [Hint::PREFERS_COLOR_SCHEME, 'ch-prefers-color-scheme'];
    }

    #[DataProvider('features')]
    public function testPermissionsPolicyFeature(Hint $hint, string $feature): void
    {
        self::assertSame($feature, $hint->permissionsPolicyFeature());
    }

    public function testLowEntropyHints(): void
    {
        $low = array_values(array_filter(Hint::cases(), static fn (Hint $h): bool => $h->isLowEntropy()));
        self::assertSame([Hint::UA, Hint::UA_MOBILE, Hint::UA_PLATFORM, Hint::SAVE_DATA], $low);
    }

    public function testDeprecatedHints(): void
    {
        self::assertTrue(Hint::UA_FULL_VERSION->isDeprecated());
        self::assertTrue(Hint::WIDTH_LEGACY->isDeprecated());
        self::assertFalse(Hint::WIDTH->isDeprecated());
        self::assertFalse(Hint::UA->isDeprecated());
    }

    public function testEveryHintRoundTrips(): void
    {
        foreach (Hint::cases() as $hint) {
            self::assertSame($hint, Hint::fromHeaderName($hint->token()));
        }
    }
}
