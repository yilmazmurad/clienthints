<?php

declare(strict_types=1);

/*
 * Tiny demo without any framework: run `php -S localhost:8000 examples/server.php`
 * from a Chromium browser and reload the page twice to see the hints arrive.
 * (Requires the dev dependency nyholm/psr7.)
 */

require __DIR__ . '/../vendor/autoload.php';

use Nyholm\Psr7\Response;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use YilmazMurad\ClientHints\ClientHintsMiddleware;
use YilmazMurad\ClientHints\Hint;
use YilmazMurad\ClientHints\HintPolicy;

$factory = new Nyholm\Psr7\Factory\Psr17Factory();
$request = class_exists(ServerRequestCreator::class)
    ? (new ServerRequestCreator($factory, $factory, $factory, $factory))->fromGlobals()
    : new Nyholm\Psr7\ServerRequest($_SERVER['REQUEST_METHOD'] ?? 'GET', 'http://localhost:8000/', function_exists('getallheaders') ? getallheaders() : []);

$policy = HintPolicy::create()
    ->accept(Hint::UA_PLATFORM_VERSION, Hint::UA_MODEL, Hint::UA_FULL_VERSION_LIST, Hint::DPR, Hint::VIEWPORT_WIDTH, Hint::ECT)
    ->critical(Hint::PREFERS_COLOR_SCHEME);

$handler = new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $hints = ClientHintsMiddleware::hints($request);
        $theme = $hints->prefersColorScheme() === 'dark' ? 'background:#111;color:#eee' : '';
        $body = '<!doctype html><body style="font-family:sans-serif;' . $theme . '"><pre>'
            . htmlspecialchars((string) json_encode($hints->toArray(), JSON_PRETTY_PRINT))
            . '</pre></body>';

        return new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $body);
    }
};

$response = (new ClientHintsMiddleware($policy))->process($request, $handler);

http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    header($name . ': ' . implode(', ', $values));
}
echo $response->getBody();
