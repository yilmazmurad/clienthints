<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Tests;

use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YilmazMurad\ClientHints\Brand;
use YilmazMurad\ClientHints\ClientHints;
use YilmazMurad\ClientHints\Hint;

#[CoversClass(ClientHints::class)]
final class ClientHintsTest extends TestCase
{
    private const array CHROME = [
        'Sec-CH-UA' => '"Google Chrome";v="131", "Chromium";v="131", "Not_A Brand";v="24"',
        'Sec-CH-UA-Mobile' => '?0',
        'Sec-CH-UA-Platform' => '"Windows"',
        'Sec-CH-UA-Platform-Version' => '"15.0.0"',
        'Sec-CH-UA-Arch' => '"x86"',
        'Sec-CH-UA-Bitness' => '"64"',
        'Sec-CH-UA-Model' => '""',
        'Sec-CH-UA-Full-Version-List' => '"Google Chrome";v="131.0.6778.86", "Chromium";v="131.0.6778.86", "Not_A Brand";v="24.0.0.0"',
        'Sec-CH-UA-WoW64' => '?0',
        'Sec-CH-UA-Form-Factors' => '"Desktop"',
    ];

    public function testParsesTypicalChromeDesktop(): void
    {
        $hints = new ClientHints(self::CHROME);
        self::assertCount(3, $hints->brands());
        self::assertSame('Google Chrome', $hints->brands()[0]->name);
        self::assertFalse($hints->mobile());
        self::assertSame('Windows', $hints->platform());
        self::assertSame('15.0.0', $hints->platformVersion());
        self::assertSame('x86', $hints->arch());
        self::assertSame('64', $hints->bitness());
        self::assertSame('', $hints->model());
        self::assertFalse($hints->wow64());
        self::assertSame(['Desktop'], $hints->formFactors());
        $primary = $hints->primaryBrand();
        self::assertInstanceOf(Brand::class, $primary);
        self::assertSame('Google Chrome', $primary->name);
        self::assertSame('131.0.6778.86', $primary->version);
        self::assertTrue($hints->hasBrand('chromium'));
        self::assertFalse($hints->hasBrand('Firefox'));
    }

    public function testParsesAndroidMobile(): void
    {
        $hints = new ClientHints([
            'sec-ch-ua' => '"Chromium";v="131", "Not_A Brand";v="24"',
            'sec-ch-ua-mobile' => '?1',
            'sec-ch-ua-platform' => '"Android"',
            'sec-ch-ua-model' => '"Pixel 9"',
            'sec-ch-ua-form-factors' => '"Mobile", "Tablet"',
        ]);
        self::assertTrue($hints->mobile());
        self::assertSame('Android', $hints->platform());
        self::assertSame('Pixel 9', $hints->model());
        self::assertSame(['Mobile', 'Tablet'], $hints->formFactors());
        $primary = $hints->primaryBrand();
        self::assertNotNull($primary);
        self::assertSame('Chromium', $primary->name, 'falls back to Chromium when no vendor brand');
        self::assertSame(131, $primary->majorVersion());
    }

    public function testPrimaryBrandNullWhenOnlyGrease(): void
    {
        self::assertNull((new ClientHints(['Sec-CH-UA' => '"Not A(Brand";v="99"']))->primaryBrand());
        self::assertNull((new ClientHints())->primaryBrand());
    }

    public function testBrandWithoutVersionOrNonStringEntriesIsTolerated(): void
    {
        $hints = new ClientHints(['Sec-CH-UA' => '"Edge", token, ("x"), "Opera";v=12']);
        $brands = $hints->brands();
        self::assertCount(2, $brands);
        self::assertSame('', $brands[0]->version);
        self::assertSame('', $brands[1]->version);
    }

    public function testMalformedHeadersAreTreatedAsAbsent(): void
    {
        $hints = new ClientHints([
            'Sec-CH-UA' => '"Chromium";v="131",',
            'Sec-CH-UA-Mobile' => '1',
            'Sec-CH-UA-Platform' => 'Windows',
            'Sec-CH-UA-Form-Factors' => '"Desktop',
            'Sec-CH-DPR' => 'abc',
            'Sec-CH-Prefers-Color-Scheme' => '"blue"',
        ]);
        self::assertSame([], $hints->brands());
        self::assertNull($hints->mobile());
        self::assertNull($hints->platform());
        self::assertSame([], $hints->formFactors());
        self::assertNull($hints->dpr());
        self::assertNull($hints->prefersColorScheme());
        self::assertTrue($hints->has(Hint::UA), 'header is still present');
    }

    public function testMissingHintsReturnNullOrEmpty(): void
    {
        $hints = new ClientHints();
        self::assertSame([], $hints->brands());
        self::assertSame([], $hints->fullVersionList());
        self::assertNull($hints->mobile());
        self::assertNull($hints->dpr());
        self::assertNull($hints->rtt());
        self::assertNull($hints->ect());
        self::assertFalse($hints->saveData());
        self::assertNull($hints->prefersReducedMotion());
        self::assertFalse($hints->has(Hint::UA));
        self::assertNull($hints->raw(Hint::UA));
    }

    public function testDeviceHintsPreferPrefixedHeaders(): void
    {
        $hints = new ClientHints([
            'Sec-CH-DPR' => '2.625',
            'DPR' => '1',
            'Sec-CH-Width' => '411',
            'Sec-CH-Viewport-Width' => '412',
            'Sec-CH-Viewport-Height' => '915',
            'Sec-CH-Device-Memory' => '8',
        ]);
        self::assertSame(2.625, $hints->dpr());
        self::assertSame(411, $hints->width());
        self::assertSame(412, $hints->viewportWidth());
        self::assertSame(915, $hints->viewportHeight());
        self::assertSame(8.0, $hints->deviceMemory());
    }

    public function testDeviceHintsFallBackToLegacyHeaders(): void
    {
        $hints = new ClientHints([
            'DPR' => '3',
            'Width' => '320.4',
            'Viewport-Width' => '360',
            'Device-Memory' => '0.5',
        ]);
        self::assertSame(3.0, $hints->dpr());
        self::assertSame(321, $hints->width(), 'width is rounded up');
        self::assertSame(360, $hints->viewportWidth());
        self::assertSame(0.5, $hints->deviceMemory());
        self::assertNull($hints->viewportHeight());
    }

    public function testNonPositiveDeviceValuesAreRejected(): void
    {
        $hints = new ClientHints(['Sec-CH-DPR' => '0', 'Sec-CH-Width' => '-5', 'Device-Memory' => '0', 'RTT' => '-1', 'Downlink' => '-2']);
        self::assertNull($hints->dpr());
        self::assertNull($hints->width());
        self::assertNull($hints->deviceMemory());
        self::assertNull($hints->rtt());
        self::assertNull($hints->downlink());
    }

    public function testNumbersMayBeStructuredFieldsWithParameters(): void
    {
        $hints = new ClientHints(['Sec-CH-DPR' => '2.0;foo=1']);
        self::assertSame(2.0, $hints->dpr());
    }

    public function testNetworkHints(): void
    {
        $hints = new ClientHints(['RTT' => '125', 'Downlink' => '1.55', 'ECT' => '3G', 'Save-Data' => 'on']);
        self::assertSame(125, $hints->rtt());
        self::assertSame(1.55, $hints->downlink());
        self::assertSame('3g', $hints->ect());
        self::assertTrue($hints->saveData());
        self::assertTrue($hints->prefersLiteExperience());
    }

    /**
     * @return iterable<string, array{array<string, string>, bool}>
     */
    public static function liteCases(): iterable
    {
        yield 'nothing' => [[], false];
        yield 'fast 4g' => [['ECT' => '4g', 'Device-Memory' => '4'], false];
        yield 'save-data with params' => [['Save-Data' => 'On; foo'], true];
        yield 'save-data off' => [['Save-Data' => 'off'], false];
        yield 'slow-2g' => [['ECT' => 'slow-2g'], true];
        yield 'quoted 2g' => [['ECT' => '"2g"'], true];
        yield 'unknown ect' => [['ECT' => '5g'], false];
        yield 'low memory' => [['Sec-CH-Device-Memory' => '0.5'], true];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('liteCases')]
    public function testPrefersLiteExperience(array $headers, bool $expected): void
    {
        self::assertSame($expected, (new ClientHints($headers))->prefersLiteExperience());
    }

    public function testPreferenceHints(): void
    {
        $hints = new ClientHints([
            'Sec-CH-Prefers-Color-Scheme' => '"dark"',
            'Sec-CH-Prefers-Reduced-Motion' => '"reduce"',
            'Sec-CH-Prefers-Reduced-Transparency' => '"no-preference"',
        ]);
        self::assertSame('dark', $hints->prefersColorScheme());
        self::assertTrue($hints->prefersReducedMotion());
        self::assertFalse($hints->prefersReducedTransparency());
    }

    public function testPreferenceHintsAcceptTokens(): void
    {
        $hints = new ClientHints(['Sec-CH-Prefers-Color-Scheme' => 'Light', 'Sec-CH-Prefers-Reduced-Motion' => 'whatever']);
        self::assertSame('light', $hints->prefersColorScheme());
        self::assertNull($hints->prefersReducedMotion());
    }

    public function testDeprecatedFullVersion(): void
    {
        $hints = new ClientHints(['Sec-CH-UA-Full-Version' => '"131.0.6778.86"']);
        self::assertSame('131.0.6778.86', $hints->fullVersion());
    }

    public function testMultipleHeaderValuesAreJoined(): void
    {
        $hints = new ClientHints(['Sec-CH-UA' => ['"A";v="1"', '"B";v="2"']]);
        self::assertCount(2, $hints->brands());
        $dup = new ClientHints(['sec-ch-ua' => '"A";v="1"', 'SEC-CH-UA' => '"B";v="2"']);
        self::assertCount(2, $dup->brands());
    }

    public function testIgnoresUnrelatedAndNumericKeyedHeaders(): void
    {
        $hints = new ClientHints(['User-Agent' => 'Mozilla/5.0', 0 => 'x']);
        self::assertSame([], $hints->present());
    }

    public function testFromMessage(): void
    {
        $request = new ServerRequest('GET', 'https://example.com/', ['Sec-CH-UA-Platform' => '"macOS"', 'Accept' => 'text/html']);
        $hints = ClientHints::fromMessage($request);
        self::assertSame([Hint::UA_PLATFORM], $hints->present());
        self::assertSame('macOS', $hints->platform());
        self::assertSame('macOS', ClientHints::fromHeaders(['Sec-CH-UA-Platform' => '"macOS"'])->platform());
    }

    public function testAccessTracking(): void
    {
        $hints = new ClientHints(['Sec-CH-UA-Mobile' => '?1', 'Sec-CH-DPR' => '2']);
        self::assertSame([], $hints->accessedHints());
        $hints->mobile();
        $hints->dpr();
        $hints->platform();
        self::assertSame([Hint::UA_MOBILE, Hint::UA_PLATFORM, Hint::DPR], $hints->accessedHints());
        $hints->resetAccessLog();
        self::assertSame([], $hints->accessedHints());
    }

    public function testLegacyFallbackIsTrackedOnlyWhenConsulted(): void
    {
        $prefixed = new ClientHints(['Sec-CH-DPR' => '2']);
        $prefixed->dpr();
        self::assertSame([Hint::DPR], $prefixed->accessedHints());
        $legacy = new ClientHints(['DPR' => '2']);
        $legacy->dpr();
        self::assertSame([Hint::DPR, Hint::DPR_LEGACY], $legacy->accessedHints());
        $prefixedWidth = new ClientHints(['Sec-CH-Width' => '100']);
        $prefixedWidth->width();
        self::assertSame([Hint::WIDTH], $prefixedWidth->accessedHints());
    }

    public function testToArrayDoesNotTrackAccess(): void
    {
        $hints = new ClientHints(self::CHROME + ['ECT' => '4g', 'Sec-CH-DPR' => '1.5']);
        $array = $hints->toArray();
        self::assertSame('Google Chrome', $array['brand']);
        self::assertSame('131.0.6778.86', $array['brandVersion']);
        self::assertSame(['Google Chrome/131', 'Chromium/131', 'Not_A Brand/24'], $array['brands']);
        self::assertSame('Windows', $array['platform']);
        self::assertSame(1.5, $array['dpr']);
        self::assertSame('4g', $array['ect']);
        self::assertFalse($array['saveData']);
        self::assertSame([], $hints->accessedHints());
        $hints->platform();
        self::assertSame([Hint::UA_PLATFORM], $hints->accessedHints());
    }

    public function testInfiniteNumbersAreRejected(): void
    {
        self::assertNull((new ClientHints(['DPR' => '1e999']))->dpr());
    }
}
