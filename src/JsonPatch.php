<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend;

use Yilmazmurad\JsonMend\Exception\InvalidDocumentException;
use Yilmazmurad\JsonMend\Exception\JsonMendException;

/**
 * Static facade for RFC 6902 JSON Patch.
 */
final class JsonPatch
{
    private function __construct()
    {
    }

    /**
     * Applies a patch atomically and returns the new document. The input document is not modified.
     *
     * @param Patch|string|iterable<mixed> $patch a Patch, JSON text, or a list of operations
     *
     * @throws JsonMendException
     */
    public static function apply(mixed $document, Patch|string|iterable $patch): mixed
    {
        return Patch::from($patch)->apply($document);
    }

    /**
     * Applies a JSON-text patch to a JSON-text document and returns JSON text.
     *
     * @throws JsonMendException
     */
    public static function applyJson(string $document, string $patch, bool $pretty = false): string
    {
        return Json::encode(Patch::from($patch)->apply(Json::decode($document)), $pretty);
    }

    /**
     * Generates a patch that transforms $source into $target.
     *
     * @throws InvalidDocumentException
     */
    public static function diff(mixed $source, mixed $target): Patch
    {
        return Diff::compute($source, $target);
    }
}
