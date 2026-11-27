<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yilmazmurad\JsonMend\Json;
use Yilmazmurad\JsonMend\JsonPatch;
use Yilmazmurad\JsonMend\Patch;

final class DiffTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function pairs(): iterable
    {
        yield 'identical' => ['{"a":[1,2,{"b":null}]}', '{"a":[1,2,{"b":null}]}'];
        yield 'scalars' => ['1', '"one"'];
        yield 'root type change' => ['{"a":1}', '[1]'];
        yield 'object vs array empty' => ['{}', '[]'];
        yield 'array vs object empty' => ['[]', '{}'];
        yield 'member change' => ['{"a":1,"b":2}', '{"a":1,"b":3}'];
        yield 'add remove members' => ['{"a":1,"b":2}', '{"b":2,"c":3}'];
        yield 'nested' => ['{"a":{"b":{"c":[1,2,3]}}}', '{"a":{"b":{"c":[1,3],"d":{}}}}'];
        yield 'array append' => ['[1,2]', '[1,2,3,4]'];
        yield 'array prepend' => ['[3,4]', '[1,2,3,4]'];
        yield 'array insert middle' => ['[1,4]', '[1,2,3,4]'];
        yield 'array remove middle' => ['[1,2,3,4]', '[1,4]'];
        yield 'array remove all' => ['[1,2,3]', '[]'];
        yield 'array from empty' => ['[]', '[1,2,3]'];
        yield 'array reverse' => ['[1,2,3,4,5]', '[5,4,3,2,1]'];
        yield 'array of objects' => ['[{"id":1,"v":"a"},{"id":2,"v":"b"}]', '[{"id":1,"v":"A"},{"id":3},{"id":2,"v":"b"}]'];
        yield 'duplicates' => ['[1,1,1]', '[1,1]'];
        yield 'special keys' => ['{"a/b":1,"m~n":2,"":3}', '{"a/b":2,"":{"x":[]},"~1":4}'];
        yield 'numeric keys' => ['{"0":"a","1":"b"}', '{"1":"B","2":"c"}'];
        yield 'int vs float equal' => ['{"n":1}', '{"n":1.0}'];
        yield 'null values' => ['{"a":null,"b":1}', '{"a":1,"b":null,"c":null}'];
        yield 'empty object vs empty array member' => ['{"x":{}}', '{"x":[]}'];
        yield 'deep arrays' => ['[[1,[2,[3]]],[4]]', '[[1,[2,[3,3.5]]],[],[5]]'];
        yield 'unicode' => ['{"şehir":"İzmir"}', '{"şehir":"Çiğli","ülke":"TR"}'];
    }

    #[DataProvider('pairs')]
    public function testRoundTrip(string $a, string $b): void
    {
        $docA = Json::decode($a);
        $docB = Json::decode($b);
        $patch = JsonPatch::diff($docA, $docB);
        $result = $patch->apply($docA);
        self::assertTrue(Json::equals($docB, $result), sprintf('patch %s produced %s', $patch->toJson(), Json::encode($result)));
        // also survives a JSON round-trip of the patch itself
        self::assertTrue(Json::equals($docB, JsonPatch::apply($docA, $patch->toJson())));
        self::assertSame($a, Json::encode(Json::decode($a)));
    }

    public function testIdenticalDocumentsYieldEmptyPatch(): void
    {
        self::assertTrue(JsonPatch::diff(Json::decode('{"a":[1,{}]}'), Json::decode('{"a":[1,{}]}'))->isEmpty());
    }

    public function testDiffOutputIsReadable(): void
    {
        $patch = JsonPatch::diff(
            Json::decode('{"name":"jsonmend","tags":["php","json"],"old":true}'),
            Json::decode('{"name":"jsonmend","tags":["php","json","rfc6902"],"version":1}'),
        );
        self::assertSame(
            '[{"op":"remove","path":"/old"},{"op":"add","path":"/tags/-","value":"rfc6902"},{"op":"add","path":"/version","value":1}]',
            $patch->toJson(),
        );
    }

    /**
     * Property test: random documents, random mutations, diff must round-trip.
     */
    public function testRandomizedRoundTrip(): void
    {
        mt_srand(20261127);
        for ($i = 0; $i < 500; ++$i) {
            $a = self::randomValue(3);
            $b = mt_rand(0, 3) === 0 ? self::randomValue(3) : self::mutate(Json::import($a), 3);
            $patch = JsonPatch::diff($a, $b);
            $result = $patch->apply($a);
            self::assertTrue(
                Json::equals($b, $result),
                sprintf("a=%s\nb=%s\npatch=%s\ngot=%s", Json::encode($a), Json::encode($b), $patch->toJson(), Json::encode($result)),
            );
            self::assertTrue(Json::equals($b, Patch::from($patch->toJson())->apply($a)));
        }
    }

    private static function randomValue(int $depth): mixed
    {
        $kind = mt_rand(0, $depth > 0 ? 7 : 4);

        return match ($kind) {
            0 => null,
            1 => mt_rand(0, 1) === 1,
            2 => mt_rand(-5, 5),
            3 => mt_rand(0, 1) === 1 ? mt_rand(0, 4) / 2 : 'x',
            4 => ['', 'a', 'a/b', '~', '0'][mt_rand(0, 4)],
            5, 6 => self::randomObject($depth - 1),
            default => self::randomList($depth - 1),
        };
    }

    private static function randomObject(int $depth): \stdClass
    {
        $o = new \stdClass();
        $keys = ['a', 'b', 'c', '0', '1', '', 'a/b', 'm~n', '-'];
        for ($n = mt_rand(0, 4); $n > 0; --$n) {
            $o->{$keys[mt_rand(0, count($keys) - 1)]} = self::randomValue($depth);
        }

        return $o;
    }

    /** @return list<mixed> */
    private static function randomList(int $depth): array
    {
        $l = [];
        for ($n = mt_rand(0, 5); $n > 0; --$n) {
            $l[] = self::randomValue($depth);
        }

        return $l;
    }

    private static function mutate(mixed $v, int $depth): mixed
    {
        if ($v instanceof \stdClass) {
            foreach (get_object_vars($v) as $k => $child) {
                $r = mt_rand(0, 5);
                if ($r === 0) {
                    unset($v->{(string) $k});
                } elseif ($r === 1) {
                    $v->{(string) $k} = self::mutate($child, $depth - 1);
                }
            }
            if (mt_rand(0, 2) === 0) {
                $v->{'new' . mt_rand(0, 3)} = self::randomValue(max(0, $depth - 1));
            }

            return $v;
        }
        if (is_array($v)) {
            $v = array_values($v);
            $r = mt_rand(0, 4);
            if ($r === 0 && $v !== []) {
                array_splice($v, mt_rand(0, count($v) - 1), 1);
            } elseif ($r === 1) {
                array_splice($v, mt_rand(0, count($v)), 0, [self::randomValue(max(0, $depth - 1))]);
            } elseif ($r === 2 && $v !== []) {
                $i = mt_rand(0, count($v) - 1);
                $v[$i] = self::mutate($v[$i], $depth - 1);
            } elseif ($r === 3) {
                shuffle($v);
            }

            return $v;
        }

        return mt_rand(0, 1) === 1 ? self::randomValue(1) : $v;
    }
}
