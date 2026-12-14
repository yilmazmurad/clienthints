<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Internal;

/**
 * Structured Field inner list (RFC 9651 §3.1.1).
 *
 * @internal
 */
final readonly class InnerList
{
    /**
     * @param list<Item>                                 $items
     * @param array<string, int|float|string|bool|Token> $parameters
     */
    public function __construct(public array $items, public array $parameters = [])
    {
    }
}
