# Changelog

## [1.0.0] - 2026-11-27

### Added
- RFC 6901 JSON Pointer (`Pointer`): parsing, escaping, resolving, strict array indexes.
- RFC 6902 JSON Patch (`JsonPatch`, `Patch`, `Operation`): all six operations, applied atomically.
- JSON Patch generation (`JsonPatch::diff()`).
- RFC 7396 JSON Merge Patch (`MergePatch::apply()`, `MergePatch::diff()`).
- Typed exceptions that include the index of the failing operation.
- The official json-patch-tests suite as fixtures, plus the RFC 7396 Appendix A examples.
