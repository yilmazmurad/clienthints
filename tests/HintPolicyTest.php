<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Tests;

use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YilmazMurad\ClientHints\ClientHints;
use YilmazMurad\ClientHints\Hint;
use YilmazMurad\ClientHints\HintPolicy;
use YilmazMurad\ClientHints\Internal\HeaderUtil;

#[CoversClass(HintPolicy::class)]
#[CoversClass(HeaderUtil::class)]
final class HintPolicyTest extends TestCase
{
    public function testEmptyPolicyAddsNothing(): void
    {
        $policy = HintPolicy::create();
        self::assertNull($policy->acceptChValue());
        self::assertNull($policy->criticalChValue());
        self::assertNull($policy->permissionsPolicyValue());
        $response = $policy->applyTo(new Response());
        self::assertSame([], $response->getHeaders());
    }

    public function testAcceptIsOrderedAndDeduplicated(): void
    {
        $policy = HintPolicy::create()->accept(Hint::DPR, Hint::UA_MODEL)->accept(Hint::UA_MODEL, Hint::UA_ARCH);
        self::assertSame([Hint::UA_ARCH, Hint::UA_MODEL, Hint::DPR], $policy->acceptedHints());
        self::assertSame('sec-ch-ua-arch, sec-ch-ua-model, sec-ch-dpr', $policy->acceptChValue());
    }

    public function testPolicyIsImmutable(): void
    {
        $base = HintPolicy::create();
        $base->accept(Hint::DPR);
        $base->critical(Hint::DPR);
        $base->delegate(Hint::DPR, 'https://cdn.example');
        self::assertSame([], $base->acceptedHints());
        self::assertNull($base->permissionsPolicyValue());
    }

    public function testCriticalImpliesAccept(): void
    {
        $policy = HintPolicy::create()->accept(Hint::UA_ARCH)->critical(Hint::PREFERS_COLOR_SCHEME);
        self::assertSame([Hint::UA_ARCH, Hint::PREFERS_COLOR_SCHEME], $policy->acceptedHints());
        self::assertSame([Hint::PREFERS_COLOR_SCHEME], $policy->criticalHints());
        self::assertSame('sec-ch-prefers-color-scheme', $policy->criticalChValue());
    }

    public function testApplyToSetsHeadersAndVaryForCritical(): void
    {
        $policy = HintPolicy::create()->accept(Hint::DPR)->critical(Hint::PREFERS_COLOR_SCHEME);
        $response = $policy->applyTo((new Response())->withHeader('Vary', 'Accept-Encoding'));
        self::assertSame('sec-ch-dpr, sec-ch-prefers-color-scheme', $response->getHeaderLine('Accept-CH'));
        self::assertSame('sec-ch-prefers-color-scheme', $response->getHeaderLine('Critical-CH'));
        self::assertSame('Accept-Encoding, Sec-CH-Prefers-Color-Scheme', $response->getHeaderLine('Vary'));
        self::assertFalse($response->hasHeader('Permissions-Policy'));
    }

    public function testDelegation(): void
    {
        $policy = HintPolicy::create()
            ->delegate(Hint::DPR, 'https://CDN.example.com', 'https://img.example.com:443/')
            ->delegate(Hint::VIEWPORT_WIDTH, 'self')
            ->delegate(Hint::DPR, 'https://cdn.example.com', 'http://localhost:8080');
        self::assertSame(
            'ch-dpr=(self "https://cdn.example.com" "https://img.example.com" "http://localhost:8080"), ch-viewport-width=(self)',
            $policy->permissionsPolicyValue(),
        );
        self::assertSame([Hint::DPR, Hint::VIEWPORT_WIDTH], $policy->acceptedHints());
    }

    public function testWildcardDelegationCollapses(): void
    {
        $policy = HintPolicy::create()->delegate(Hint::UA_MODEL, 'https://a.example', '*');
        self::assertSame('ch-ua-model=*', $policy->permissionsPolicyValue());
        $response = $policy->applyTo(new Response());
        self::assertSame('ch-ua-model=*', $response->getHeaderLine('Permissions-Policy'));
    }

    public function testPermissionsPolicyMergesWithExistingDirectives(): void
    {
        $policy = HintPolicy::create()
            ->delegate(Hint::DPR, 'https://cdn.example')
            ->delegate(Hint::UA_MODEL, 'https://cdn.example');
        $response = $policy->applyTo((new Response())->withHeader('Permissions-Policy', 'geolocation=(), ch-ua-model=()'));
        self::assertSame('geolocation=(), ch-ua-model=(), ch-dpr=(self "https://cdn.example")', $response->getHeaderLine('Permissions-Policy'));
    }

    public function testPermissionsPolicyUntouchedWhenAllFeaturesAlreadyDeclared(): void
    {
        $policy = HintPolicy::create()->delegate(Hint::DPR, 'https://cdn.example');
        $response = $policy->applyTo((new Response())->withHeader('Permissions-Policy', 'CH-DPR=()'));
        self::assertSame('CH-DPR=()', $response->getHeaderLine('Permissions-Policy'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidOrigins(): iterable
    {
        yield 'path' => ['https://cdn.example/images'];
        yield 'no scheme' => ['cdn.example'];
        yield 'ftp' => ['ftp://cdn.example'];
        yield 'quote injection' => ['https://a"b'];
        yield 'port zero' => ['https://cdn.example:0'];
        yield 'port too big' => ['https://cdn.example:70000'];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidOrigins')]
    public function testInvalidOriginsAreRejected(string $origin): void
    {
        $this->expectException(\InvalidArgumentException::class);
        HintPolicy::create()->delegate(Hint::DPR, $origin);
    }

    public function testIpv6Origin(): void
    {
        $policy = HintPolicy::create()->delegate(Hint::DPR, 'https://[::1]:8443');
        self::assertSame('ch-dpr=(self "https://[::1]:8443")', $policy->permissionsPolicyValue());
    }

    public function testMissingCritical(): void
    {
        $policy = HintPolicy::create()->critical(Hint::PREFERS_COLOR_SCHEME, Hint::UA_MOBILE);
        self::assertSame(
            [Hint::UA_MOBILE, Hint::PREFERS_COLOR_SCHEME],
            $policy->missingCritical(new ClientHints()),
        );
        self::assertSame(
            [Hint::PREFERS_COLOR_SCHEME],
            $policy->missingCritical(new ClientHints(['Sec-CH-UA-Mobile' => '?0'])),
        );
        self::assertSame([], $policy->missingCritical(new ClientHints([
            'Sec-CH-UA-Mobile' => '?0',
            'Sec-CH-Prefers-Color-Scheme' => '"dark"',
        ])));
    }

    public function testVaryHelperKeepsWildcardAndDeduplicates(): void
    {
        $star = HeaderUtil::addVary((new Response())->withHeader('Vary', '*'), ['Sec-CH-DPR']);
        self::assertSame('*', $star->getHeaderLine('Vary'));
        $dup = HeaderUtil::addVary((new Response())->withHeader('Vary', 'sec-ch-dpr'), ['Sec-CH-DPR']);
        self::assertSame('sec-ch-dpr', $dup->getHeaderLine('Vary'));
        $none = new Response();
        self::assertSame($none, HeaderUtil::addVary($none, []));
        self::assertSame(['a', 'b'], HeaderUtil::splitList(' a, ,b ,'));
    }
}
