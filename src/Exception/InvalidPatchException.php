<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Exception;

/**
 * Thrown when a JSON Patch document is malformed: not a list, an operation that is not an
 * object, unknown "op", missing or mistyped "path" / "from" / "value" members, moving a
 * location into one of its own children, ...
 */
final class InvalidPatchException extends JsonMendException
{
}
