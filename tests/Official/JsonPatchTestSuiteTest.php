<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Tests\Official;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yilmazmurad\JsonMend\Exception\JsonMendException;
use Yilmazmurad\JsonMend\Json;
use Yilmazmurad\JsonMend\JsonPatch;

/**
 * Runs the community test suite from https://github.com/json-patch/json-patch-tests.
 */
final class JsonPatchTestSuiteTest extends TestCase
{
    /** @return iterable<string, array{\stdClass}> */
    public static function cases(): iterable
    {
        foreach (['tests.json', 'spec_tests.json'] as $file) {
            $raw = file_get_contents(__DIR__ . '/../fixtures/json-patch-tests/' . $file);
            self::assertIsString($raw);
            $records = Json::decode($raw);
            self::assertIsArray($records);
            foreach ($records as $i => $record) {
                self::assertInstanceOf(\stdClass::class, $record);
                if (!property_exists($record, 'doc') || !property_exists($record, 'patch')) {
                    continue; // comment-only record
                }
                $comment = property_exists($record, 'comment') && is_string($record->comment) ? $record->comment : '';
                yield sprintf('%s #%d %s', $file, $i, $comment) => [$record];
            }
        }
    }

    #[DataProvider('cases')]
    public function testCase(\stdClass $record): void
    {
        if (property_exists($record, 'disabled') && $record->disabled === true) {
            self::markTestSkipped('disabled in upstream suite');
        }
        $patch = $record->patch;
        self::assertIsArray($patch);

        if (property_exists($record, 'error')) {
            $this->expectException(JsonMendException::class);
            JsonPatch::apply($record->doc, $patch);

            return;
        }

        $before = Json::encode($record->doc);
        $result = JsonPatch::apply($record->doc, $patch);
        self::assertSame($before, Json::encode($record->doc), 'input document must not be mutated');

        if (property_exists($record, 'expected')) {
            self::assertTrue(
                Json::equals($record->expected, $result),
                sprintf('expected %s, got %s', Json::encode($record->expected), Json::encode($result)),
            );
        } else {
            $this->addToAssertionCount(1); // only "must not throw"
        }
    }
}
