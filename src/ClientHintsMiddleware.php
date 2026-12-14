<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use YilmazMurad\ClientHints\Internal\HeaderUtil;

/**
 * PSR-15 middleware that:
 *  1. parses the request's Client Hints into a {@see ClientHints} request attribute,
 *  2. advertises the {@see HintPolicy} (Accept-CH, Critical-CH, Permissions-Policy),
 *  3. adds every hint the handler actually read to the response's Vary header.
 */
final readonly class ClientHintsMiddleware implements MiddlewareInterface
{
    public const string ATTRIBUTE = ClientHints::class;

    private HintPolicy $policy;

    /**
     * @param HintPolicy|null $policy       hints to advertise (none by default)
     * @param string          $attribute    request attribute that receives the ClientHints object
     * @param bool            $secureOnly   only advertise the policy on https:// or localhost
     *                                      requests (browsers ignore Accept-CH elsewhere)
     * @param bool            $autoVary     add consulted hints to Vary
     * @param list<string>    $contentTypes when non-empty, only advertise the policy on
     *                                      responses whose Content-Type starts with one of these
     */
    public function __construct(
        ?HintPolicy $policy = null,
        private string $attribute = self::ATTRIBUTE,
        private bool $secureOnly = false,
        private bool $autoVary = true,
        private array $contentTypes = [],
    ) {
        $this->policy = $policy ?? HintPolicy::create();
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $hints = ClientHints::fromMessage($request);
        $response = $handler->handle($request->withAttribute($this->attribute, $hints));

        if ($this->shouldAdvertise($request, $response)) {
            $response = $this->policy->applyTo($response);
        }
        if ($this->autoVary) {
            $response = HeaderUtil::addVary(
                $response,
                array_map(static fn (Hint $h): string => $h->headerName(), $hints->accessedHints()),
            );
        }

        return $response;
    }

    /**
     * Convenience accessor for handlers.
     */
    public static function hints(ServerRequestInterface $request, string $attribute = self::ATTRIBUTE): ClientHints
    {
        $hints = $request->getAttribute($attribute);

        return $hints instanceof ClientHints ? $hints : ClientHints::fromMessage($request);
    }

    private function shouldAdvertise(ServerRequestInterface $request, ResponseInterface $response): bool
    {
        if ($this->secureOnly) {
            $uri = $request->getUri();
            $host = strtolower($uri->getHost());
            $local = $host === 'localhost' || str_ends_with($host, '.localhost') || $host === '127.0.0.1' || $host === '[::1]' || $host === '::1';
            if (strtolower($uri->getScheme()) !== 'https' && !$local) {
                return false;
            }
        }
        if ($this->contentTypes !== []) {
            $type = strtolower($response->getHeaderLine('Content-Type'));
            foreach ($this->contentTypes as $prefix) {
                if (str_starts_with($type, strtolower($prefix))) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }
}
