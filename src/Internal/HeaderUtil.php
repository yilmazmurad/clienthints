<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Internal;

use Psr\Http\Message\ResponseInterface;

/**
 * @internal
 */
final class HeaderUtil
{
    /**
     * Merges header names into the response's Vary header without duplicates
     * (case-insensitive) and leaves "Vary: *" untouched.
     *
     * @param list<string> $names
     */
    public static function addVary(ResponseInterface $response, array $names): ResponseInterface
    {
        if ($names === []) {
            return $response;
        }
        $existing = self::splitList($response->getHeaderLine('Vary'));
        if (\in_array('*', $existing, true)) {
            return $response;
        }
        $seen = [];
        foreach ($existing as $name) {
            $seen[strtolower($name)] = true;
        }
        $merged = $existing;
        foreach ($names as $name) {
            $key = strtolower($name);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $merged[] = $name;
            }
        }
        if ($merged === $existing) {
            return $response;
        }

        return $response->withHeader('Vary', implode(', ', $merged));
    }

    /**
     * @return list<string>
     */
    public static function splitList(string $value): array
    {
        $out = [];
        foreach (explode(',', $value) as $part) {
            $part = trim($part);
            if ($part !== '') {
                $out[] = $part;
            }
        }

        return $out;
    }
}
