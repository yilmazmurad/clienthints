<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Internal;

/**
 * Minimal, strict RFC 9651 (Structured Field Values) parser covering Lists and Items,
 * which is everything the Client Hints headers need.
 *
 * @internal
 */
final class StructuredFieldParser
{
    private string $input;
    private int $pos = 0;
    private int $len;

    private function __construct(string $input)
    {
        $this->input = $input;
        $this->len = \strlen($input);
    }

    /**
     * @return list<Item|InnerList>
     *
     * @throws ParseException
     */
    public static function parseList(string $input): array
    {
        $p = new self($input);
        $p->skipSp();
        $members = [];
        while (!$p->eof()) {
            $members[] = $p->parseItemOrInnerList();
            $p->skipOws();
            if ($p->eof()) {
                return $members;
            }
            $p->expect(',');
            $p->skipOws();
            if ($p->eof()) {
                throw new ParseException('Trailing comma in list');
            }
        }

        return $members;
    }

    /**
     * @throws ParseException
     */
    public static function parseItem(string $input): Item
    {
        $p = new self($input);
        $p->skipSp();
        $item = $p->parseSingleItem();
        $p->skipSp();
        if (!$p->eof()) {
            throw new ParseException('Unexpected trailing characters');
        }

        return $item;
    }

    private function parseItemOrInnerList(): Item|InnerList
    {
        if ($this->peek() === '(') {
            return $this->parseInnerList();
        }

        return $this->parseSingleItem();
    }

    private function parseInnerList(): InnerList
    {
        $this->expect('(');
        $items = [];
        while (!$this->eof()) {
            $this->skipSp();
            if ($this->peek() === ')') {
                ++$this->pos;

                return new InnerList($items, $this->parseParameters());
            }
            $items[] = $this->parseSingleItem();
            $c = $this->peek();
            if ($c !== ' ' && $c !== ')') {
                throw new ParseException('Malformed inner list');
            }
        }

        throw new ParseException('Unterminated inner list');
    }

    private function parseSingleItem(): Item
    {
        [$value, $binary] = $this->parseBareItem();

        return new Item($value, $this->parseParameters(), $binary);
    }

    /**
     * @return array<string, int|float|string|bool|Token>
     */
    private function parseParameters(): array
    {
        $params = [];
        while ($this->peek() === ';') {
            ++$this->pos;
            $this->skipSp();
            $key = $this->parseKey();
            $value = true;
            if ($this->peek() === '=') {
                ++$this->pos;
                [$value] = $this->parseBareItem();
            }
            $params[$key] = $value;
        }

        return $params;
    }

    private function parseKey(): string
    {
        $c = $this->peek();
        if ($c === null || !($c === '*' || ($c >= 'a' && $c <= 'z'))) {
            throw new ParseException('Invalid parameter key');
        }
        $start = $this->pos;
        while (($c = $this->peek()) !== null && ($c === '_' || $c === '-' || $c === '.' || $c === '*' || ($c >= 'a' && $c <= 'z') || ($c >= '0' && $c <= '9'))) {
            ++$this->pos;
        }

        return substr($this->input, $start, $this->pos - $start);
    }

    /**
     * @return array{int|float|string|bool|Token, bool}
     */
    private function parseBareItem(): array
    {
        $c = $this->peek();

        return match (true) {
            $c === null => throw new ParseException('Unexpected end of input'),
            $c === '-' || ctype_digit($c) => [$this->parseNumber(), false],
            $c === '"' => [$this->parseString(), false],
            $c === '*' || ctype_alpha($c) => [$this->parseToken(), false],
            $c === ':' => [$this->parseByteSequence(), true],
            $c === '?' => [$this->parseBoolean(), false],
            default => throw new ParseException(\sprintf('Unexpected character "%s"', $c)),
        };
    }

    private function parseNumber(): int|float
    {
        if (preg_match('/\G(-?)(\d{1,15})(?:\.(\d{1,3}))?/', $this->input, $m, 0, $this->pos) !== 1) {
            throw new ParseException('Invalid number');
        }
        $this->pos += \strlen($m[0]);
        $next = $this->peek();
        if ($next !== null && (ctype_digit($next) || $next === '.')) {
            throw new ParseException('Number too long');
        }
        if (isset($m[3])) {
            if (\strlen($m[2]) > 12) {
                throw new ParseException('Decimal integer part too long');
            }

            return (float) $m[0];
        }

        return (int) $m[0];
    }

    private function parseString(): string
    {
        ++$this->pos;
        $out = '';
        while (!$this->eof()) {
            $c = $this->input[$this->pos++];
            if ($c === '\\') {
                $next = $this->peek();
                if ($next !== '"' && $next !== '\\') {
                    throw new ParseException('Invalid escape in string');
                }
                $out .= $next;
                ++$this->pos;
            } elseif ($c === '"') {
                return $out;
            } elseif (\ord($c) < 0x20 || \ord($c) > 0x7E) {
                throw new ParseException('Invalid character in string');
            } else {
                $out .= $c;
            }
        }

        throw new ParseException('Unterminated string');
    }

    private function parseToken(): Token
    {
        preg_match('/\G[A-Za-z*][!#$%&\'*+\-.^_`|~0-9A-Za-z:\/]*/', $this->input, $m, 0, $this->pos);
        $this->pos += \strlen($m[0] ?? '');

        return new Token($m[0] ?? '');
    }

    private function parseByteSequence(): string
    {
        if (preg_match('/\G:([A-Za-z0-9+\/=]*):/', $this->input, $m, 0, $this->pos) !== 1) {
            throw new ParseException('Invalid byte sequence');
        }
        $this->pos += \strlen($m[0]);
        $decoded = base64_decode($m[1], true);
        if ($decoded === false) {
            throw new ParseException('Invalid base64 in byte sequence');
        }

        return $decoded;
    }

    private function parseBoolean(): bool
    {
        ++$this->pos;
        $c = $this->peek();
        if ($c !== '0' && $c !== '1') {
            throw new ParseException('Invalid boolean');
        }
        ++$this->pos;

        return $c === '1';
    }

    private function expect(string $char): void
    {
        if ($this->peek() !== $char) {
            throw new ParseException(\sprintf('Expected "%s"', $char));
        }
        ++$this->pos;
    }

    private function peek(): ?string
    {
        return $this->pos < $this->len ? $this->input[$this->pos] : null;
    }

    private function eof(): bool
    {
        return $this->pos >= $this->len;
    }

    private function skipSp(): void
    {
        while ($this->peek() === ' ') {
            ++$this->pos;
        }
    }

    private function skipOws(): void
    {
        while (($c = $this->peek()) === ' ' || $c === "\t") {
            ++$this->pos;
        }
    }
}
