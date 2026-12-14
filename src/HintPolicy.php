<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints;

use Psr\Http\Message\ResponseInterface;
use YilmazMurad\ClientHints\Internal\HeaderUtil;

/**
 * Immutable description of which Client Hints a site wants (Accept-CH), which ones
 * it cannot render correctly without (Critical-CH) and which third-party origins
 * may receive them (Permissions-Policy delegation).
 */
final readonly class HintPolicy
{
    /**
     * @param array<string, Hint>         $accept
     * @param array<string, Hint>         $critical
     * @param array<string, list<string>> $delegations Permissions-Policy feature => allowlist members (already serialized)
     */
    private function __construct(
        private array $accept = [],
        private array $critical = [],
        private array $delegations = [],
    ) {
    }

    public static function create(): self
    {
        return new self();
    }

    /**
     * Ask the browser to send these hints on subsequent requests.
     */
    public function accept(Hint ...$hints): self
    {
        $accept = $this->accept;
        foreach ($hints as $hint) {
            $accept[$hint->value] = $hint;
        }

        return new self($accept, $this->critical, $this->delegations);
    }

    /**
     * Mark hints as critical: if a browser lacks them it retries the request once
     * with them attached (RFC 8942 + Critical-CH). Critical hints are implicitly accepted.
     */
    public function critical(Hint ...$hints): self
    {
        $accept = $this->accept;
        $critical = $this->critical;
        foreach ($hints as $hint) {
            $accept[$hint->value] = $hint;
            $critical[$hint->value] = $hint;
        }

        return new self($accept, $critical, $this->delegations);
    }

    /**
     * Allow third-party origins (e.g. an image CDN) to receive a hint.
     * Each origin must be "self", "*" or an absolute origin such as "https://cdn.example.com".
     * The hint is implicitly accepted.
     *
     * @throws \InvalidArgumentException on an invalid origin
     */
    public function delegate(Hint $hint, string ...$origins): self
    {
        $members = $this->delegations[$hint->permissionsPolicyFeature()] ?? ['self'];
        foreach ($origins as $origin) {
            $member = self::serializeOrigin($origin);
            if (!\in_array($member, $members, true)) {
                $members[] = $member;
            }
        }
        if (\in_array('*', $members, true)) {
            $members = ['*'];
        }
        $accept = $this->accept;
        $accept[$hint->value] = $hint;
        $delegations = $this->delegations;
        $delegations[$hint->permissionsPolicyFeature()] = $members;

        return new self($accept, $this->critical, $delegations);
    }

    /**
     * @return list<Hint>
     */
    public function acceptedHints(): array
    {
        return self::ordered($this->accept);
    }

    /**
     * @return list<Hint>
     */
    public function criticalHints(): array
    {
        return self::ordered($this->critical);
    }

    public function acceptChValue(): ?string
    {
        return self::tokenList($this->acceptedHints());
    }

    public function criticalChValue(): ?string
    {
        return self::tokenList($this->criticalHints());
    }

    public function permissionsPolicyValue(): ?string
    {
        if ($this->delegations === []) {
            return null;
        }
        $parts = [];
        foreach ($this->delegations as $feature => $members) {
            $parts[] = $members === ['*'] ? $feature . '=*' : $feature . '=(' . implode(' ', $members) . ')';
        }

        return implode(', ', $parts);
    }

    /**
     * Critical hints that the given request did not carry. When non-empty, a
     * compliant browser will retry the navigation once with them attached.
     *
     * @return list<Hint>
     */
    public function missingCritical(ClientHints $hints): array
    {
        $missing = [];
        foreach ($this->criticalHints() as $hint) {
            if (!\in_array($hint, $hints->present(), true)) {
                $missing[] = $hint;
            }
        }

        return $missing;
    }

    /**
     * Adds Accept-CH, Critical-CH, Permissions-Policy (merged with any existing
     * policy, existing directives win) and Vary for the critical hints.
     */
    public function applyTo(ResponseInterface $response): ResponseInterface
    {
        $accept = $this->acceptChValue();
        if ($accept !== null) {
            $response = $response->withHeader('Accept-CH', $accept);
        }
        $critical = $this->criticalChValue();
        if ($critical !== null) {
            $response = $response->withHeader('Critical-CH', $critical);
            $response = HeaderUtil::addVary(
                $response,
                array_map(static fn (Hint $h): string => $h->headerName(), $this->criticalHints()),
            );
        }

        return $this->applyPermissionsPolicy($response);
    }

    private function applyPermissionsPolicy(ResponseInterface $response): ResponseInterface
    {
        if ($this->delegations === []) {
            return $response;
        }
        $existing = $response->getHeaderLine('Permissions-Policy');
        $parts = [];
        foreach ($this->delegations as $feature => $members) {
            if ($existing !== '' && preg_match('/(?:^|,)\s*' . preg_quote($feature, '/') . '\s*=/i', $existing) === 1) {
                continue;
            }
            $parts[] = $members === ['*'] ? $feature . '=*' : $feature . '=(' . implode(' ', $members) . ')';
        }
        if ($parts === []) {
            return $response;
        }
        $value = implode(', ', $parts);

        return $response->withHeader('Permissions-Policy', $existing === '' ? $value : $existing . ', ' . $value);
    }

    private static function serializeOrigin(string $origin): string
    {
        $origin = trim($origin);
        if ($origin === 'self' || $origin === '*') {
            return $origin;
        }
        if (preg_match('#^(https?)://([a-z0-9.-]+|\[[0-9a-f:.]+\])(?::(\d{1,5}))?/?$#i', $origin, $m) !== 1) {
            throw new \InvalidArgumentException(\sprintf('Invalid origin "%s": expected "self", "*" or scheme://host[:port]', $origin));
        }
        $serialized = strtolower($m[1]) . '://' . strtolower($m[2]);
        if (isset($m[3])) {
            $port = (int) $m[3];
            if ($port < 1 || $port > 65535) {
                throw new \InvalidArgumentException(\sprintf('Invalid port in origin "%s"', $origin));
            }
            $default = strtolower($m[1]) === 'https' ? 443 : 80;
            if ($port !== $default) {
                $serialized .= ':' . $port;
            }
        }

        return '"' . $serialized . '"';
    }

    /**
     * @param array<string, Hint> $set
     *
     * @return list<Hint>
     */
    private static function ordered(array $set): array
    {
        return array_values(array_filter(Hint::cases(), static fn (Hint $h): bool => isset($set[$h->value])));
    }

    /**
     * @param list<Hint> $hints
     */
    private static function tokenList(array $hints): ?string
    {
        return $hints === [] ? null : implode(', ', array_map(static fn (Hint $h): string => $h->token(), $hints));
    }
}
