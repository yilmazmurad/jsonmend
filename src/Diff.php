<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend;

/**
 * Generates an RFC 6902 patch that transforms one document into another.
 *
 * Strategy:
 *  - objects are compared member by member (remove, then recurse, then add);
 *  - arrays: the common prefix and suffix are skipped, the remaining middle part is diffed
 *    element-wise and the length difference is expressed with "remove" / "add" operations;
 *  - anything else (different types or scalars) becomes a single "replace".
 *
 * The result is always correct (apply(diff(a, b), a) == b) but not necessarily minimal.
 *
 * @internal use {@see JsonPatch::diff()}
 */
final class Diff
{
    /** @var list<Operation> */
    private array $ops = [];

    private function __construct()
    {
    }

    public static function compute(mixed $source, mixed $target): Patch
    {
        $diff = new self();
        $diff->walk(Json::import($source), Json::import($target), Pointer::root());

        return Patch::fromOperations($diff->ops);
    }

    private function walk(mixed $a, mixed $b, Pointer $path): void
    {
        if (Json::equals($a, $b)) {
            return;
        }
        if ($a instanceof \stdClass && $b instanceof \stdClass) {
            $this->objects($a, $b, $path);

            return;
        }
        if (is_array($a) && is_array($b)) {
            $this->arrays(array_values($a), array_values($b), $path);

            return;
        }
        $this->ops[] = Operation::replace($path, $b);
    }

    private function objects(\stdClass $a, \stdClass $b, Pointer $path): void
    {
        $va = get_object_vars($a);
        $vb = get_object_vars($b);
        foreach ($va as $key => $_) {
            if (!array_key_exists($key, $vb)) {
                $this->ops[] = Operation::remove($path->append($key));
            }
        }
        foreach ($va as $key => $value) {
            if (array_key_exists($key, $vb)) {
                $this->walk($value, $vb[$key], $path->append($key));
            }
        }
        foreach ($vb as $key => $value) {
            if (!array_key_exists($key, $va)) {
                $this->ops[] = Operation::add($path->append($key), $value);
            }
        }
    }

    /**
     * @param list<mixed> $a
     * @param list<mixed> $b
     */
    private function arrays(array $a, array $b, Pointer $path): void
    {
        $la = count($a);
        $lb = count($b);
        $prefix = 0;
        while ($prefix < $la && $prefix < $lb && Json::equals($a[$prefix], $b[$prefix])) {
            ++$prefix;
        }
        $suffix = 0;
        while ($suffix < $la - $prefix && $suffix < $lb - $prefix && Json::equals($a[$la - 1 - $suffix], $b[$lb - 1 - $suffix])) {
            ++$suffix;
        }
        $ma = $la - $prefix - $suffix;
        $mb = $lb - $prefix - $suffix;
        $common = min($ma, $mb);
        for ($k = 0; $k < $common; ++$k) {
            $this->walk($a[$prefix + $k], $b[$prefix + $k], $path->append($prefix + $k));
        }
        for ($k = $common; $k < $ma; ++$k) {
            // Each removal shifts the rest left, so the same index is removed repeatedly.
            $this->ops[] = Operation::remove($path->append($prefix + $common));
        }
        for ($k = $common; $k < $mb; ++$k) {
            $index = $prefix + $k;
            $this->ops[] = Operation::add($path->append($index === $lb - 1 && $suffix === 0 ? '-' : (string) $index), $b[$index]);
        }
    }
}
