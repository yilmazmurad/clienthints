<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints;

/**
 * Every Client Hint request header understood by this library.
 *
 * The backing value is the canonical header name.
 */
enum Hint: string
{
    // User-Agent Client Hints (WICG UA-CH)
    case UA = 'Sec-CH-UA';
    case UA_MOBILE = 'Sec-CH-UA-Mobile';
    case UA_PLATFORM = 'Sec-CH-UA-Platform';
    case UA_PLATFORM_VERSION = 'Sec-CH-UA-Platform-Version';
    case UA_ARCH = 'Sec-CH-UA-Arch';
    case UA_BITNESS = 'Sec-CH-UA-Bitness';
    case UA_MODEL = 'Sec-CH-UA-Model';
    case UA_FULL_VERSION_LIST = 'Sec-CH-UA-Full-Version-List';
    case UA_FULL_VERSION = 'Sec-CH-UA-Full-Version';
    case UA_WOW64 = 'Sec-CH-UA-WoW64';
    case UA_FORM_FACTORS = 'Sec-CH-UA-Form-Factors';

    // Device / responsive image hints
    case DPR = 'Sec-CH-DPR';
    case WIDTH = 'Sec-CH-Width';
    case VIEWPORT_WIDTH = 'Sec-CH-Viewport-Width';
    case VIEWPORT_HEIGHT = 'Sec-CH-Viewport-Height';
    case DEVICE_MEMORY = 'Sec-CH-Device-Memory';

    // Legacy (unprefixed) device hints, still sent by Chromium
    case DPR_LEGACY = 'DPR';
    case WIDTH_LEGACY = 'Width';
    case VIEWPORT_WIDTH_LEGACY = 'Viewport-Width';
    case DEVICE_MEMORY_LEGACY = 'Device-Memory';

    // Network hints
    case RTT = 'RTT';
    case DOWNLINK = 'Downlink';
    case ECT = 'ECT';
    case SAVE_DATA = 'Save-Data';

    // User preference media features
    case PREFERS_COLOR_SCHEME = 'Sec-CH-Prefers-Color-Scheme';
    case PREFERS_REDUCED_MOTION = 'Sec-CH-Prefers-Reduced-Motion';
    case PREFERS_REDUCED_TRANSPARENCY = 'Sec-CH-Prefers-Reduced-Transparency';

    /**
     * Case-insensitive lookup by header name (e.g. "sec-ch-ua-model").
     */
    public static function fromHeaderName(string $name): ?self
    {
        $name = strtolower(trim($name));
        foreach (self::cases() as $case) {
            if (strtolower($case->value) === $name) {
                return $case;
            }
        }

        return null;
    }

    /**
     * The canonical header name, e.g. "Sec-CH-UA-Model".
     */
    public function headerName(): string
    {
        return $this->value;
    }

    /**
     * The token used in Accept-CH / Critical-CH (lower-case header name).
     */
    public function token(): string
    {
        return strtolower($this->value);
    }

    /**
     * The Permissions-Policy feature that controls delegation of this hint, e.g. "ch-ua-model".
     */
    public function permissionsPolicyFeature(): string
    {
        $name = strtolower($this->value);
        if (str_starts_with($name, 'sec-')) {
            $name = substr($name, 4);
        }

        return str_starts_with($name, 'ch-') ? $name : 'ch-' . $name;
    }

    /**
     * Low-entropy hints are sent by default without any Accept-CH opt-in.
     */
    public function isLowEntropy(): bool
    {
        return match ($this) {
            self::UA, self::UA_MOBILE, self::UA_PLATFORM, self::SAVE_DATA => true,
            default => false,
        };
    }

    /**
     * Whether the hint is deprecated in favour of a newer header.
     */
    public function isDeprecated(): bool
    {
        return match ($this) {
            self::UA_FULL_VERSION, self::DPR_LEGACY, self::WIDTH_LEGACY,
            self::VIEWPORT_WIDTH_LEGACY, self::DEVICE_MEMORY_LEGACY => true,
            default => false,
        };
    }
}
