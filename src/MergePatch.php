<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend;

use Yilmazmurad\JsonMend\Exception\InvalidDocumentException;

/**
 * RFC 7396 JSON Merge Patch.
 */
final class MergePatch
{
    private function __construct()
    {
    }

    /**
     * Applies a merge patch to a target document and returns the result (inputs are not modified).
     *
     * Both arguments may be JSON-model values (\stdClass for objects) or associative arrays.
     *
     * @throws InvalidDocumentException
     */
    public static function apply(mixed $target, mixed $patch): mixed
    {
        return self::merge(Json::import($target), Json::import($patch));
    }

    /**
     * Same as {@see apply()} but takes and returns JSON text.
     *
     * @throws InvalidDocumentException
     */
    public static function applyJson(string $target, string $patch, bool $pretty = false): string
    {
        return Json::encode(self::merge(Json::decode($target), Json::decode($patch)), $pretty);
    }

    /**
     * Generates a merge patch that turns $source into $target, so that
     * apply($source, diff($source, $target)) == $target.
     *
     * @throws InvalidDocumentException when $target contains an object member whose value is null
     *                                  in a place the patch has to write it (RFC 7396 uses null to
     *                                  mean "remove", so such a change cannot be expressed)
     */
    public static function diff(mixed $source, mixed $target): mixed
    {
        return self::generate(Json::import($source), Json::import($target), '');
    }

    private static function merge(mixed $target, mixed $patch): mixed
    {
        if (!$patch instanceof \stdClass) {
            return $patch;
        }
        if (!$target instanceof \stdClass) {
            $target = new \stdClass();
        }
        foreach (get_object_vars($patch) as $name => $value) {
            $name = (string) $name;
            if ($value === null) {
                unset($target->{$name});
                continue;
            }
            $current = property_exists($target, $name) ? $target->{$name} : null;
            $target->{$name} = self::merge($current, $value);
        }

        return $target;
    }

    /** @throws InvalidDocumentException */
    private static function generate(mixed $source, mixed $target, string $path): mixed
    {
        if (!$target instanceof \stdClass) {
            return $target;
        }
        if (!$source instanceof \stdClass) {
            // The whole object is written; merge() would strip null members.
            self::assertNoNullMembers($target, $path);

            return $target;
        }
        $patch = new \stdClass();
        $vs = get_object_vars($source);
        $vt = get_object_vars($target);
        foreach ($vs as $name => $_) {
            if (!array_key_exists($name, $vt)) {
                $patch->{(string) $name} = null;
            }
        }
        foreach ($vt as $name => $value) {
            $name = (string) $name;
            $child = $path . '/' . Pointer::escape($name);
            if (array_key_exists($name, $vs)) {
                if (Json::equals($vs[$name], $value)) {
                    continue;
                }
                if ($value === null) {
                    throw self::nullError($child);
                }
                $patch->{$name} = self::generate($vs[$name], $value, $child);
                continue;
            }
            if ($value === null) {
                throw self::nullError($child);
            }
            $patch->{$name} = self::generate(null, $value, $child);
        }

        return $patch;
    }

    /** @throws InvalidDocumentException */
    private static function assertNoNullMembers(\stdClass $object, string $path): void
    {
        foreach (get_object_vars($object) as $name => $value) {
            $child = $path . '/' . Pointer::escape((string) $name);
            if ($value === null) {
                throw self::nullError($child);
            }
            if ($value instanceof \stdClass) {
                self::assertNoNullMembers($value, $child);
            }
        }
    }

    private static function nullError(string $path): InvalidDocumentException
    {
        return new InvalidDocumentException(sprintf('RFC 7396 cannot express setting "%s" to null (null means "remove" in a merge patch)', $path));
    }
}
