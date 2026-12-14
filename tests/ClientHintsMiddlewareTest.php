<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Tests;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use YilmazMurad\ClientHints\ClientHints;
use YilmazMurad\ClientHints\ClientHintsMiddleware;
use YilmazMurad\ClientHints\Hint;
use YilmazMurad\ClientHints\HintPolicy;

#[CoversClass(ClientHintsMiddleware::class)]
final class ClientHintsMiddlewareTest extends TestCase
{
    /**
     * @param \Closure(ServerRequestInterface): ResponseInterface $fn
     */
    private static function handler(\Closure $fn): RequestHandlerInterface
    {
        return new class ($fn) implements RequestHandlerInterface {
            /**
             * @param \Closure(ServerRequestInterface): ResponseInterface $fn
             */
            public function __construct(private \Closure $fn)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return ($this->fn)($request);
            }
        };
    }

    /**
     * @param array<string, string> $headers
     */
    private static function request(string $uri = 'https://example.com/', array $headers = []): ServerRequestInterface
    {
        return new ServerRequest('GET', $uri, $headers);
    }

    public function testAttachesHintsAndAdvertisesPolicy(): void
    {
        $seen = null;
        $middleware = new ClientHintsMiddleware(HintPolicy::create()->accept(Hint::UA_MODEL)->critical(Hint::UA_MOBILE));
        $response = $middleware->process(
            self::request(headers: ['Sec-CH-UA-Mobile' => '?1']),
            self::handler(static function (ServerRequestInterface $request) use (&$seen): ResponseInterface {
                $seen = ClientHintsMiddleware::hints($request);
                $seen->mobile();

                return new Response(200, ['Content-Type' => 'text/html']);
            }),
        );
        self::assertInstanceOf(ClientHints::class, $seen);
        self::assertSame([Hint::UA_MOBILE], $seen->present());
        self::assertSame('sec-ch-ua-mobile, sec-ch-ua-model', $response->getHeaderLine('Accept-CH'));
        self::assertSame('sec-ch-ua-mobile', $response->getHeaderLine('Critical-CH'));
        self::assertSame('Sec-CH-UA-Mobile', $response->getHeaderLine('Vary'));
    }

    public function testAutoVaryListsOnlyConsultedHints(): void
    {
        $middleware = new ClientHintsMiddleware();
        $response = $middleware->process(
            self::request(headers: ['Sec-CH-UA-Mobile' => '?1', 'Sec-CH-UA-Platform' => '"Android"']),
            self::handler(static function (ServerRequestInterface $request): ResponseInterface {
                $mobile = ClientHintsMiddleware::hints($request)->mobile();

                return (new Response(200, ['Vary' => 'Accept-Encoding']))->withHeader('X-Mobile', $mobile === true ? 'yes' : 'no');
            }),
        );
        self::assertSame('yes', $response->getHeaderLine('X-Mobile'));
        self::assertSame('Accept-Encoding, Sec-CH-UA-Mobile', $response->getHeaderLine('Vary'));
        self::assertFalse($response->hasHeader('Accept-CH'));
    }

    public function testNoVaryWhenHandlerIgnoresHints(): void
    {
        $response = (new ClientHintsMiddleware())->process(
            self::request(headers: ['Sec-CH-UA-Mobile' => '?1']),
            self::handler(static fn (): ResponseInterface => new Response()),
        );
        self::assertFalse($response->hasHeader('Vary'));
    }

    public function testAutoVaryCanBeDisabled(): void
    {
        $response = (new ClientHintsMiddleware(autoVary: false))->process(
            self::request(),
            self::handler(static function (ServerRequestInterface $request): ResponseInterface {
                ClientHintsMiddleware::hints($request)->dpr();

                return new Response();
            }),
        );
        self::assertFalse($response->hasHeader('Vary'));
    }

    public function testSecureOnlySkipsPlainHttp(): void
    {
        $middleware = new ClientHintsMiddleware(HintPolicy::create()->accept(Hint::DPR), secureOnly: true);
        $ok = self::handler(static fn (): ResponseInterface => new Response());

        self::assertFalse($middleware->process(self::request('http://example.com/'), $ok)->hasHeader('Accept-CH'));
        self::assertTrue($middleware->process(self::request('https://example.com/'), $ok)->hasHeader('Accept-CH'));
        self::assertTrue($middleware->process(self::request('http://localhost:8000/'), $ok)->hasHeader('Accept-CH'));
        self::assertTrue($middleware->process(self::request('http://app.localhost/'), $ok)->hasHeader('Accept-CH'));
        self::assertTrue($middleware->process(self::request('http://127.0.0.1/'), $ok)->hasHeader('Accept-CH'));
        self::assertTrue($middleware->process(self::request('http://[::1]/'), $ok)->hasHeader('Accept-CH'));
    }

    public function testContentTypeFilter(): void
    {
        $middleware = new ClientHintsMiddleware(HintPolicy::create()->accept(Hint::DPR), contentTypes: ['text/html']);
        $html = $middleware->process(self::request(), self::handler(static fn (): ResponseInterface => new Response(200, ['Content-Type' => 'Text/HTML; charset=utf-8'])));
        $json = $middleware->process(self::request(), self::handler(static fn (): ResponseInterface => new Response(200, ['Content-Type' => 'application/json'])));
        $none = $middleware->process(self::request(), self::handler(static fn (): ResponseInterface => new Response()));
        self::assertSame('sec-ch-dpr', $html->getHeaderLine('Accept-CH'));
        self::assertFalse($json->hasHeader('Accept-CH'));
        self::assertFalse($none->hasHeader('Accept-CH'));
    }

    public function testCustomAttributeName(): void
    {
        $found = false;
        (new ClientHintsMiddleware(attribute: 'hints'))->process(
            self::request(headers: ['Sec-CH-UA-Platform' => '"Linux"']),
            self::handler(static function (ServerRequestInterface $request) use (&$found): ResponseInterface {
                $found = $request->getAttribute('hints') instanceof ClientHints
                    && ClientHintsMiddleware::hints($request, 'hints')->platform() === 'Linux';

                return new Response();
            }),
        );
        self::assertTrue($found);
    }

    public function testHintsAccessorFallsBackToParsingRequest(): void
    {
        $request = self::request(headers: ['Sec-CH-UA-Platform' => '"Linux"']);
        self::assertSame('Linux', ClientHintsMiddleware::hints($request)->platform());
    }

    public function testDelegationHeaderIsEmitted(): void
    {
        $middleware = new ClientHintsMiddleware(HintPolicy::create()->delegate(Hint::DPR, 'https://img.example'));
        $response = $middleware->process(self::request(), self::handler(static fn (): ResponseInterface => new Response()));
        self::assertSame('ch-dpr=(self "https://img.example")', $response->getHeaderLine('Permissions-Policy'));
        self::assertSame('sec-ch-dpr', $response->getHeaderLine('Accept-CH'));
    }
}
