<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend;

/** RFC 6902 operation names. */
enum OperationType: string
{
    case Add = 'add';
    case Remove = 'remove';
    case Replace = 'replace';
    case Move = 'move';
    case Copy = 'copy';
    case Test = 'test';

    public function requiresValue(): bool
    {
        return $this === self::Add || $this === self::Replace || $this === self::Test;
    }

    public function requiresFrom(): bool
    {
        return $this === self::Move || $this === self::Copy;
    }
}
