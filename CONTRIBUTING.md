# Contributing to Current

**Current is not accepting pull requests yet.** The public API is still being
finalized during the 0.x releases, so pull requests are limited to
maintainers for now. Feedback is welcome: please open an issue on this
repository with questions, bug reports, or how you would use the packages.
This section will change when contributions open.

Current is developed in this monorepo. Each package in `packages/` is published
through a read-only split repository, which closes pull requests automatically;
open issues here instead.

## Development

Requires PHP 8.3+ and Composer 2. From the repository root:

```sh
composer install
composer check            # every package
composer check current       # one package
composer format [package] # apply Pint formatting
composer format:check     # verify formatting only
composer analyse          # PHPStan only
composer test             # Pest only
composer audit            # known-vulnerability advisories (network)
```

`composer check` validates the manifests and shared dependency constraints, then
runs Pint, PHPStan at maximum level, and Pest in each package. CI runs the same
checks on PHP 8.3, 8.4, and 8.5 with lowest and stable dependency resolutions.
See [docs/monorepo.md](docs/monorepo.md) for the layout and release process.

## Complete integration checks

For the full local gate, install each owner's development dependencies explicitly:

```sh
composer install
npm ci --prefix packages/client
composer install --working-dir=apps/playground
npm ci --prefix apps/playground
npm exec --prefix apps/playground -- playwright install chromium
composer check:all
```

Requires the playground's PHP/Node toolchain and Python 3 with PHP SQLite for the
playground HTTP checks. Existing `composer check [package]` remains PHP-only. Individual
extra tasks are `composer test:types` and `composer check:playground`. Missing dependencies produce an actionable failure;
checks do not install or update them.

The app gate builds current assets before browser comparisons; it requires the
explicit Chromium install above. `npm run test:parity` in the app compares semantic
DOM, screenshots, and interaction states across the three UI renderers.

The complete gate covers compiler assertions for all Inertia opt-ins, real
Blade/Livewire HTTP scenarios, and playground adoption alongside PHP checks.
The playground owns the one application dependency lock and runs its HTTP checks
through `composer check` (or `composer test:http` alone). Its existing CI runs on
PHP 8.5; the separate PHP 8.3–8.5 package matrix is retained. Livewire is only an
application dependency. Browser event wiring and `wire:navigate` are not claimed.

### Octane lifecycle check

The separate Octane check uses a disposable playground copy, not the normal app
database or dependencies. Preparation requires Git, PHP 8.5, Composer, Python 3,
SQLite, network access, and an initially empty directory:

```sh
fixture="$(mktemp -d)"
python3 apps/playground/tests/http/octane.py prepare "$fixture"
python3 apps/playground/tests/http/octane.py check "$fixture"
python3 apps/playground/tests/http/octane.py check "$fixture" --workers 4
python3 apps/playground/tests/http/octane.py check "$fixture" --server frankenphp --workers 4
```

Preparation copies tracked playground and core files from the working tree,
installs Octane, RoadRunner and FrankenPHP only in that copy, and downloads the
server binaries. It also adds a test-only middleware to the copy: it names the
worker on each response and, with the copy's random token, replaces the
playground's demo user for one request. Untracked files are not copied.
Re-prepare a new directory after source changes; the check itself does not
install dependencies. Remove the disposable fixture when finished.

With one worker (the default), the check sends sequential requests to the same
worker. With `--workers` above one, it also takes a sequential baseline for each
of 24 page and user cases (pages, subjects, tasks, and explicit `forPage()`
readers, with three users), then sends `--requests` (default 400) of them in a
shuffled order, `--concurrency` (default 16) at a time. Every response must
equal its baseline, several workers must serve them, and requests must overlap.
`--server` selects `roadrunner` (default) or `frankenphp`.

This is a separate, manually invoked check, not a CI gate. It does not cover
Swoole, other process managers, queue backends, real concurrent writes, or every
application configuration. FrankenPHP runs the PHP version embedded in its
binary, which may differ from the CLI's.

## Design guidelines

1. **Describe, don't execute.** Current records identities, relationships,
   labels, and availability. Routes, controllers, jobs, authorization, and
   rendering stay with the application.
2. **Framework at the edges, plain PHP in the model.** Current targets Laravel
   only, but builders, definitions, and registries make no Laravel calls;
   Laravel-specific code lives in readers, the request context, and service
   providers. This keeps the model easy to test; it is not a portability
   promise.
3. **Fluent builders for declarations, immutable definitions after
   registration, side-effect-free readers.** Builder state is private; one
   name per concept across builders, definitions, and output.
4. **SOLID, applied pragmatically.** One responsibility per class: builders
   declare, registries store and validate, readers resolve. Depend on an
   abstraction only when a second implementation or a test seam exists.
5. **DRY for knowledge, not for shape.** Each rule has one source of truth.
   Similar-looking code is merged when a third case appears, not before.
6. **No speculative extension points.** No plugin systems, generic metadata
   bags, or events without a concrete consumer.
7. **Fail early and clearly.** Validate at registration; throw
   `InvalidDefinition` or `ResolutionFailed`; name the page, menu, or entry in
   every message.
8. **Every public addition is deliberate.** Each public class or method is
   documented, tested, and either supported or marked `@internal`.

## Public API

What the maintainers support, and what a release may change:

- **Supported:** every public class, method, property, and enum case in a
  package's `src/` that is not marked `@internal`, and the JSON shapes of output
  objects such as `Breadcrumb` and `MenuItem`. The core's
  `tests/Unit/PublicApiTest.php` lists the supported symbols, so any change to
  the list is deliberate and reviewed.
- **Commands:** documented command names, options, exit behavior, and JSON
  output are supported interfaces even when their PHP command classes are
  internal. Human formatting may evolve while preserving its documented meaning.
- **Internal:** anything marked `@internal`, such as constructors of objects
  the package creates, registry methods only readers use, and builder hooks.
  It may change in any release. PHPStan's `internalTag` feature toggle reports
  calls to it from outside the `Current` namespace.
- **While on 0.x:** a minor release (for example 0.1 to 0.2) may change or
  remove supported API; a patch release does not. Every such change is listed
  under **Breaking** in the package's CHANGELOG. From 1.0, Semantic Versioning
  applies.
- **Checks:** the API list and architecture tests run in `composer check`. The
  [backward-compatibility workflow](.github/workflows/backward-compatibility.yml)
  reports changes since the latest tag on each pull request, without blocking
  it while on 0.x.

### Contract guards

`composer check` also compares the supported PHP surface with the reviewed
contract in `packages/current/tests/Fixtures/Contracts/php-api.json`. It records
class boundaries, parameter names/order/types/defaults, references, modifiers,
return types, public property types and enum cases. New symbols still need the
supported-symbol list updated deliberately. Changes to an existing signature
require review even when they might be compatible; the snapshot does not infer
variance or consumer usage.

Wire checks have separate purposes. `DeclaredTypes` checks exact same-version
declaration drift. The frozen `wire.json` consumer contract preserves JSON objects
versus arrays, including empty and numeric-keyed menu records, and accepts unknown
object fields while requiring known values to retain their types. Known unselected
opt-ins remain absent. New enum cases and finite wire/type union values are
breaking for exhaustive consumers after 1.0. CLI fixtures also check exact known
schemas, list ordering, callback non-execution, and real stdout/stderr streams.

Keep approved snapshots independent of current source declarations. Do not
regenerate them merely to pass a failing check: review each change, its consumer
impact and upgrade instructions first. Intentional 0.x incompatibilities need a
reviewed exception and Breaking changelog entry; after 1.0 they need a major
release. The tests include incompatible mutations and supported extensions to
check that these guards distinguish their intended cases. They complement
behavioral regressions and do not prove every PHPDoc or deployment guarantee.

`composer test:types` includes the client minimum-compiler check. It builds and
packs a temporary client artifact, installs it into an isolated consumer without
network or scripts, and compiles the existing positive/negative type cases using
TypeScript 5.0.2 in Bundler/NodeNext resolution with both index-check settings.
The development compiler remains 5.9.3. These local/CI tests do not establish
published-package pairing or change GitHub required checks or branch protection.

## Pull requests

These rules apply to maintainers now, and to everyone once contributions open.

- Keep each pull request to one change, with tests for behavior changes.
- Keep formatting separate from behavior changes.
- Update the affected package's README and the Unreleased section of its
  CHANGELOG when public behavior changes.
- Use commit subjects of the form `type: short description`, for example
  `fix: keep ancestors active for excluded pages`.

## Security

Please do not report security vulnerabilities in public issues. Use GitHub's
private vulnerability reporting on this repository instead.

## License

Contributions are released under the [MIT License](LICENSE).
