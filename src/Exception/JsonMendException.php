<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Exception;

/**
 * Base class for every exception thrown by jsonmend.
 *
 * When the error happened while applying a JSON Patch, the zero-based index of the
 * failing operation is available through {@see getOperationIndex()}.
 */
abstract class JsonMendException extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly ?int $operationIndex = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            $operationIndex === null ? $message : sprintf('Operation #%d: %s', $operationIndex, $message),
            0,
            $previous,
        );
    }

    /** Zero-based index of the failing patch operation, or null when not applicable. */
    public function getOperationIndex(): ?int
    {
        return $this->operationIndex;
    }
}
