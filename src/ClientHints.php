<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints;

use Psr\Http\Message\MessageInterface;
use YilmazMurad\ClientHints\Internal\Item;
use YilmazMurad\ClientHints\Internal\ParseException;
use YilmazMurad\ClientHints\Internal\StructuredFieldParser;

/**
 * Typed, lenient-but-safe view over the Client Hints carried by a request.
 *
 * Malformed headers are treated as absent (as RFC 9651 requires for Structured Fields).
 * Every accessor records which hint headers it consulted, so that the response can
 * automatically be marked with the right Vary header (see {@see accessedHints()}).
 */
final class ClientHints
{
    public const array ECT_VALUES = ['slow-2g', '2g', '3g', '4g'];

    /** @var array<string, string> hint header value keyed by Hint::value */
    private array $values = [];

    /** @var array<string, Hint> */
    private array $accessed = [];

    private bool $tracking = true;

    /**
     * @param array<array-key, string|list<string>> $headers header name => value(s), names are case-insensitive
     */
    public function __construct(array $headers = [])
    {
        foreach ($headers as $name => $value) {
            $hint = Hint::fromHeaderName((string) $name);
            if ($hint === null) {
                continue;
            }
            $line = \is_array($value) ? implode(', ', $value) : $value;
            if (isset($this->values[$hint->value])) {
                $line = $this->values[$hint->value] . ', ' . $line;
            }
            $this->values[$hint->value] = $line;
        }
    }

    /**
     * @param array<array-key, string|list<string>> $headers
     */
    public static function fromHeaders(array $headers): self
    {
        return new self($headers);
    }

    public static function fromMessage(MessageInterface $message): self
    {
        $headers = [];
        foreach (Hint::cases() as $hint) {
            if ($message->hasHeader($hint->value)) {
                $headers[$hint->value] = $message->getHeaderLine($hint->value);
            }
        }

        return new self($headers);
    }

    // ------------------------------------------------------------------ generic

    public function has(Hint $hint): bool
    {
        return $this->raw($hint) !== null;
    }

    /**
     * Raw header value, or null when the hint was not sent.
     */
    public function raw(Hint $hint): ?string
    {
        if ($this->tracking) {
            $this->accessed[$hint->value] = $hint;
        }

        return $this->values[$hint->value] ?? null;
    }

    /**
     * Hints that were sent with the request (without recording access).
     *
     * @return list<Hint>
     */
    public function present(): array
    {
        $out = [];
        foreach (Hint::cases() as $hint) {
            if (isset($this->values[$hint->value])) {
                $out[] = $hint;
            }
        }

        return $out;
    }

    /**
     * Hints whose value was consulted through this object, in declaration order.
     * A response built from these values should carry them in its Vary header.
     *
     * @return list<Hint>
     */
    public function accessedHints(): array
    {
        $out = [];
        foreach (Hint::cases() as $hint) {
            if (isset($this->accessed[$hint->value])) {
                $out[] = $hint;
            }
        }

        return $out;
    }

    public function resetAccessLog(): void
    {
        $this->accessed = [];
    }

    // ------------------------------------------------------------- UA hints

    /**
     * Brands from Sec-CH-UA (including GREASE entries).
     *
     * @return list<Brand>
     */
    public function brands(): array
    {
        return $this->brandList(Hint::UA);
    }

    /**
     * Brands with full versions from Sec-CH-UA-Full-Version-List.
     *
     * @return list<Brand>
     */
    public function fullVersionList(): array
    {
        return $this->brandList(Hint::UA_FULL_VERSION_LIST);
    }

    /**
     * The most specific real brand: skips GREASE entries and prefers a vendor brand
     * (e.g. "Google Chrome", "Microsoft Edge") over the generic "Chromium".
     * Uses the full version list when present, otherwise Sec-CH-UA.
     */
    public function primaryBrand(): ?Brand
    {
        $brands = $this->fullVersionList();
        if ($brands === []) {
            $brands = $this->brands();
        }
        $fallback = null;
        foreach ($brands as $brand) {
            if ($brand->isGrease()) {
                continue;
            }
            if (strcasecmp($brand->name, 'Chromium') === 0) {
                $fallback ??= $brand;
                continue;
            }

            return $brand;
        }

        return $fallback;
    }

    public function hasBrand(string $name): bool
    {
        foreach ([...$this->brands(), ...$this->fullVersionList()] as $brand) {
            if (strcasecmp($brand->name, $name) === 0) {
                return true;
            }
        }

        return false;
    }

    public function mobile(): ?bool
    {
        return $this->booleanValue(Hint::UA_MOBILE);
    }

    public function platform(): ?string
    {
        return $this->stringValue(Hint::UA_PLATFORM);
    }

    public function platformVersion(): ?string
    {
        return $this->stringValue(Hint::UA_PLATFORM_VERSION);
    }

    public function arch(): ?string
    {
        return $this->stringValue(Hint::UA_ARCH);
    }

    public function bitness(): ?string
    {
        return $this->stringValue(Hint::UA_BITNESS);
    }

    public function model(): ?string
    {
        return $this->stringValue(Hint::UA_MODEL);
    }

    /**
     * @deprecated Sec-CH-UA-Full-Version is deprecated; use fullVersionList()
     */
    public function fullVersion(): ?string
    {
        return $this->stringValue(Hint::UA_FULL_VERSION);
    }

    public function wow64(): ?bool
    {
        return $this->booleanValue(Hint::UA_WOW64);
    }

    /**
     * Form factors such as "Desktop", "Mobile", "Tablet", "XR", "EInk", "Watch", "Automotive".
     *
     * @return list<string>
     */
    public function formFactors(): array
    {
        $out = [];
        foreach ($this->listItems(Hint::UA_FORM_FACTORS) as $item) {
            $value = $item->stringValue();
            if ($value !== null) {
                $out[] = $value;
            }
        }

        return $out;
    }

    // ---------------------------------------------------------- device hints

    public function dpr(): ?float
    {
        $value = $this->numberValue(Hint::DPR) ?? $this->numberValue(Hint::DPR_LEGACY);

        return $value !== null && $value > 0 ? $value : null;
    }

    public function width(): ?int
    {
        return $this->dimension(Hint::WIDTH, Hint::WIDTH_LEGACY);
    }

    public function viewportWidth(): ?int
    {
        return $this->dimension(Hint::VIEWPORT_WIDTH, Hint::VIEWPORT_WIDTH_LEGACY);
    }

    public function viewportHeight(): ?int
    {
        return $this->dimension(Hint::VIEWPORT_HEIGHT);
    }

    /**
     * Approximate device RAM in GiB (0.25, 0.5, 1, 2, 4, 8 …).
     */
    public function deviceMemory(): ?float
    {
        $value = $this->numberValue(Hint::DEVICE_MEMORY) ?? $this->numberValue(Hint::DEVICE_MEMORY_LEGACY);

        return $value !== null && $value > 0 ? $value : null;
    }

    // --------------------------------------------------------- network hints

    /**
     * Approximate round-trip time in milliseconds.
     */
    public function rtt(): ?int
    {
        $value = $this->numberValue(Hint::RTT);

        return $value !== null && $value >= 0 ? (int) round($value) : null;
    }

    /**
     * Approximate downlink bandwidth in Mbit/s.
     */
    public function downlink(): ?float
    {
        $value = $this->numberValue(Hint::DOWNLINK);

        return $value !== null && $value >= 0 ? $value : null;
    }

    /**
     * Effective connection type: one of "slow-2g", "2g", "3g", "4g".
     */
    public function ect(): ?string
    {
        $raw = $this->raw(Hint::ECT);
        if ($raw === null) {
            return null;
        }
        $value = strtolower(trim($raw, " \t\""));

        return \in_array($value, self::ECT_VALUES, true) ? $value : null;
    }

    public function saveData(): bool
    {
        $raw = $this->raw(Hint::SAVE_DATA);
        if ($raw === null) {
            return false;
        }
        $first = strtolower(trim(explode(';', $raw, 2)[0]));

        return $first === 'on';
    }

    /**
     * True when the client signals a constrained environment: Save-Data, a slow
     * effective connection type (slow-2g/2g/3g) or very little RAM (< 1 GiB).
     */
    public function prefersLiteExperience(): bool
    {
        if ($this->saveData()) {
            return true;
        }
        $ect = $this->ect();
        if ($ect !== null && $ect !== '4g') {
            return true;
        }
        $memory = $this->deviceMemory();

        return $memory !== null && $memory < 1;
    }

    // ------------------------------------------------------ preference hints

    /**
     * "light" or "dark".
     */
    public function prefersColorScheme(): ?string
    {
        $value = $this->stringOrToken(Hint::PREFERS_COLOR_SCHEME);

        return $value === 'light' || $value === 'dark' ? $value : null;
    }

    public function prefersReducedMotion(): ?bool
    {
        return $this->reducePreference(Hint::PREFERS_REDUCED_MOTION);
    }

    public function prefersReducedTransparency(): ?bool
    {
        return $this->reducePreference(Hint::PREFERS_REDUCED_TRANSPARENCY);
    }

    // ----------------------------------------------------------------- export

    /**
     * A plain-array snapshot of every parsed hint, handy for logging or analytics.
     * Calling this does not affect {@see accessedHints()}.
     *
     * @return array<string, scalar|list<string>|null>
     */
    public function toArray(): array
    {
        $this->tracking = false;
        try {
            $brand = $this->primaryBrand();

            return [
                'brand' => $brand?->name,
                'brandVersion' => $brand?->version,
                'brands' => array_map(static fn (Brand $b): string => (string) $b, $this->brands()),
                'mobile' => $this->mobile(),
                'platform' => $this->platform(),
                'platformVersion' => $this->platformVersion(),
                'arch' => $this->arch(),
                'bitness' => $this->bitness(),
                'model' => $this->model(),
                'wow64' => $this->wow64(),
                'formFactors' => $this->formFactors(),
                'dpr' => $this->dpr(),
                'width' => $this->width(),
                'viewportWidth' => $this->viewportWidth(),
                'viewportHeight' => $this->viewportHeight(),
                'deviceMemory' => $this->deviceMemory(),
                'rtt' => $this->rtt(),
                'downlink' => $this->downlink(),
                'ect' => $this->ect(),
                'saveData' => $this->saveData(),
                'prefersColorScheme' => $this->prefersColorScheme(),
                'prefersReducedMotion' => $this->prefersReducedMotion(),
                'prefersReducedTransparency' => $this->prefersReducedTransparency(),
            ];
        } finally {
            $this->tracking = true;
        }
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @return list<Brand>
     */
    private function brandList(Hint $hint): array
    {
        $out = [];
        foreach ($this->listItems($hint) as $item) {
            $name = $item->stringValue();
            if ($name === null) {
                continue;
            }
            $version = $item->parameters['v'] ?? '';
            $out[] = new Brand($name, \is_string($version) ? $version : '');
        }

        return $out;
    }

    /**
     * @return list<Item>
     */
    private function listItems(Hint $hint): array
    {
        $raw = $this->raw($hint);
        if ($raw === null) {
            return [];
        }
        try {
            $members = StructuredFieldParser::parseList($raw);
        } catch (ParseException) {
            return [];
        }

        return array_values(array_filter($members, static fn ($m): bool => $m instanceof Item));
    }

    private function item(Hint $hint): ?Item
    {
        $raw = $this->raw($hint);
        if ($raw === null) {
            return null;
        }
        try {
            return StructuredFieldParser::parseItem($raw);
        } catch (ParseException) {
            return null;
        }
    }

    private function stringValue(Hint $hint): ?string
    {
        return $this->item($hint)?->stringValue();
    }

    private function stringOrToken(Hint $hint): ?string
    {
        $item = $this->item($hint);
        if ($item === null) {
            return null;
        }
        $value = $item->value instanceof Internal\Token ? $item->value->value : $item->stringValue();

        return $value === null ? null : strtolower($value);
    }

    private function booleanValue(Hint $hint): ?bool
    {
        $value = $this->item($hint)?->value;

        return \is_bool($value) ? $value : null;
    }

    /**
     * Accepts a Structured Field integer/decimal, falling back to a plain numeric
     * string for the legacy unprefixed headers (e.g. "DPR: 2.625").
     */
    private function numberValue(Hint $hint): ?float
    {
        $raw = $this->raw($hint);
        if ($raw === null) {
            return null;
        }
        $raw = trim($raw);
        if (is_numeric($raw)) {
            $value = (float) $raw;

            return is_finite($value) ? $value : null;
        }
        $value = $this->item($hint)?->value;

        return \is_int($value) || \is_float($value) ? (float) $value : null;
    }

    private function dimension(Hint $hint, ?Hint $legacy = null): ?int
    {
        $value = $this->numberValue($hint);
        if ($value === null && $legacy !== null) {
            $value = $this->numberValue($legacy);
        }

        return $value !== null && $value > 0 ? (int) ceil($value) : null;
    }

    private function reducePreference(Hint $hint): ?bool
    {
        return match ($this->stringOrToken($hint)) {
            'reduce' => true,
            'no-preference' => false,
            default => null,
        };
    }
}
