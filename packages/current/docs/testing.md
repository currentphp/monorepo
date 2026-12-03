# Test the description and its consumers

[Start here](README.md) / Test your integration

**On this page**

- [Goal](#goal)
- [Check declarations first](#check-declarations-first)
- [Exercise the execution boundary](#exercise-the-execution-boundary)
- [Exercise browser transitions](#exercise-browser-transitions)
- [Run the examples checks](#run-the-examples-checks)
- [Tested limits](#tested-limits)


## Goal

Verify declarations, authorization, and the visible result separately. A valid
Current description is necessary, but it cannot prove that a handler enforces a
policy or a form clears an error after correction.

## Check declarations first

In your Laravel application, run:

```sh
php artisan current:check
php artisan current:pages --json
php artisan current:menus --json
```

These inspect registrations. They do not execute every dynamic callback with
every possible subject or user. For exact assertion helpers and command options,
use the [testing](../README.md#testing) and
[inspection reference](../README.md#inspecting-definitions).

After an application request, assert page identity, titles, breadcrumbs, and
menus with `Current\Testing\InteractsWithCurrent`. The examples app's
[TestCase](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/tests/TestCase.php) uses this trait; its
[page tests](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/tests/Feature/Current/PagesTest.php) and
[navigation tests](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/tests/Feature/Current/NavigationTest.php)
show real assertions. Register all declarations before reading them.

## Exercise the execution boundary

Send requests directly, not only through enabled controls. Cover a missing model,
a task belonging to a different project, revoked view access, a denied mutation,
invalid input, and a successful write. The
[rendering tests](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/tests/Feature/Current/RenderingTest.php)
verify hidden-project denial across renderers and validation recovery.

Application authorization is the source of truth. Do not make a test pass by
removing the handler's check because an action already has `can()`.

## Exercise browser transitions

A successful initial screenshot cannot establish correct interactions. Cover
invalid → corrected submissions, cancel → confirm, pending → completed controls,
and mutation → fresh heading/document title. For Livewire, check both component
output and what the browser actually receives; child-only updates do not prove
that the parent shell was refreshed.

The [maintained parity suite](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/tests/browser/parity.spec.ts)
compares desktop/mobile semantic markup and visuals, then exercises real forms,
feedback focus, keyboard order, confirmation, and validation recovery.

## Run the examples checks

From `apps/playground`, after its normal setup:

```sh
npx playwright install chromium
composer check
```

The app gate builds assets and runs browser, PHP, and real-HTTP checks. The
[HTTP runner](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/tests/http/run.py) owns an isolated SQLite
database and loopback server; it never resets your manual-review database.
The tests use a fixed loopback port, so run these gates serially.

For the full monorepo install and gate, follow
[complete integration checks](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/CONTRIBUTING.md#complete-integration-checks).
A missing tool or browser is a setup failure, not a passing or skipped test.

## Tested limits

The example app pins a specific stack and uses SQLite. This does not establish
an application-level database matrix, tenancy, or every Livewire navigation
behavior. Concurrent Octane workers are covered only by the separate, manually
run Octane check described in the repository's contributing guide. Follow the
[Livewire verification boundary](livewire.md#verification-boundary) before making
claims. Core's supported PHP matrix is separate from the example app's runtime.

---

**Next:** [Troubleshoot a failure](troubleshooting.md) or return to [Start here](README.md).
