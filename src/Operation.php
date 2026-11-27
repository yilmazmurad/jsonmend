<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend;

use Yilmazmurad\JsonMend\Exception\InvalidDocumentException;
use Yilmazmurad\JsonMend\Exception\InvalidPatchException;
use Yilmazmurad\JsonMend\Exception\PointerException;

/**
 * A single, validated RFC 6902 operation.
 */
final class Operation implements \JsonSerializable
{
    private function __construct(
        public readonly OperationType $type,
        public readonly Pointer $path,
        public readonly ?Pointer $from,
        private readonly mixed $value,
    ) {
    }

    public static function add(string|Pointer $path, mixed $value): self
    {
        return new self(OperationType::Add, self::pointer($path), null, Json::import($value));
    }

    public static function remove(string|Pointer $path): self
    {
        return new self(OperationType::Remove, self::pointer($path), null, null);
    }

    public static function replace(string|Pointer $path, mixed $value): self
    {
        return new self(OperationType::Replace, self::pointer($path), null, Json::import($value));
    }

    public static function move(string|Pointer $from, string|Pointer $path): self
    {
        return self::fromParts(OperationType::Move, self::pointer($path), self::pointer($from), null, 0);
    }

    public static function copy(string|Pointer $from, string|Pointer $path): self
    {
        return new self(OperationType::Copy, self::pointer($path), self::pointer($from), null);
    }

    public static function test(string|Pointer $path, mixed $value): self
    {
        return new self(OperationType::Test, self::pointer($path), null, Json::import($value));
    }

    /**
     * Builds an operation from its JSON representation (\stdClass or associative array).
     *
     * @throws InvalidPatchException
     */
    public static function fromJson(mixed $operation, int $index = 0): self
    {
        if (is_array($operation) && ($operation === [] || !array_is_list($operation))) {
            $operation = (object) $operation;
        }
        if (!$operation instanceof \stdClass) {
            throw new InvalidPatchException(sprintf('operation must be a JSON object, %s given', get_debug_type($operation)), $index);
        }
        if (!property_exists($operation, 'op') || !is_string($operation->op)) {
            throw new InvalidPatchException('missing or non-string "op" member', $index);
        }
        $type = OperationType::tryFrom($operation->op);
        if ($type === null) {
            throw new InvalidPatchException(sprintf('unrecognized op "%s"', $operation->op), $index);
        }
        $path = self::member($operation, 'path', $index);

        $from = null;
        if ($type->requiresFrom()) {
            $from = self::member($operation, 'from', $index);
        }

        $value = null;
        if ($type->requiresValue()) {
            if (!property_exists($operation, 'value')) {
                throw new InvalidPatchException(sprintf('"%s" operation is missing the "value" member', $type->value), $index);
            }
            try {
                $value = Json::import($operation->value);
            } catch (InvalidDocumentException $e) {
                throw new InvalidPatchException('"value" is not a JSON value: ' . $e->getMessage(), $index, $e);
            }
        }

        return self::fromParts($type, $path, $from, $value, $index);
    }

    /** The operation value (deep copy), or null for remove/move/copy. */
    public function value(): mixed
    {
        return Json::import($this->value);
    }

    public function toObject(): \stdClass
    {
        $o = new \stdClass();
        $o->op = $this->type->value;
        if ($this->from !== null) {
            $o->from = $this->from->toString();
        }
        $o->path = $this->path->toString();
        if ($this->type->requiresValue()) {
            $o->value = Json::import($this->value);
        }

        return $o;
    }

    public function jsonSerialize(): \stdClass
    {
        return $this->toObject();
    }

    /** @throws InvalidPatchException */
    private static function fromParts(OperationType $type, Pointer $path, ?Pointer $from, mixed $value, int $index): self
    {
        if ($type === OperationType::Move && $from !== null && $from->isProperPrefixOf($path)) {
            throw new InvalidPatchException(sprintf('cannot move "%s" into its own child "%s"', $from, $path), $index);
        }

        return new self($type, $path, $from, $value);
    }

    /** @throws InvalidPatchException */
    private static function member(\stdClass $operation, string $name, int $index): Pointer
    {
        if (!property_exists($operation, $name) || !is_string($operation->{$name})) {
            throw new InvalidPatchException(sprintf('missing or non-string "%s" member', $name), $index);
        }
        try {
            return Pointer::parse($operation->{$name});
        } catch (PointerException $e) {
            throw new InvalidPatchException(sprintf('invalid "%s": %s', $name, $e->getMessage()), $index, $e);
        }
    }

    private static function pointer(string|Pointer $p): Pointer
    {
        return $p instanceof Pointer ? $p : Pointer::parse($p);
    }
}
