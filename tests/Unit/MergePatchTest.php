<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yilmazmurad\JsonMend\Exception\InvalidDocumentException;
use Yilmazmurad\JsonMend\Json;
use Yilmazmurad\JsonMend\MergePatch;

final class MergePatchTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> RFC 7396 Appendix A */
    public static function appendixA(): iterable
    {
        $cases = [
            ['{"a":"b"}', '{"a":"c"}', '{"a":"c"}'],
            ['{"a":"b"}', '{"b":"c"}', '{"a":"b","b":"c"}'],
            ['{"a":"b"}', '{"a":null}', '{}'],
            ['{"a":"b","b":"c"}', '{"a":null}', '{"b":"c"}'],
            ['{"a":["b"]}', '{"a":"c"}', '{"a":"c"}'],
            ['{"a":"c"}', '{"a":["b"]}', '{"a":["b"]}'],
            ['{"a":{"b":"c"}}', '{"a":{"b":"d","c":null}}', '{"a":{"b":"d"}}'],
            ['{"a":[{"b":"c"}]}', '{"a":[1]}', '{"a":[1]}'],
            ['["a","b"]', '["c","d"]', '["c","d"]'],
            ['{"a":"b"}', '["c"]', '["c"]'],
            ['{"a":"foo"}', 'null', 'null'],
            ['{"a":"foo"}', '"bar"', '"bar"'],
            ['{"e":null}', '{"a":1}', '{"e":null,"a":1}'],
            ['[1,2]', '{"a":"b","c":null}', '{"a":"b"}'],
            ['{}', '{"a":{"bb":{"ccc":null}}}', '{"a":{"bb":{}}}'],
        ];
        foreach ($cases as $i => [$target, $patch, $result]) {
            yield sprintf('A.%d %s + %s', $i + 1, $target, $patch) => [$target, $patch, $result];
        }
    }

    #[DataProvider('appendixA')]
    public function testAppendixA(string $target, string $patch, string $expected): void
    {
        self::assertSame($expected, MergePatch::applyJson($target, $patch));
    }

    /** @return iterable<string, array{string, string}> */
    public static function diffPairs(): iterable
    {
        yield 'change+add+remove' => ['{"a":1,"b":2}', '{"a":3,"c":4}'];
        yield 'nested' => ['{"a":{"b":{"c":1,"d":2}},"e":[1]}', '{"a":{"b":{"c":1,"d":3}},"e":[1,2]}'];
        yield 'object to scalar' => ['{"a":{"b":1}}', '{"a":5}'];
        yield 'scalar to object' => ['{"a":5}', '{"a":{"b":1}}'];
        yield 'root replace' => ['{"a":1}', '[1,2]'];
        yield 'to null root' => ['{"a":1}', 'null'];
        yield 'empty object member' => ['{"a":{"x":1}}', '{"a":{}}'];
        yield 'identical' => ['{"a":[1,{"b":null}]}', '{"a":[1,{"b":null}]}'];
        yield 'array with nulls' => ['{"a":1}', '{"a":[null]}'];
        yield 'numeric keys' => ['{"0":1,"1":2}', '{"1":3,"2":4}'];
    }

    #[DataProvider('diffPairs')]
    public function testDiffRoundTrip(string $source, string $target): void
    {
        $s = Json::decode($source);
        $t = Json::decode($target);
        $patch = MergePatch::diff($s, $t);
        self::assertTrue(Json::equals($t, MergePatch::apply($s, $patch)), Json::encode($patch));
        self::assertSame($source, Json::encode($s), 'source must not be mutated');
    }

    public function testDiffOutput(): void
    {
        self::assertSame(
            '{"b":null,"a":3,"c":{"d":[1]}}',
            Json::encode(MergePatch::diff(Json::decode('{"a":1,"b":2,"c":{"d":[],"e":1}}'), Json::decode('{"a":3,"c":{"d":[1],"e":1}}'))),
        );
        self::assertSame('{}', Json::encode(MergePatch::diff(Json::decode('{"a":1}'), Json::decode('{"a":1.0}'))));
    }

    public function testDiffCannotExpressNullMembers(): void
    {
        foreach ([['{"a":1}', '{"a":null}'], ['{}', '{"a":null}'], ['{"a":1}', '{"a":{"b":{"c":null}}}']] as [$s, $t]) {
            try {
                MergePatch::diff(Json::decode($s), Json::decode($t));
                self::fail("expected failure for $t");
            } catch (InvalidDocumentException $e) {
                self::assertStringContainsString('null', $e->getMessage());
            }
        }
    }

    public function testApplyDoesNotMutateInputs(): void
    {
        $target = Json::decode('{"a":{"b":1}}');
        $patch = Json::decode('{"a":{"c":2}}');
        $out = MergePatch::apply($target, $patch);
        self::assertSame('{"a":{"b":1}}', Json::encode($target));
        self::assertSame('{"a":{"b":1,"c":2}}', Json::encode($out));
    }
}
