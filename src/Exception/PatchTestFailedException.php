<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Exception;

/**
 * Thrown when a JSON Patch "test" operation does not match the document.
 */
final class PatchTestFailedException extends JsonMendException
{
    public function __construct(
        string $message,
        private readonly string $path,
        private readonly mixed $expected,
        private readonly mixed $actual,
        ?int $operationIndex = null,
    ) {
        parent::__construct($message, $operationIndex);
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getExpected(): mixed
    {
        return $this->expected;
    }

    public function getActual(): mixed
    {
        return $this->actual;
    }
}
