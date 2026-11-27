<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Yilmazmurad\JsonMend\Exception\InvalidPatchException;
use Yilmazmurad\JsonMend\Exception\JsonMendException;
use Yilmazmurad\JsonMend\Exception\PatchTestFailedException;
use Yilmazmurad\JsonMend\Exception\PointerException;
use Yilmazmurad\JsonMend\Json;
use Yilmazmurad\JsonMend\JsonPatch;
use Yilmazmurad\JsonMend\Operation;
use Yilmazmurad\JsonMend\OperationType;
use Yilmazmurad\JsonMend\Patch;

final class PatchTest extends TestCase
{
    private static function applyJson(string $doc, string $patch): string
    {
        return JsonPatch::applyJson($doc, $patch);
    }

    public function testAllOperations(): void
    {
        $result = self::applyJson(
            '{"a": {"b": [1, 2]}, "c": "x"}',
            '[
                {"op": "test", "path": "/c", "value": "x"},
                {"op": "add", "path": "/a/b/-", "value": 3},
                {"op": "add", "path": "/a/b/0", "value": 0},
                {"op": "replace", "path": "/c", "value": {}},
                {"op": "copy", "from": "/a/b", "path": "/d"},
                {"op": "move", "from": "/a/b/1", "path": "/e"},
                {"op": "remove", "path": "/a/b/0"}
            ]',
        );
        self::assertSame('{"a":{"b":[2,3]},"c":{},"d":[0,1,2,3],"e":1}', $result);
    }

    public function testApplyIsAtomicAndDoesNotMutateInput(): void
    {
        $doc = Json::decode('{"list": [1, 2], "obj": {"k": "v"}}');
        $before = Json::encode($doc);
        try {
            JsonPatch::apply($doc, [
                ['op' => 'add', 'path' => '/list/-', 'value' => 3],
                ['op' => 'replace', 'path' => '/obj/k', 'value' => 'changed'],
                ['op' => 'remove', 'path' => '/missing'],
            ]);
            self::fail('expected failure');
        } catch (PointerException $e) {
            self::assertSame(2, $e->getOperationIndex());
            self::assertSame('/missing', $e->getPointer());
            self::assertStringStartsWith('Operation #2: ', $e->getMessage());
        }
        self::assertSame($before, Json::encode($doc));
    }

    public function testSuccessfulApplyDoesNotMutateInputObjects(): void
    {
        $doc = Json::decode('{"o": {"k": 1}}');
        $out = JsonPatch::apply($doc, '[{"op":"replace","path":"/o/k","value":2}]');
        self::assertSame('{"o":{"k":1}}', Json::encode($doc));
        self::assertSame('{"o":{"k":2}}', Json::encode($out));
    }

    public function testTestFailureCarriesDetails(): void
    {
        try {
            JsonPatch::apply(Json::decode('{"a": [1]}'), '[{"op":"test","path":"/a/0","value":1.0},{"op":"test","path":"/a","value":[2]}]');
            self::fail('expected failure');
        } catch (PatchTestFailedException $e) {
            self::assertSame(1, $e->getOperationIndex());
            self::assertSame('/a', $e->getPath());
            self::assertSame([2], $e->getExpected());
            self::assertSame([1], $e->getActual());
        }
    }

    public function testInvalidPatchesReportIndex(): void
    {
        $cases = [
            '[{"op":"add","path":"/a","value":1},{"op":"nope","path":"/a"}]' => 1,
            '[{"op":"add","path":"/a"}]' => 0,
            '[{"op":"move","path":"/a"}]' => 0,
            '[{"op":"remove","path":"a"}]' => 0,
            '[{"op":"remove","path":"/a"}, 5]' => 1,
            '[{"op":"move","from":"/a","path":"/a/b"}]' => 0,
            '[{"path":"/a"}]' => 0,
        ];
        foreach ($cases as $patch => $index) {
            try {
                Patch::from($patch);
                self::fail("expected InvalidPatchException for $patch");
            } catch (InvalidPatchException $e) {
                self::assertSame($index, $e->getOperationIndex(), $patch);
            }
        }
    }

    public function testNonListPatchIsRejected(): void
    {
        foreach (['{"op":"add"}', '"x"', 'not json'] as $bad) {
            try {
                Patch::from($bad);
                self::fail("expected failure for $bad");
            } catch (InvalidPatchException $e) {
                self::assertNull($e->getOperationIndex());
            }
        }
    }

    public function testNullValueIsAValidValue(): void
    {
        self::assertSame('{"a":null}', self::applyJson('{}', '[{"op":"add","path":"/a","value":null}]'));
        self::assertSame('{"a":null}', self::applyJson('{"a":null}', '[{"op":"test","path":"/a","value":null}]'));
    }

    public function testNumericLookingKeysOnObjects(): void
    {
        self::assertSame(
            '{"0":"a","01":"b","-":"c"}',
            self::applyJson('{}', '[{"op":"add","path":"/0","value":"a"},{"op":"add","path":"/01","value":"b"},{"op":"add","path":"/-","value":"c"}]'),
        );
    }

    public function testEscapedTokens(): void
    {
        self::assertSame(
            '{"a/b":{"m~n":1}}',
            self::applyJson('{"a/b":{}}', '[{"op":"add","path":"/a~1b/m~0n","value":1}]'),
        );
    }

    public function testEmptyObjectVsEmptyArrayPreserved(): void
    {
        self::assertSame(
            '{"o":{},"a":[],"x":{"o":{}}}',
            self::applyJson('{"o":{},"a":[]}', '[{"op":"add","path":"/x","value":{"o":{}}}]'),
        );
    }

    public function testRootOperations(): void
    {
        self::assertSame('[1]', self::applyJson('{"a":1}', '[{"op":"add","path":"","value":[1]}]'));
        self::assertSame('"s"', self::applyJson('{"a":1}', '[{"op":"replace","path":"","value":"s"}]'));
        self::assertSame('{"a":1,"x":{"a":1}}', self::applyJson('{"a":1}', '[{"op":"copy","from":"","path":"/x"}]'));
        $this->expectException(PointerException::class);
        self::applyJson('{"a":1}', '[{"op":"remove","path":""}]');
    }

    public function testMoveToSameLocationIsNoOpButSourceMustExist(): void
    {
        self::assertSame('{"a":1}', self::applyJson('{"a":1}', '[{"op":"move","from":"/a","path":"/a"}]'));
        $this->expectException(PointerException::class);
        self::applyJson('{"a":1}', '[{"op":"move","from":"/b","path":"/b"}]');
    }

    public function testCopyIsDeep(): void
    {
        $out = JsonPatch::apply(Json::decode('{"a":{"x":1}}'), '[{"op":"copy","from":"/a","path":"/b"},{"op":"replace","path":"/b/x","value":2}]');
        self::assertSame('{"a":{"x":1},"b":{"x":2}}', Json::encode($out));
    }

    public function testArrayBoundsErrors(): void
    {
        foreach ([
            '[{"op":"add","path":"/3","value":0}]',
            '[{"op":"replace","path":"/2","value":0}]',
            '[{"op":"replace","path":"/-","value":0}]',
            '[{"op":"remove","path":"/-"}]',
            '[{"op":"add","path":"/0/x","value":0}]',
        ] as $patch) {
            try {
                self::applyJson('[1,2]', $patch);
                self::fail("expected failure for $patch");
            } catch (PointerException $e) {
                self::assertSame(0, $e->getOperationIndex());
            }
        }
    }

    public function testAssociativeArrayInputBecomesObjects(): void
    {
        $out = JsonPatch::apply(['name' => 'x', 'tags' => ['a']], [
            ['op' => 'add', 'path' => '/tags/-', 'value' => 'b'],
            ['op' => 'add', 'path' => '/meta', 'value' => ['k' => 'v']],
        ]);
        self::assertInstanceOf(\stdClass::class, $out);
        self::assertSame('{"name":"x","tags":["a","b"],"meta":{"k":"v"}}', Json::encode($out));
    }

    public function testBuilderSerializationAndReuse(): void
    {
        $patch = Patch::fromOperations([
            Operation::test('/v', 1),
            Operation::add('/list/-', ['k' => 'v']),
            Operation::replace('/v', 2),
            Operation::copy('/v', '/w'),
            Operation::move('/w', '/z'),
            Operation::remove('/list/0'),
        ]);
        self::assertCount(6, $patch);
        self::assertSame(OperationType::Test, $patch->operations()[0]->type);
        $json = $patch->toJson();
        self::assertSame(
            '[{"op":"test","path":"/v","value":1},{"op":"add","path":"/list/-","value":{"k":"v"}},{"op":"replace","path":"/v","value":2},{"op":"copy","from":"/v","path":"/w"},{"op":"move","from":"/w","path":"/z"},{"op":"remove","path":"/list/0"}]',
            $json,
        );
        self::assertSame($json, Patch::from($json)->toJson());
        self::assertSame($json, json_encode($patch, JSON_UNESCAPED_SLASHES));
        $doc = Json::decode('{"v":1,"list":[0]}');
        $first = $patch->apply($doc);
        $second = $patch->apply($doc);
        self::assertSame('{"v":2,"list":[{"k":"v"}],"z":2}', Json::encode($first));
        self::assertTrue(Json::equals($first, $second));
        self::assertNotSame($first, $second);
        self::assertFalse($patch->isEmpty());
        self::assertCount(7, $patch->concat(Patch::from('[{"op":"remove","path":"/z"}]')));
        $types = [];
        foreach ($patch as $op) {
            $types[] = $op->type->value;
        }
        self::assertSame(['test', 'add', 'replace', 'copy', 'move', 'remove'], $types);
    }

    public function testAllExceptionsShareBaseClass(): void
    {
        foreach (['[{"op":"x","path":""}]', '[{"op":"test","path":"","value":1}]', '[{"op":"remove","path":"/q"}]'] as $patch) {
            try {
                self::applyJson('{}', $patch);
                self::fail('expected failure');
            } catch (JsonMendException $e) {
                self::assertSame(0, $e->getOperationIndex());
            }
        }
    }
}
