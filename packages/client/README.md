# @currentphp/client

TypeScript types and small helpers for the experience data that
[Current](https://github.com/currentphp/monorepo) shares with your frontend:
the Inertia prop from `Current\Inertia\CurrentProps`, or the same data as JSON.

```sh
npm install @currentphp/client
```

ES modules only, with no dependencies and no side effects. Type-only imports
add no JavaScript to your bundle.

Consumer type checking requires **TypeScript 5.0.2 or later**.

New to Current? [Start here](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/packages/current/docs/README.md). For PHP setup and prop
sharing, use the [Inertia guide](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/packages/current/docs/inertia.md).

**On this page:** [Types](#types) · [is()](#is) · [Compatibility](#compatibility) · [Development](#development)

## Types

Type the shared Inertia prop with your menu names and the PHP opt-ins you
selected:

```ts
import type { Current } from '@currentphp/client';

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            current: Current<'primary' | 'footer', 'pagePresentation' | 'subjectPresentation' | 'actions'>;
        };
    }
}
```

The package also exports `Subject`, `Breadcrumb`, `MenuItem`, `MenuItemKind`,
`Action`, `CurrentFeature`, `PagePresentation`, `SubjectPresentation`, and
`HasPageId`. See the [Inertia guide](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/packages/current/docs/inertia.md)
for what each opt-in adds.

### Dynamic menu names

The undefined-aware lookup behavior below is unreleased. The client 0.1.0
source tag retains the earlier broad `Record` type; check dynamic lookups at
runtime there too.

```ts
import type { Current } from '@currentphp/client';

declare const current: Current;
declare const name: string;

if (Object.prototype.hasOwnProperty.call(current.menus, name)) {
    const menu = current.menus[name];
    if (menu) {
        // menu: MenuItem[]
    }
}
```

Unparameterized, broad, and template-pattern names can be absent, regardless of
`noUncheckedIndexedAccess`. Finite names such as
`Current<'primary' | 'footer'>` remain required properties; a mixed union keeps
its finite names required and its pattern optional. TypeScript may subsume a
literal into an overlapping pattern or `string`, so use a separate finite union
when those names must be required.
Before dynamic lookup, use an own-property check: JavaScript objects may inherit
properties, and the server can omit or change configured menu names.
Code that previously assumed a dynamic lookup was always present must now
check for `undefined`.

## is()

`is(current, ...patterns)` tells you whether the current page matches any
pattern, exactly as PHP's `Current::is()` decides:

```ts
import { is } from '@currentphp/client';

is(current, 'projects.*'); // projects.show, projects.tasks.show, ...
is(current, 'projects.edit', 'projects.create');
```

`*` matches any characters, dots included. Matching is anchored at both ends and
case-sensitive. No page, or no patterns, never matches. It accepts anything with
a `pageId`, such as the Inertia prop or the JSON output.

## Compatibility

The client versions independently of the PHP packages. Use the client version
listed for your `current/current` minor version.

| Client | `current/current` |
| --- | --- |
| 0.1 | 0.7 |

While Current is on 0.x, minor releases may change the public API.

## Development

From the monorepo, `composer test:types` writes the type cases and the `is()`
parity table from the PHP tests, then runs this package's tests:
`tsc` compiles every type case, and Node's test runner compares `is()` with PHP
on every parity case and checks the compatibility table. `npm run build` writes
`dist/`. See the monorepo's `CONTRIBUTING.md` and `docs/monorepo.md`.

`npm test` also runs `npm run test:minimum`: the client is built with development
TypeScript 5.9.3, packed into a disposable consumer, and its type cases are checked
with the pinned 5.0.2 compiler in Bundler and NodeNext modes, with and without
`noUncheckedIndexedAccess`. Both compilers are development dependencies installed
by `npm ci`. Use the package scripts, which select each compiler explicitly;
both compiler packages expose the same `tsc` binary name. The check uses only
temporary files and an offline local package
install. It does not install a published registry release or prove PHP/client
version pairings beyond the tested artifact.

See [the changelog](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/packages/client/CHANGELOG.md) for changes.
