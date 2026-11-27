<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Yilmazmurad\JsonMend\Exception\InvalidDocumentException;
use Yilmazmurad\JsonMend\Json;

final class JsonTest extends TestCase
{
    public function testEmptyObjectAndArrayStayDistinct(): void
    {
        $v = Json::decode('{"o": {}, "a": []}');
        self::assertSame('{"o":{},"a":[]}', Json::encode($v));
        self::assertFalse(Json::equals(new \stdClass(), []));
    }

    public function testEqualsSemantics(): void
    {
        self::assertTrue(Json::equals(1, 1.0));
        self::assertFalse(Json::equals(1, '1'));
        self::assertFalse(Json::equals(0, false));
        self::assertFalse(Json::equals(null, false));
        self::assertTrue(Json::equals(Json::decode('{"a":1,"b":2}'), Json::decode('{"b":2,"a":1}')));
        self::assertFalse(Json::equals([1, 2], [2, 1]));
        self::assertFalse(Json::equals(Json::decode('{"a":1}'), Json::decode('{"a":1,"b":null}')));
    }

    public function testImportConvertsAssociativeArraysAndDeepCopies(): void
    {
        $inner = new \stdClass();
        $inner->x = 1;
        $src = ['k' => ['list', 'of'], 'obj' => $inner, '0' => 'numeric key'];
        $out = Json::import($src);
        self::assertInstanceOf(\stdClass::class, $out);
        self::assertSame('{"k":["list","of"],"obj":{"x":1},"0":"numeric key"}', Json::encode($out));
        self::assertNotSame($inner, $out->obj);
    }

    public function testImportRejectsNonJsonValues(): void
    {
        $this->expectException(InvalidDocumentException::class);
        Json::import(new \DateTimeImmutable());
    }

    public function testImportRejectsNan(): void
    {
        $this->expectException(InvalidDocumentException::class);
        Json::import(NAN);
    }

    public function testDecodeErrors(): void
    {
        $this->expectException(InvalidDocumentException::class);
        Json::decode('{nope');
    }

    public function testToArrayAndEncodeFlags(): void
    {
        self::assertSame(['a' => ['b' => [1, 2]]], Json::toArray(Json::decode('{"a":{"b":[1,2]}}')));
        self::assertSame('{"u":"ş/ğ","f":1.0}', Json::encode(Json::decode('{"u":"ş/ğ","f":1.0}')));
        self::assertTrue(Json::isObject(Json::decode('{}')));
        self::assertTrue(Json::isArray(Json::decode('[1]')));
        self::assertFalse(Json::isArray(Json::decode('{"a":1}')));
    }
}
