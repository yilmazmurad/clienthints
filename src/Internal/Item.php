<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Internal;

/**
 * Structured Field item: a bare item plus its parameters.
 *
 * Byte sequences are decoded into plain PHP strings flagged with $binary = true.
 *
 * @internal
 */
final readonly class Item
{
    /**
     * @param array<string, int|float|string|bool|Token> $parameters
     */
    public function __construct(
        public int|float|string|bool|Token $value,
        public array $parameters = [],
        public bool $binary = false,
    ) {
    }

    public function stringValue(): ?string
    {
        return \is_string($this->value) && !$this->binary ? $this->value : null;
    }
}
