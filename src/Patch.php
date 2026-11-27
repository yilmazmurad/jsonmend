<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend;

use Yilmazmurad\JsonMend\Exception\InvalidDocumentException;
use Yilmazmurad\JsonMend\Exception\InvalidPatchException;
use Yilmazmurad\JsonMend\Exception\JsonMendException;
use Yilmazmurad\JsonMend\Exception\PatchTestFailedException;
use Yilmazmurad\JsonMend\Exception\PointerException;

/**
 * An immutable, validated RFC 6902 JSON Patch document.
 *
 * Application is atomic: the input document is never modified, and if any operation fails
 * an exception is thrown and no partial result is returned.
 *
 * @implements \IteratorAggregate<int, Operation>
 */
final class Patch implements \IteratorAggregate, \Countable, \JsonSerializable
{
    /** @param list<Operation> $operations */
    private function __construct(private readonly array $operations)
    {
    }

    /**
     * @param iterable<mixed> $operations Operation instances or their JSON form (\stdClass / associative arrays)
     *
     * @throws InvalidPatchException
     */
    public static function fromOperations(iterable $operations): self
    {
        if (is_array($operations) && !array_is_list($operations)) {
            throw new InvalidPatchException('a JSON Patch must be a JSON array of operations');
        }
        $ops = [];
        $i = 0;
        foreach ($operations as $op) {
            $ops[] = $op instanceof Operation ? $op : Operation::fromJson($op, $i);
            ++$i;
        }

        return new self($ops);
    }

    /**
     * Parses a JSON Patch from JSON text, or from an already decoded value.
     *
     * @throws InvalidPatchException
     */
    public static function from(mixed $patch): self
    {
        if ($patch instanceof self) {
            return $patch;
        }
        if (is_string($patch)) {
            try {
                $patch = Json::decode($patch);
            } catch (InvalidDocumentException $e) {
                throw new InvalidPatchException($e->getMessage(), null, $e);
            }
        }
        if (!is_iterable($patch)) {
            throw new InvalidPatchException(sprintf('a JSON Patch must be a JSON array of operations, %s given', get_debug_type($patch)));
        }

        return self::fromOperations($patch);
    }

    /** @return list<Operation> */
    public function operations(): array
    {
        return $this->operations;
    }

    public function isEmpty(): bool
    {
        return $this->operations === [];
    }

    public function count(): int
    {
        return count($this->operations);
    }

    /** @return \ArrayIterator<int, Operation> */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->operations);
    }

    /** @return list<\stdClass> */
    public function toArray(): array
    {
        return array_map(static fn (Operation $op): \stdClass => $op->toObject(), $this->operations);
    }

    /** @return list<\stdClass> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function toJson(bool $pretty = false): string
    {
        return Json::encode($this->toArray(), $pretty);
    }

    /** Returns a new patch with the operations of $other appended. */
    public function concat(self $other): self
    {
        return new self([...$this->operations, ...$other->operations]);
    }

    /**
     * Applies the patch and returns the patched document. The input is not modified.
     *
     * @throws JsonMendException PointerException / PatchTestFailedException / InvalidDocumentException,
     *                           each carrying the failing operation index
     */
    public function apply(mixed $document): mixed
    {
        $doc = Json::import($document);
        foreach ($this->operations as $index => $op) {
            try {
                $doc = $this->applyOperation($doc, $op, $index);
            } catch (PointerException $e) {
                throw $e->getOperationIndex() === null ? $e->withOperationIndex($index) : $e;
            }
        }

        return $doc;
    }

    /** @throws JsonMendException */
    private function applyOperation(mixed $doc, Operation $op, int $index): mixed
    {
        $path = $op->path;
        switch ($op->type) {
            case OperationType::Add:
                return self::add($doc, $path, $op->value());
            case OperationType::Remove:
                return self::remove($doc, $path);
            case OperationType::Replace:
                if ($path->isRoot()) {
                    return $op->value();
                }

                return self::modify($doc, $path, 0, static function (mixed $parent, string $token) use ($path, $op): mixed {
                    if ($parent instanceof \stdClass) {
                        if (!property_exists($parent, $token)) {
                            throw new PointerException(sprintf('cannot replace missing member "%s"', $path), $path->toString());
                        }
                        $parent->{$token} = $op->value();

                        return $parent;
                    }
                    if (is_array($parent)) {
                        $i = self::existingIndex($parent, $token, $path);
                        $parent[$i] = $op->value();

                        return $parent;
                    }

                    throw self::scalarParent($path, $parent);
                });
            case OperationType::Move:
                \assert($op->from !== null);
                if ($op->from->toString() === $path->toString()) {
                    $op->from->get($doc); // must still exist

                    return $doc;
                }
                $value = $op->from->get($doc);
                $doc = self::remove($doc, $op->from);

                return self::add($doc, $path, $value);
            case OperationType::Copy:
                \assert($op->from !== null);

                return self::add($doc, $path, Json::import($op->from->get($doc)));
            case OperationType::Test:
                $actual = $path->get($doc);
                if (!Json::equals($actual, $op->value())) {
                    throw new PatchTestFailedException(
                        sprintf('test failed at "%s": value is not equal to the expected value', $path),
                        $path->toString(),
                        $op->value(),
                        $actual,
                        $index,
                    );
                }

                return $doc;
        }
    }

    /** @throws PointerException */
    private static function add(mixed $doc, Pointer $path, mixed $value): mixed
    {
        if ($path->isRoot()) {
            return $value;
        }

        return self::modify($doc, $path, 0, static function (mixed $parent, string $token) use ($path, $value): mixed {
            if ($parent instanceof \stdClass) {
                $parent->{$token} = $value;

                return $parent;
            }
            if (is_array($parent)) {
                $i = Pointer::parseIndex($token, $path->toString());
                $count = count($parent);
                if ($i === null) {
                    $parent[] = $value;

                    return $parent;
                }
                if ($i > $count) {
                    throw new PointerException(sprintf('array index %d is out of bounds (size %d) at "%s"', $i, $count, $path), $path->toString());
                }
                array_splice($parent, $i, 0, [$value]);

                return $parent;
            }

            throw self::scalarParent($path, $parent);
        });
    }

    /** @throws PointerException */
    private static function remove(mixed $doc, Pointer $path): mixed
    {
        if ($path->isRoot()) {
            throw new PointerException('cannot remove the root of the document', '');
        }

        return self::modify($doc, $path, 0, static function (mixed $parent, string $token) use ($path): mixed {
            if ($parent instanceof \stdClass) {
                if (!property_exists($parent, $token)) {
                    throw new PointerException(sprintf('cannot remove missing member "%s"', $path), $path->toString());
                }
                unset($parent->{$token});

                return $parent;
            }
            if (is_array($parent)) {
                $i = self::existingIndex($parent, $token, $path);
                array_splice($parent, $i, 1);

                return $parent;
            }

            throw self::scalarParent($path, $parent);
        });
    }

    /**
     * Walks to the parent of $path and lets $fn transform it, rebuilding PHP arrays on the way back.
     *
     * @param callable(mixed, string): mixed $fn
     *
     * @throws PointerException
     */
    private static function modify(mixed $node, Pointer $path, int $depth, callable $fn): mixed
    {
        $tokens = $path->tokens();
        $token = $tokens[$depth];
        if ($depth === count($tokens) - 1) {
            return $fn($node, $token);
        }
        try {
            $child = Pointer::fromTokens([$token])->get($node);
        } catch (PointerException $e) {
            $at = Pointer::fromTokens(array_slice($tokens, 0, $depth + 1));
            throw new PointerException(sprintf('path "%s" does not exist (missing "%s")', $path, $at), $path->toString(), null, $e);
        }
        $newChild = self::modify($child, $path, $depth + 1, $fn);
        if ($node instanceof \stdClass) {
            $node->{$token} = $newChild;

            return $node;
        }
        \assert(is_array($node));
        $i = Pointer::parseIndex($token, $path->toString());
        \assert($i !== null);
        $node[$i] = $newChild;

        return $node;
    }

    /**
     * @param array<mixed> $array
     *
     * @throws PointerException
     */
    private static function existingIndex(array $array, string $token, Pointer $path): int
    {
        $i = Pointer::parseIndex($token, $path->toString());
        if ($i === null || $i >= count($array)) {
            throw new PointerException(sprintf('array index "%s" is out of bounds (size %d) at "%s"', $token, count($array), $path), $path->toString());
        }

        return $i;
    }

    private static function scalarParent(Pointer $path, mixed $parent): PointerException
    {
        return new PointerException(sprintf('cannot address a member of a %s at "%s"', get_debug_type($parent), $path), $path->toString());
    }
}
