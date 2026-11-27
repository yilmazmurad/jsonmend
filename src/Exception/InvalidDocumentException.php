<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend\Exception;

/**
 * Thrown when a value cannot be represented as JSON (resources, non-stdClass objects,
 * NAN/INF, invalid JSON text) or when a requested result cannot be expressed in the
 * target format (e.g. an RFC 7396 merge patch that would need to set a member to null).
 */
final class InvalidDocumentException extends JsonMendException
{
}
