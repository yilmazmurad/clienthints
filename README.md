[English](README.md) | [Türkçe](README.tr.md)

# clienthints

[![CI](https://github.com/yilmazmurad/clienthints/actions/workflows/ci.yml/badge.svg)](https://github.com/yilmazmurad/clienthints/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.3%20%7C%208.4-777bb4)
![PHPStan](https://img.shields.io/badge/PHPStan-level%20max-brightgreen)
![License](https://img.shields.io/badge/license-MIT-blue)

**HTTP Client Hints ([RFC 8942](https://www.rfc-editor.org/rfc/rfc8942)) toolkit for PHP 8.3+.**
Parse `Sec-CH-UA*`, device, network and user-preference hints into a typed object, and
advertise `Accept-CH`, `Critical-CH` and `Permissions-Policy` delegation from a PSR-15
middleware that also adds the right `Vary` header **automatically**, based on the hints your
code actually read.

User-Agent string reduction means `User-Agent` no longer tells you the real platform version,
device model or full browser version. Client Hints are the replacement, but they come as
[RFC 9651 Structured Fields](https://www.rfc-editor.org/rfc/rfc9651) with GREASE brands,
opt-in headers, critical-hint retries, third-party delegation and cache-variance rules.
Existing PHP packages are framework bundles (Contao, Laravel) or full device-detection
engines; there was no small, framework-agnostic PSR-7/PSR-15 library that handles the whole
protocol. This is that library.

## Features

- **Typed parser** for 27 hint headers:
  - UA-CH: `Sec-CH-UA`, `-Mobile`, `-Platform`, `-Platform-Version`, `-Arch`, `-Bitness`,
    `-Model`, `-Full-Version-List`, `-Full-Version` (deprecated), `-WoW64`, `-Form-Factors`
  - Device: `Sec-CH-DPR`, `Sec-CH-Width`, `Sec-CH-Viewport-Width`, `Sec-CH-Viewport-Height`,
    `Sec-CH-Device-Memory` (+ legacy `DPR`, `Width`, `Viewport-Width`, `Device-Memory` fallback)
  - Network: `RTT`, `Downlink`, `ECT`, `Save-Data`
  - Preferences: `Sec-CH-Prefers-Color-Scheme`, `-Reduced-Motion`, `-Reduced-Transparency`
- Built-in strict **RFC 9651 Structured Fields** parser (lists, items, inner lists, parameters);
  malformed headers are treated as absent instead of throwing.
- **GREASE-aware brands**: `primaryBrand()` skips `"Not_A Brand"`-style entries and prefers the
  vendor brand (Chrome, Edge, Opera…) over generic `Chromium`.
- **`HintPolicy`** (immutable): `accept()`, `critical()` (implies accept), `delegate()` to CDNs
  with origin validation → `Accept-CH`, `Critical-CH`, `Permissions-Policy` (merged with an
  existing policy; your directives win), `missingCritical()`.
- **`ClientHintsMiddleware`** (PSR-15): request attribute, policy headers, automatic `Vary`
  for exactly the hints the handler consulted (legacy fallbacks included), optional
  `secureOnly` (https/localhost) and `contentTypes` filters.
- Helpers: `prefersLiteExperience()` (Save-Data / slow ECT / < 1 GiB RAM), `toArray()` for
  logging/analytics (does not affect `Vary`).
- Zero runtime dependencies besides the PSR interfaces. PHP 8.3+, `strict_types`, PHPStan max.

## Installation

The package is not published on Packagist; install it from GitHub:

```bash
composer config repositories.clienthints vcs https://github.com/yilmazmurad/clienthints
composer require yilmazmurad/clienthints:^1.0
```

You also need any PSR-7 implementation (e.g. `nyholm/psr7`, `guzzlehttp/psr7`, `laminas/laminas-diactoros`).

## Usage

### Middleware

```php
use YilmazMurad\ClientHints\ClientHintsMiddleware;
use YilmazMurad\ClientHints\Hint;
use YilmazMurad\ClientHints\HintPolicy;

$policy = HintPolicy::create()
    ->accept(Hint::UA_PLATFORM_VERSION, Hint::UA_MODEL, Hint::UA_FULL_VERSION_LIST, Hint::ECT)
    ->critical(Hint::PREFERS_COLOR_SCHEME)                     // retried by the browser if missing
    ->delegate(Hint::DPR, 'https://img.example-cdn.com')       // CDN may receive DPR
    ->delegate(Hint::VIEWPORT_WIDTH, 'https://img.example-cdn.com');

$app->pipe(new ClientHintsMiddleware(
    $policy,
    secureOnly: true,               // Accept-CH only on https:// and localhost
    contentTypes: ['text/html'],    // advertise on documents only
));
```

Response headers produced:

```http
Accept-CH: sec-ch-ua-platform-version, sec-ch-ua-model, sec-ch-ua-full-version-list, sec-ch-dpr, sec-ch-viewport-width, ect, sec-ch-prefers-color-scheme
Critical-CH: sec-ch-prefers-color-scheme
Permissions-Policy: ch-dpr=(self "https://img.example-cdn.com"), ch-viewport-width=(self "https://img.example-cdn.com")
Vary: Sec-CH-Prefers-Color-Scheme
```

### In a handler

```php
$hints = ClientHintsMiddleware::hints($request);   // or $request->getAttribute(ClientHints::class)

$hints->primaryBrand()?->name;       // "Google Chrome"
$hints->primaryBrand()?->version;    // "131.0.6778.86" (full list) or "131"
$hints->mobile();                    // true | false | null
$hints->platform();                  // "Android"
$hints->platformVersion();           // "15.0.0"
$hints->model();                     // "Pixel 9"
$hints->formFactors();               // ["Mobile"]
$hints->dpr();                       // 2.625
$hints->viewportWidth();             // 412
$hints->ect();                       // "4g"
$hints->prefersColorScheme();        // "dark"
$hints->prefersLiteExperience();     // true when Save-Data / slow network / low RAM
```

Every accessor you call is recorded; the middleware then appends exactly those headers to
`Vary` (e.g. `Vary: Sec-CH-UA-Mobile, Sec-CH-DPR, DPR`) so shared caches never serve the
mobile page to desktops. Disable with `autoVary: false`.

### Without middleware

```php
use YilmazMurad\ClientHints\ClientHints;

$hints = ClientHints::fromMessage($psr7Request);
$hints = ClientHints::fromHeaders(getallheaders());

$response = $policy->applyTo($response);              // Accept-CH, Critical-CH, Permissions-Policy
$missing  = $policy->missingCritical($hints);         // list<Hint> the browser will retry for
```

### Hint metadata

```php
Hint::UA_MODEL->token();                     // "sec-ch-ua-model"
Hint::UA_MODEL->permissionsPolicyFeature();  // "ch-ua-model"
Hint::UA_MODEL->isLowEntropy();              // false (needs Accept-CH)
Hint::fromHeaderName('sec-ch-dpr');          // Hint::DPR
```

A runnable demo lives in [`examples/server.php`](examples/server.php):
`php -S localhost:8000 examples/server.php`, then open it in a Chromium-based browser and reload.

## Development

```bash
composer install
composer test        # PHPUnit
composer analyse     # PHPStan (level max + strict rules)
composer check       # both
```

## References

- [RFC 8942 – HTTP Client Hints](https://www.rfc-editor.org/rfc/rfc8942)
- [User-Agent Client Hints (WICG)](https://wicg.github.io/ua-client-hints/)
- [Client Hint Reliability – Critical-CH](https://github.com/WICG/client-hints-infrastructure/blob/main/reliability.md)
- [RFC 9651 – Structured Field Values for HTTP](https://www.rfc-editor.org/rfc/rfc9651)
- [Network Information / Save-Data](https://wicg.github.io/savedata/)

## License

[MIT](LICENSE) © Murat Yılmaz
