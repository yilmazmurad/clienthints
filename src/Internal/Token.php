<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Internal;

/**
 * Structured Field token (RFC 9651 §3.3.4).
 *
 * @internal
 */
final readonly class Token implements \Stringable
{
    public function __construct(public string $value)
    {
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
