<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yilmazmurad\JsonMend\Exception\PointerException;
use Yilmazmurad\JsonMend\Json;
use Yilmazmurad\JsonMend\Pointer;

final class PointerTest extends TestCase
{
    private const RFC6901_DOC = <<<'JSON'
        {
          "foo": ["bar", "baz"],
          "": 0,
          "a/b": 1,
          "c%d": 2,
          "e^f": 3,
          "g|h": 4,
          "i\\j": 5,
          "k\"l": 6,
          " ": 7,
          "m~n": 8
        }
        JSON;

    /** @return iterable<string, array{string, string}> RFC 6901 section 5 */
    public static function rfcExamples(): iterable
    {
        yield 'root' => ['', self::RFC6901_DOC];
        yield '/foo' => ['/foo', '["bar","baz"]'];
        yield '/foo/0' => ['/foo/0', '"bar"'];
        yield '/' => ['/', '0'];
        yield '/a~1b' => ['/a~1b', '1'];
        yield '/c%d' => ['/c%d', '2'];
        yield '/e^f' => ['/e^f', '3'];
        yield '/g|h' => ['/g|h', '4'];
        yield '/i\\j' => ['/i\\j', '5'];
        yield '/k"l' => ['/k"l', '6'];
        yield '/ ' => ['/ ', '7'];
        yield '/m~0n' => ['/m~0n', '8'];
    }

    #[DataProvider('rfcExamples')]
    public function testRfc6901Examples(string $pointer, string $expectedJson): void
    {
        $doc = Json::decode(self::RFC6901_DOC);
        self::assertTrue(Json::equals(Json::decode($expectedJson), Pointer::parse($pointer)->get($doc)));
    }

    public function testEscapingRoundTrip(): void
    {
        self::assertSame('~0~1', Pointer::escape('~/'));
        self::assertSame('~1', Pointer::unescape('~01'), '~01 must decode to "~1", not "/"');
        $p = Pointer::fromTokens(['a/b', 'm~n', '', '0']);
        self::assertSame('/a~1b/m~0n//0', (string) $p);
        self::assertSame(['a/b', 'm~n', '', '0'], Pointer::parse('/a~1b/m~0n//0')->tokens());
    }

    public function testNumericLookingObjectKeys(): void
    {
        $doc = Json::decode('{"0": "zero", "01": "leading", "1e0": "sci", "-": "dash"}');
        self::assertSame('zero', Pointer::parse('/0')->get($doc));
        self::assertSame('leading', Pointer::parse('/01')->get($doc));
        self::assertSame('sci', Pointer::parse('/1e0')->get($doc));
        self::assertSame('dash', Pointer::parse('/-')->get($doc));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidArrayIndexes(): iterable
    {
        yield 'leading zero' => ['/01'];
        yield 'exponent' => ['/1e0'];
        yield 'negative' => ['/-1'];
        yield 'dash' => ['/-'];
        yield 'out of range' => ['/2'];
        yield 'plus' => ['/+1'];
        yield 'space' => ['/ 1'];
    }

    #[DataProvider('invalidArrayIndexes')]
    public function testInvalidArrayIndexes(string $pointer): void
    {
        $this->expectException(PointerException::class);
        Pointer::parse($pointer)->get(['a', 'b']);
    }

    public function testInvalidSyntax(): void
    {
        foreach (['foo', '/a~2', '/a~'] as $bad) {
            try {
                Pointer::parse($bad);
                self::fail("expected failure for $bad");
            } catch (PointerException $e) {
                self::assertSame($bad, $e->getPointer());
            }
        }
    }

    public function testHasTreatsNullAsExisting(): void
    {
        $doc = Json::decode('{"a": null, "b": [null]}');
        self::assertTrue(Pointer::parse('/a')->has($doc));
        self::assertTrue(Pointer::parse('/b/0')->has($doc));
        self::assertFalse(Pointer::parse('/c')->has($doc));
        self::assertFalse(Pointer::parse('/a/x')->has($doc));
    }

    public function testTraversalIntoScalarFails(): void
    {
        $this->expectException(PointerException::class);
        $this->expectExceptionMessage('Cannot traverse into a string at "/a"');
        Pointer::parse('/a/b')->get(Json::decode('{"a": "x"}'));
    }

    public function testParentAppendAndPrefix(): void
    {
        $p = Pointer::parse('/a/b');
        self::assertSame('/a', $p->parent()->toString());
        self::assertSame('b', $p->last());
        self::assertNull(Pointer::root()->last());
        self::assertSame('/a/b/0', $p->append(0)->toString());
        self::assertTrue(Pointer::parse('/a')->isProperPrefixOf($p));
        self::assertFalse($p->isProperPrefixOf($p));
        self::assertFalse(Pointer::parse('/a/bc')->isProperPrefixOf(Pointer::parse('/a/b/c')));
        self::assertTrue(Pointer::root()->isRoot());
        $this->expectException(PointerException::class);
        Pointer::root()->parent();
    }
}
