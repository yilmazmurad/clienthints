<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints;

/**
 * One entry of Sec-CH-UA / Sec-CH-UA-Full-Version-List, e.g. "Google Chrome";v="131".
 */
final readonly class Brand implements \Stringable
{
    public function __construct(public string $name, public string $version)
    {
    }

    /**
     * True for the intentionally meaningless "GREASE" brand such as "Not_A Brand"
     * that browsers inject to keep servers from hard-coding brand lists.
     */
    public function isGrease(): bool
    {
        return preg_match('/^\s*Not[^a-z0-9]{1,2}A[^a-z0-9]{1,2}Brand\s*$/i', $this->name) === 1;
    }

    public function majorVersion(): ?int
    {
        return preg_match('/^\d+/', $this->version, $m) === 1 ? (int) $m[0] : null;
    }

    public function __toString(): string
    {
        return \sprintf('%s/%s', $this->name, $this->version);
    }
}
