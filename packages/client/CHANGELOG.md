# Changelog

## Unreleased

No changes yet.

## 0.2.0 - 2026-12-02

For `current/current` 0.8.

### Developer Experience

- Require TypeScript 5.0.2 or later for consumer type checking, and check the
  floor against a packed client artifact in both module-resolution and index
  modes. Development remains on TypeScript 5.9.3.

### Breaking

- Dynamic and template-pattern menu lookups may be `undefined`, even without
  `noUncheckedIndexedAccess`. Check for a menu before using it. Finite named
  menus remain required.

## 0.1.0 - 2026-11-23

### Added

- First release. Types for Current's shared experience data, previously shipped
  as `current/inertia`'s `resources/types/current.d.ts`, with the same names and
  shapes.
- `is(current, ...patterns)`, which matches the current page ID exactly as PHP's
  `Current::is()` does, verified against the PHP implementation on a shared case
  table.
