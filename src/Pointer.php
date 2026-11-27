<?php

declare(strict_types=1);

namespace Yilmazmurad\JsonMend;

use Yilmazmurad\JsonMend\Exception\PointerException;

/**
 * Immutable RFC 6901 JSON Pointer.
 *
 * Reference tokens are stored unescaped; "~1" decodes to "/" and "~0" to "~".
 */
final class Pointer implements \Stringable
{
    /** @param list<string> $tokens */
    private function __construct(private readonly array $tokens)
    {
    }

    /**
     * Parses the RFC 6901 string representation ("" is the whole document, "/a/0/b~1c" ...).
     *
     * @throws PointerException
     */
    public static function parse(string $pointer): self
    {
        if ($pointer === '') {
            return new self([]);
        }
        if ($pointer[0] !== '/') {
            throw new PointerException(sprintf('JSON Pointer "%s" must be empty or start with "/"', $pointer), $pointer);
        }
        if (preg_match('/~(?![01])/', $pointer) === 1) {
            throw new PointerException(sprintf('JSON Pointer "%s" contains an invalid "~" escape (only ~0 and ~1 are allowed)', $pointer), $pointer);
        }
        $tokens = [];
        foreach (explode('/', substr($pointer, 1)) as $raw) {
            $tokens[] = self::unescape($raw);
        }

        return new self($tokens);
    }

    /** @param list<string> $tokens unescaped reference tokens */
    public static function fromTokens(array $tokens): self
    {
        return new self($tokens);
    }

    public static function root(): self
    {
        return new self([]);
    }

    public static function escape(string $token): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], $token);
    }

    public static function unescape(string $token): string
    {
        // Order matters: "~01" must become "~1", not "/".
        return str_replace(['~1', '~0'], ['/', '~'], $token);
    }

    /** @return list<string> */
    public function tokens(): array
    {
        return $this->tokens;
    }

    public function isRoot(): bool
    {
        return $this->tokens === [];
    }

    /** Returns a new pointer with one more (unescaped) reference token. */
    public function append(string|int $token): self
    {
        return new self([...$this->tokens, (string) $token]);
    }

    /** @throws PointerException when called on the root pointer */
    public function parent(): self
    {
        if ($this->tokens === []) {
            throw new PointerException('The root pointer has no parent', '');
        }

        return new self(array_slice($this->tokens, 0, -1));
    }

    /** Last reference token, or null for the root pointer. */
    public function last(): ?string
    {
        return $this->tokens === [] ? null : $this->tokens[count($this->tokens) - 1];
    }

    /** True when this pointer is a proper prefix of $other (i.e. $other is inside this location). */
    public function isProperPrefixOf(self $other): bool
    {
        $n = count($this->tokens);

        return $n < count($other->tokens) && array_slice($other->tokens, 0, $n) === $this->tokens;
    }

    public function toString(): string
    {
        $out = '';
        foreach ($this->tokens as $token) {
            $out .= '/' . self::escape($token);
        }

        return $out;
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * Resolves the pointer against a document.
     *
     * @throws PointerException when the location does not exist
     */
    public function get(mixed $document): mixed
    {
        $node = $document;
        foreach ($this->tokens as $depth => $token) {
            $node = $this->child($node, $token, $depth);
        }

        return $node;
    }

    /** True when the pointer resolves to an existing value (a null value counts as existing). */
    public function has(mixed $document): bool
    {
        try {
            $this->get($document);

            return true;
        } catch (PointerException) {
            return false;
        }
    }

    /**
     * Parses an array index token per RFC 6901: "0" or a number without leading zeros.
     * Returns null for "-" (the element after the last one).
     *
     * @throws PointerException
     */
    public static function parseIndex(string $token, string $pointer = ''): ?int
    {
        if ($token === '-') {
            return null;
        }
        if (preg_match('/^(0|[1-9][0-9]*)$/', $token) !== 1) {
            throw new PointerException(sprintf('"%s" is not a valid array index in JSON Pointer "%s"', $token, $pointer), $pointer);
        }
        $index = filter_var($token, FILTER_VALIDATE_INT);
        if ($index === false) {
            throw new PointerException(sprintf('Array index "%s" is too large in JSON Pointer "%s"', $token, $pointer), $pointer);
        }

        return $index;
    }

    /** @throws PointerException */
    private function child(mixed $node, string $token, int $depth): mixed
    {
        if ($node instanceof \stdClass) {
            if (!property_exists($node, $token)) {
                throw new PointerException(sprintf('Member "%s" not found at "%s"', $token, $this->prefix($depth)), $this->toString());
            }

            return $node->{$token};
        }
        if (is_array($node)) {
            $index = self::parseIndex($token, $this->toString());
            if ($index === null || !array_key_exists($index, $node)) {
                throw new PointerException(sprintf('Array index "%s" is out of range at "%s"', $token, $this->prefix($depth)), $this->toString());
            }

            return $node[$index];
        }

        throw new PointerException(sprintf('Cannot traverse into a %s at "%s"', get_debug_type($node), $this->prefix($depth)), $this->toString());
    }

    private function prefix(int $depth): string
    {
        $p = self::fromTokens(array_slice($this->tokens, 0, $depth))->toString();

        return $p === '' ? '(root)' : $p;
    }
}
