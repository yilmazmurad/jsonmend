English | [Türkçe](README.tr.md)

# jsonmend

[![CI](https://github.com/yilmazmurad/jsonmend/actions/workflows/ci.yml/badge.svg)](https://github.com/yilmazmurad/jsonmend/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/php-8.3%20%7C%208.4-777bb4)
![License](https://img.shields.io/badge/license-MIT-green)

A small PHP 8.3+ library with no runtime dependencies that implements:

- **RFC 6901 JSON Pointer**: parse, escape (`~0` / `~1`), resolve and check pointers
- **RFC 6902 JSON Patch**: `add`, `remove`, `replace`, `move`, `copy`, `test`. Patches are applied **atomically**: you get the whole result or an exception, never a half-applied document.
- **JSON Patch diff**: builds an RFC 6902 patch that turns document A into document B
- **RFC 7396 JSON Merge Patch**: `apply` plus a `diff` that generates a merge patch

It passes all non-disabled cases of the official [json-patch-tests](https://github.com/json-patch/json-patch-tests) suite.

## Features

- **Keeps `{}` and `[]` apart.** JSON objects are `\stdClass` and JSON arrays are PHP lists, which is exactly what `json_decode($json, false)` returns. An empty object never turns into an empty array.
- **Strict array indexes.** `0`, `1`, `10` are valid indexes. `01`, `1e0`, `-1` and `+1` are rejected. `-` means "after the last element" (only `add` accepts it).
- **Numeric-looking object keys** (`"0"`, `"01"`, `"-"`, `""`) work like any other key.
- **Typed exceptions** report the zero-based index of the failing operation.
- **Immutable.** Input documents and patches are never modified, and results are deep copies.
- JSON equality for `test`: `1 == 1.0`, member order in objects is ignored, and arrays compare in order.
- Convenience: associative PHP arrays are accepted as input and converted to objects.

## Installation

Requires PHP **8.3 or newer**. There are no runtime dependencies (`ext-json` is part of PHP core).

The package is **not published on Packagist yet**, so add the GitHub repository as a VCS repository:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/yilmazmurad/jsonmend" }
    ],
    "require": {
        "yilmazmurad/jsonmend": "^1.0"
    }
}
```

```bash
composer update yilmazmurad/jsonmend
```

If the package is published on Packagist later, `composer require yilmazmurad/jsonmend` alone will be enough.

## Usage

### JSON Patch (RFC 6902)

```php
use Yilmazmurad\JsonMend\Json;
use Yilmazmurad\JsonMend\JsonPatch;

$doc = Json::decode('{"name":"jsonmend","tags":["php"],"meta":{}}');

$new = JsonPatch::apply($doc, '[
  {"op":"add",     "path":"/tags/-", "value":"json"},
  {"op":"replace", "path":"/name",   "value":"JsonMend"},
  {"op":"test",    "path":"/meta",   "value":{}}
]');

echo Json::encode($new);
// {"name":"JsonMend","tags":["php","json"],"meta":{}}

// JSON text in, JSON text out:
echo JsonPatch::applyJson('{"a":1}', '[{"op":"move","from":"/a","path":"/b"}]'); // {"b":1}
```

A patch can be JSON text, a decoded list of `\stdClass` / associative arrays, or a `Patch` object.
Parse a patch once with `Patch::from()` and you can apply it many times:

```php
use Yilmazmurad\JsonMend\Operation;
use Yilmazmurad\JsonMend\Patch;

$patch = Patch::fromOperations([
    Operation::test('/version', 1),
    Operation::replace('/version', 2),
    Operation::add('/items/-', ['id' => 3]),   // associative array => JSON object
    Operation::copy('/items/0', '/first'),
    Operation::move('/old', '/new'),
    Operation::remove('/tmp'),
]);

$patch->apply($docA);
$patch->apply($docB);
echo $patch->toJson();             // serializes back to RFC 6902 JSON
```

### Diff: generating a JSON Patch

```php
$patch = JsonPatch::diff($doc, $new);
echo $patch->toJson();
// [{"op":"replace","path":"/name","value":"JsonMend"},{"op":"add","path":"/tags/-","value":"json"}]

// Guaranteed: Json::equals(JsonPatch::apply($doc, $patch), $new) === true
```

### JSON Merge Patch (RFC 7396)

```php
use Yilmazmurad\JsonMend\MergePatch;

echo MergePatch::applyJson(
    '{"title":"Hello","author":{"name":"A","email":"a@x"}}',
    '{"title":"Hi","author":{"email":null}}',
);
// {"title":"Hi","author":{"name":"A"}}

$mp = MergePatch::diff(Json::decode('{"a":1,"b":{"c":2}}'), Json::decode('{"b":{"c":3},"d":[]}'));
echo Json::encode($mp); // {"a":null,"b":{"c":3},"d":[]}
```

### JSON Pointer (RFC 6901)

```php
use Yilmazmurad\JsonMend\Pointer;

$p = Pointer::parse('/a~1b/0');            // tokens: ["a/b", "0"]
$p->get(Json::decode('{"a/b":["x"]}'));    // "x"
$p->has($doc);                              // bool, null values count as existing
(string) Pointer::fromTokens(['m~n', '']);  // "/m~0n/"
Pointer::escape('a/b');                     // "a~1b"
```

## API overview

| Class | Main methods |
|---|---|
| `JsonPatch` | `apply(mixed $doc, Patch\|string\|iterable $patch): mixed`, `applyJson(string, string, bool $pretty = false): string`, `diff(mixed $a, mixed $b): Patch` |
| `Patch` | `from(mixed)`, `fromOperations(iterable)`, `apply(mixed)`, `operations()`, `toArray()`, `toJson()`, `concat()`, `count()`, iterable, `JsonSerializable` |
| `Operation` | `add()`, `remove()`, `replace()`, `move()`, `copy()`, `test()`, `fromJson()`, `toObject()`, public `type`, `path`, `from`, `value()` |
| `MergePatch` | `apply(mixed $target, mixed $patch): mixed`, `applyJson()`, `diff(mixed $source, mixed $target): mixed` |
| `Pointer` | `parse()`, `fromTokens()`, `root()`, `get()`, `has()`, `tokens()`, `append()`, `parent()`, `last()`, `isProperPrefixOf()`, `escape()`, `unescape()`, `parseIndex()` |
| `Json` | `decode()`, `encode()`, `equals()`, `import()` (deep copy + normalize), `toArray()` (lossy), `isObject()`, `isArray()` |

### Value model

| JSON | PHP |
|---|---|
| object | `\stdClass` |
| array | `list<mixed>` |
| string / number / bool / null | `string` / `int\|float` / `bool` / `null` |

When you pass plain PHP arrays, any array that is not a list becomes an object. An **empty PHP array is
always treated as a JSON array**. If you need `{}`, use `new \stdClass()` or decode the JSON with `Json::decode()`.

## Error handling

Every exception extends `Yilmazmurad\JsonMend\Exception\JsonMendException` (a `RuntimeException`).
When the error is tied to an operation, `getOperationIndex()` returns its zero-based index and the
message starts with `Operation #N:`.

| Exception | When |
|---|---|
| `InvalidPatchException` | The patch is not a list, an operation is not an object, `op` is unknown, `path`/`from`/`value` is missing or has the wrong type, a pointer is malformed, or a `move` targets a child of its own `from` |
| `PointerException` | A location is missing, an index is out of range or invalid (`01`, `1e0`, `-` where it isn't allowed), or the pointer tries to go inside a scalar. `getPointer()` returns the pointer |
| `PatchTestFailedException` | A `test` operation did not match. `getPath()`, `getExpected()`, `getActual()` |
| `InvalidDocumentException` | The input cannot be represented as JSON (resources, non-`stdClass` objects, NAN/INF, invalid JSON text), or `MergePatch::diff()` would have to set a member to `null` (RFC 7396 cannot express that) |

```php
use Yilmazmurad\JsonMend\Exception\JsonMendException;
use Yilmazmurad\JsonMend\Exception\PatchTestFailedException;

try {
    $result = JsonPatch::apply($doc, $patch);
} catch (PatchTestFailedException $e) {
    // precondition failed, e.g. optimistic concurrency check
} catch (JsonMendException $e) {
    error_log($e->getMessage()); // "Operation #0: array index 5 is out of bounds (size 1) at "/tags/5""
}
```

## Notes on diff

- `JsonPatch::diff()` compares objects member by member. For arrays it skips the common prefix and
  suffix, compares the remaining elements position by position, and adds `add`/`remove` operations
  for the length difference. The result always round-trips (`apply(diff(a, b), a) == b`). It is not
  always the smallest possible patch: it never emits `move`/`copy`, and it does not run a full LCS.
- `MergePatch::diff()` throws `InvalidDocumentException` when the target sets an object member to
  `null`, because in RFC 7396 `null` means "remove".
- Removing the document root (`{"op":"remove","path":""}`) is rejected.

## Testing

```bash
composer install
composer test        # PHPUnit: unit tests + the official json-patch-tests suite
composer analyse     # PHPStan, level max
composer check       # both
```

The suite includes:

- unit tests for pointers, patches, merge patches, diff and the value model
- the official [json-patch-tests](https://github.com/json-patch/json-patch-tests) (`tests.json` + `spec_tests.json`), copied unmodified into `tests/fixtures/json-patch-tests` (Apache-2.0, see the README in that folder). Disabled cases are skipped
- all RFC 7396 Appendix A examples
- round-trip property tests for `diff()` on fixed and randomly generated documents

CI runs on PHP 8.3 and 8.4.

## License

[MIT](LICENSE) © 2026 Murat Yılmaz. The vendored test fixtures are © The Authors of json-patch-tests, Apache-2.0.
