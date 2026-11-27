<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend;

use Yilmazmurad\JsonMend\Exception\InvalidDocumentException;

/**
 * JSON value helpers.
 *
 * jsonmend represents JSON values as:
 *  - JSON object  => \stdClass (so that an empty object `{}` stays distinct from `[]`)
 *  - JSON array   => PHP list (array with keys 0..n-1)
 *  - string, int, float, bool, null => the matching PHP scalar / null
 *
 * This is exactly what `json_decode($json, false)` produces.
 */
final class Json
{
    private const ENCODE_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    private function __construct()
    {
    }

    /**
     * Decodes JSON text into the jsonmend value model (objects become \stdClass).
     *
     * @throws InvalidDocumentException
     */
    public static function decode(string $json): mixed
    {
        try {
            return json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidDocumentException('Invalid JSON: ' . $e->getMessage(), null, $e);
        }
    }

    /**
     * Encodes a value to JSON text. Floats keep their fractional part (1.0 stays "1.0").
     *
     * @throws InvalidDocumentException
     */
    public static function encode(mixed $value, bool $pretty = false): string
    {
        $value = self::import($value);
        try {
            return json_encode($value, self::ENCODE_FLAGS | ($pretty ? JSON_PRETTY_PRINT : 0) | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidDocumentException('Value cannot be encoded as JSON: ' . $e->getMessage(), null, $e);
        }
    }

    /**
     * Returns a deep, normalized copy of a value in the jsonmend value model.
     *
     * - \stdClass objects are deep-cloned.
     * - PHP lists stay arrays (JSON arrays); an empty PHP array is treated as an empty JSON array.
     * - Non-list PHP arrays (associative arrays) are converted to \stdClass (JSON objects).
     * - \JsonSerializable objects are serialized first.
     *
     * @throws InvalidDocumentException for values that have no JSON representation
     */
    public static function import(mixed $value): mixed
    {
        if ($value === null || is_bool($value) || is_int($value) || is_string($value)) {
            return $value;
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidDocumentException('NAN and INF cannot be represented in JSON');
            }

            return $value;
        }
        if (is_array($value)) {
            if (array_is_list($value)) {
                $out = [];
                foreach ($value as $item) {
                    $out[] = self::import($item);
                }

                return $out;
            }
            $obj = new \stdClass();
            foreach ($value as $k => $v) {
                $obj->{(string) $k} = self::import($v);
            }

            return $obj;
        }
        if ($value instanceof \stdClass) {
            $obj = new \stdClass();
            foreach (get_object_vars($value) as $k => $v) {
                $obj->{(string) $k} = self::import($v);
            }

            return $obj;
        }
        if ($value instanceof \JsonSerializable) {
            return self::import($value->jsonSerialize());
        }

        throw new InvalidDocumentException(sprintf('Values of type %s cannot be represented in JSON', get_debug_type($value)));
    }

    /**
     * Converts a jsonmend value to plain PHP arrays (objects become associative arrays).
     *
     * Note: this is lossy, an empty object `{}` becomes `[]`.
     */
    public static function toArray(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = self::toArray($v);
            }

            return $out;
        }

        return $value;
    }

    /**
     * JSON equality as defined by RFC 6902 section 4.6 ("test"):
     * numbers compare by value (1 == 1.0), objects ignore member order, arrays are ordered.
     */
    public static function equals(mixed $a, mixed $b): bool
    {
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return $a == $b;
        }
        if (is_array($a) && is_array($b)) {
            if (count($a) !== count($b)) {
                return false;
            }
            foreach ($a as $i => $item) {
                if (!array_key_exists($i, $b) || !self::equals($item, $b[$i])) {
                    return false;
                }
            }

            return true;
        }
        if ($a instanceof \stdClass && $b instanceof \stdClass) {
            $va = get_object_vars($a);
            $vb = get_object_vars($b);
            if (count($va) !== count($vb)) {
                return false;
            }
            foreach ($va as $k => $v) {
                if (!array_key_exists($k, $vb) || !self::equals($v, $vb[$k])) {
                    return false;
                }
            }

            return true;
        }

        return $a === $b;
    }

    /** @phpstan-assert-if-true \stdClass $value */
    public static function isObject(mixed $value): bool
    {
        return $value instanceof \stdClass;
    }

    /**
     * @phpstan-assert-if-true list<mixed> $value
     */
    public static function isArray(mixed $value): bool
    {
        return is_array($value) && array_is_list($value);
    }
}
