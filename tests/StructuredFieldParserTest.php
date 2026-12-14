<?php

declare(strict_types=1);

namespace YilmazMurad\ClientHints\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YilmazMurad\ClientHints\Internal\InnerList;
use YilmazMurad\ClientHints\Internal\Item;
use YilmazMurad\ClientHints\Internal\ParseException;
use YilmazMurad\ClientHints\Internal\StructuredFieldParser;
use YilmazMurad\ClientHints\Internal\Token;

#[CoversClass(StructuredFieldParser::class)]
#[CoversClass(Item::class)]
#[CoversClass(InnerList::class)]
#[CoversClass(Token::class)]
final class StructuredFieldParserTest extends TestCase
{
    public function testParsesBrandList(): void
    {
        $list = StructuredFieldParser::parseList('"Chromium";v="131", "Not_A Brand";v="24", "Google Chrome";v="131"');
        self::assertCount(3, $list);
        self::assertInstanceOf(Item::class, $list[0]);
        self::assertSame('Chromium', $list[0]->value);
        self::assertSame(['v' => '131'], $list[0]->parameters);
        self::assertInstanceOf(Item::class, $list[2]);
        self::assertSame('Google Chrome', $list[2]->stringValue());
    }

    /**
     * @return iterable<string, array{string, int|float|string|bool}>
     */
    public static function bareItems(): iterable
    {
        yield 'integer' => ['42', 42];
        yield 'negative integer' => ['-7', -7];
        yield 'decimal' => ['2.625', 2.625];
        yield 'string' => ['"Windows"', 'Windows'];
        yield 'escaped string' => ['"a\\"b\\\\c"', 'a"b\\c'];
        yield 'empty string' => ['""', ''];
        yield 'true' => ['?1', true];
        yield 'false' => ['?0', false];
        yield 'leading spaces' => ['  ?1', true];
        yield 'trailing spaces' => ['"x"  ', 'x'];
    }

    #[DataProvider('bareItems')]
    public function testParsesBareItems(string $input, int|float|string|bool $expected): void
    {
        self::assertSame($expected, StructuredFieldParser::parseItem($input)->value);
    }

    public function testParsesToken(): void
    {
        $item = StructuredFieldParser::parseItem('dark');
        self::assertInstanceOf(Token::class, $item->value);
        self::assertSame('dark', (string) $item->value);
        self::assertNull($item->stringValue());
    }

    public function testParsesByteSequence(): void
    {
        $item = StructuredFieldParser::parseItem(':aGVsbG8=:');
        self::assertSame('hello', $item->value);
        self::assertTrue($item->binary);
        self::assertNull($item->stringValue());
    }

    public function testParsesParametersWithBooleanDefault(): void
    {
        $item = StructuredFieldParser::parseItem('"x";a;b=2;c=tok;d=?0');
        self::assertTrue($item->parameters['a']);
        self::assertSame(2, $item->parameters['b']);
        self::assertInstanceOf(Token::class, $item->parameters['c']);
        self::assertFalse($item->parameters['d']);
    }

    public function testParsesInnerList(): void
    {
        $list = StructuredFieldParser::parseList('("a" "b");p=1, "c"');
        self::assertCount(2, $list);
        self::assertInstanceOf(InnerList::class, $list[0]);
        self::assertCount(2, $list[0]->items);
        self::assertSame(['p' => 1], $list[0]->parameters);
        $empty = StructuredFieldParser::parseList('()');
        self::assertInstanceOf(InnerList::class, $empty[0]);
        self::assertSame([], $empty[0]->items);
    }

    public function testEmptyListIsEmpty(): void
    {
        self::assertSame([], StructuredFieldParser::parseList(''));
        self::assertSame([], StructuredFieldParser::parseList('   '));
    }

    public function testListAllowsTabsAroundCommas(): void
    {
        self::assertCount(2, StructuredFieldParser::parseList("\"a\"\t,\t\"b\""));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLists(): iterable
    {
        yield 'trailing comma' => ['"a",'];
        yield 'missing comma' => ['"a" "b"'];
        yield 'unterminated string' => ['"abc'];
        yield 'bad escape' => ['"a\\x"'];
        yield 'control char' => ["\"a\x01\""];
        yield 'non-ascii' => ["\"\xC3\xA7\""];
        yield 'bad boolean' => ['?2'];
        yield 'bad start' => ['@'];
        yield 'unterminated inner list' => ['("a" "b"'];
        yield 'malformed inner list' => ['("a""b")'];
        yield 'integer too long' => ['1234567890123456'];
        yield 'decimal too many fraction digits' => ['1.2345'];
        yield 'decimal integer part too long' => ['1234567890123.1'];
        yield 'bad parameter key' => ['"a";A=1'];
        yield 'bad byte sequence' => [':abc'];
        yield 'invalid base64' => [':a===b:'];
        yield 'lone minus' => ['-'];
        yield 'dangling parameter' => ['"a";'];
    }

    #[DataProvider('invalidLists')]
    public function testRejectsInvalidInput(string $input): void
    {
        $this->expectException(ParseException::class);
        StructuredFieldParser::parseList($input);
    }

    public function testItemRejectsTrailingGarbage(): void
    {
        $this->expectException(ParseException::class);
        StructuredFieldParser::parseItem('"a", "b"');
    }

    public function testItemRejectsEmptyInput(): void
    {
        $this->expectException(ParseException::class);
        StructuredFieldParser::parseItem('');
    }
}
