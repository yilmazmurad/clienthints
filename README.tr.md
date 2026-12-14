[English](README.md) | [Türkçe](README.tr.md)

# clienthints

[![CI](https://github.com/yilmazmurad/clienthints/actions/workflows/ci.yml/badge.svg)](https://github.com/yilmazmurad/clienthints/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.3%20%7C%208.4-777bb4)
![PHPStan](https://img.shields.io/badge/PHPStan-level%20max-brightgreen)
![Lisans](https://img.shields.io/badge/lisans-MIT-blue)

**PHP 8.3+ için HTTP Client Hints ([RFC 8942](https://www.rfc-editor.org/rfc/rfc8942)) araç seti.**
`Sec-CH-UA*`, cihaz, ağ ve kullanıcı tercihi ipuçlarını tipli bir nesneye ayrıştırır;
`Accept-CH`, `Critical-CH` ve `Permissions-Policy` yetki devrini bir PSR-15 middleware
ile yayınlar ve kodunuzun gerçekten okuduğu ipuçlarına göre doğru `Vary` başlığını
**otomatik** olarak ekler.

User-Agent indirgemesi (UA reduction) nedeniyle `User-Agent` başlığı artık gerçek platform
sürümünü, cihaz modelini veya tam tarayıcı sürümünü söylemiyor. Yerini Client Hints aldı;
ancak bunlar GREASE markaları, opt-in başlıklar, kritik ipucu yeniden denemeleri, üçüncü taraf
yetki devri ve önbellek varyans kurallarıyla birlikte
[RFC 9651 Structured Fields](https://www.rfc-editor.org/rfc/rfc9651) biçiminde gelir.
Mevcut PHP paketleri ya framework eklentisi (Contao, Laravel) ya da tam kapsamlı cihaz tespit
motorları; protokolün tamamını ele alan küçük, framework'ten bağımsız bir PSR-7/PSR-15
kütüphanesi yoktu. Bu kütüphane o boşluğu dolduruyor.

## Özellikler

- 27 ipucu başlığı için **tipli ayrıştırıcı**:
  - UA-CH: `Sec-CH-UA`, `-Mobile`, `-Platform`, `-Platform-Version`, `-Arch`, `-Bitness`,
    `-Model`, `-Full-Version-List`, `-Full-Version` (kullanımdan kalktı), `-WoW64`, `-Form-Factors`
  - Cihaz: `Sec-CH-DPR`, `Sec-CH-Width`, `Sec-CH-Viewport-Width`, `Sec-CH-Viewport-Height`,
    `Sec-CH-Device-Memory` (+ eski `DPR`, `Width`, `Viewport-Width`, `Device-Memory` yedeği)
  - Ağ: `RTT`, `Downlink`, `ECT`, `Save-Data`
  - Tercihler: `Sec-CH-Prefers-Color-Scheme`, `-Reduced-Motion`, `-Reduced-Transparency`
- Dahili, katı **RFC 9651 Structured Fields** ayrıştırıcısı (list, item, inner list, parametreler);
  hatalı başlıklar istisna fırlatmak yerine yokmuş gibi değerlendirilir.
- **GREASE farkındalıklı markalar**: `primaryBrand()` `"Not_A Brand"` benzeri girdileri atlar ve
  genel `Chromium` yerine üretici markasını (Chrome, Edge, Opera…) tercih eder.
- **`HintPolicy`** (değişmez): `accept()`, `critical()` (accept'i de içerir), origin doğrulamalı
  `delegate()` ile CDN'lere yetki devri → `Accept-CH`, `Critical-CH`, `Permissions-Policy`
  (mevcut politika ile birleştirilir; sizin direktifleriniz önceliklidir), `missingCritical()`.
- **`ClientHintsMiddleware`** (PSR-15): request attribute, politika başlıkları, handler'ın
  okuduğu ipuçları için (eski yedekler dahil) otomatik `Vary`, isteğe bağlı `secureOnly`
  (https/localhost) ve `contentTypes` filtreleri.
- Yardımcılar: `prefersLiteExperience()` (Save-Data / yavaş ECT / < 1 GiB RAM), loglama/analitik
  için `toArray()` (`Vary`'yi etkilemez).
- PSR arayüzleri dışında çalışma zamanı bağımlılığı yok. PHP 8.3+, `strict_types`, PHPStan max.

## Kurulum

Paket Packagist'te yayınlanmadı; GitHub üzerinden kurun:

```bash
composer config repositories.clienthints vcs https://github.com/yilmazmurad/clienthints
composer require yilmazmurad/clienthints:^1.0
```

Ayrıca herhangi bir PSR-7 implementasyonu gerekir (ör. `nyholm/psr7`, `guzzlehttp/psr7`, `laminas/laminas-diactoros`).

## Kullanım

### Middleware

```php
use YilmazMurad\ClientHints\ClientHintsMiddleware;
use YilmazMurad\ClientHints\Hint;
use YilmazMurad\ClientHints\HintPolicy;

$policy = HintPolicy::create()
    ->accept(Hint::UA_PLATFORM_VERSION, Hint::UA_MODEL, Hint::UA_FULL_VERSION_LIST, Hint::ECT)
    ->critical(Hint::PREFERS_COLOR_SCHEME)                     // eksikse tarayıcı isteği tekrarlar
    ->delegate(Hint::DPR, 'https://img.example-cdn.com')       // CDN DPR alabilir
    ->delegate(Hint::VIEWPORT_WIDTH, 'https://img.example-cdn.com');

$app->pipe(new ClientHintsMiddleware(
    $policy,
    secureOnly: true,               // Accept-CH yalnızca https:// ve localhost'ta
    contentTypes: ['text/html'],    // yalnızca HTML belgelerinde yayınla
));
```

Üretilen yanıt başlıkları:

```http
Accept-CH: sec-ch-ua-platform-version, sec-ch-ua-model, sec-ch-ua-full-version-list, sec-ch-dpr, sec-ch-viewport-width, ect, sec-ch-prefers-color-scheme
Critical-CH: sec-ch-prefers-color-scheme
Permissions-Policy: ch-dpr=(self "https://img.example-cdn.com"), ch-viewport-width=(self "https://img.example-cdn.com")
Vary: Sec-CH-Prefers-Color-Scheme
```

### Handler içinde

```php
$hints = ClientHintsMiddleware::hints($request);   // veya $request->getAttribute(ClientHints::class)

$hints->primaryBrand()?->name;       // "Google Chrome"
$hints->primaryBrand()?->version;    // "131.0.6778.86" (tam liste) veya "131"
$hints->mobile();                    // true | false | null
$hints->platform();                  // "Android"
$hints->platformVersion();           // "15.0.0"
$hints->model();                     // "Pixel 9"
$hints->formFactors();               // ["Mobile"]
$hints->dpr();                       // 2.625
$hints->viewportWidth();             // 412
$hints->ect();                       // "4g"
$hints->prefersColorScheme();        // "dark"
$hints->prefersLiteExperience();     // Save-Data / yavaş ağ / düşük RAM varsa true
```

Çağırdığınız her erişimci kaydedilir; middleware tam olarak bu başlıkları `Vary`'ye ekler
(ör. `Vary: Sec-CH-UA-Mobile, Sec-CH-DPR, DPR`). Böylece paylaşımlı önbellekler mobil sayfayı
masaüstüne asla sunmaz. Kapatmak için `autoVary: false` kullanın.

### Middleware olmadan

```php
use YilmazMurad\ClientHints\ClientHints;

$hints = ClientHints::fromMessage($psr7Request);
$hints = ClientHints::fromHeaders(getallheaders());

$response = $policy->applyTo($response);              // Accept-CH, Critical-CH, Permissions-Policy
$missing  = $policy->missingCritical($hints);         // tarayıcının yeniden deneyeceği list<Hint>
```

### İpucu meta verileri

```php
Hint::UA_MODEL->token();                     // "sec-ch-ua-model"
Hint::UA_MODEL->permissionsPolicyFeature();  // "ch-ua-model"
Hint::UA_MODEL->isLowEntropy();              // false (Accept-CH gerekir)
Hint::fromHeaderName('sec-ch-dpr');          // Hint::DPR
```

Çalıştırılabilir demo: [`examples/server.php`](examples/server.php) —
`php -S localhost:8000 examples/server.php` ile başlatın, Chromium tabanlı bir tarayıcıda açıp sayfayı yenileyin.

## Geliştirme

```bash
composer install
composer test        # PHPUnit
composer analyse     # PHPStan (level max + strict kurallar)
composer check       # ikisi birden
```

## Kaynaklar

- [RFC 8942 – HTTP Client Hints](https://www.rfc-editor.org/rfc/rfc8942)
- [User-Agent Client Hints (WICG)](https://wicg.github.io/ua-client-hints/)
- [Client Hint Reliability – Critical-CH](https://github.com/WICG/client-hints-infrastructure/blob/main/reliability.md)
- [RFC 9651 – Structured Field Values for HTTP](https://www.rfc-editor.org/rfc/rfc9651)
- [Network Information / Save-Data](https://wicg.github.io/savedata/)

## Lisans

[MIT](LICENSE) © Murat Yılmaz
