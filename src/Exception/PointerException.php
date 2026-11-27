<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Exception;

/**
 * Thrown when a JSON Pointer is syntactically invalid or cannot be resolved against a document
 * (missing member, bad or out-of-range array index, traversal into a scalar, ...).
 */
final class PointerException extends JsonMendException
{
    public function __construct(
        string $message,
        private readonly string $pointer = '',
        ?int $operationIndex = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $operationIndex, $previous);
    }

    /** The pointer (RFC 6901 string form) that failed. */
    public function getPointer(): string
    {
        return $this->pointer;
    }

    public function withOperationIndex(int $operationIndex): self
    {
        return new self($this->getMessage(), $this->pointer, $operationIndex, $this);
    }
}
