# Inertia

[Start here](README.md) / Render with Inertia

Share Current's page ID, subject, breadcrumbs, and menus with every Inertia page as
one prop, with TypeScript types for the shared data, so components stop keeping
their own breadcrumb arrays and navigation lists.

The adapter, `Current\Inertia\CurrentProps`, is part of `current/current` from
0.7. Through `current/inertia` 0.5 it was a separate package; see
[Upgrading from current/inertia](#upgrading-from-currentinertia).

**On this page**

- [Requirements](#requirements)
- [Installation](#installation)
- [Sharing the prop](#sharing-the-prop)
- [Independent presentation and action opt-ins](#independent-presentation-and-action-opt-ins)
- [TypeScript types](#typescript-types)
- [Upgrading from current/inertia](#upgrading-from-currentinertia)
- [Development](#development)
- [Complete the Projects feature](#complete-the-projects-feature)


## Requirements

`current/current` 0.8 (the adapter is part of core from 0.7) and
`inertiajs/inertia-laravel` 3. Inertia is optional for
the core: install it only in Inertia applications.

## Installation

```sh
composer require current/current inertiajs/inertia-laravel
npm install @currentphp/client
```

Register pages and menus as the [README](../README.md) describes.

## Sharing the prop

Add one entry to `share()` in your `HandleInertiaRequests` middleware, under
any key you like, naming the menus every page needs:

```php
use Current\Inertia\CurrentProps;

public function share(Request $request): array
{
    return [
        ...parent::share($request),
        'current' => CurrentProps::make()->menus('primary', 'footer'),
    ];
}
```

Every page then receives:

```json
{
    "pageId": "projects.show",
    "subject": { "kind": "project", "id": "42", "label": "Apollo", "url": "https://example.test/projects/42" },
    "breadcrumbs": [
        { "pageId": "projects", "label": "Projects", "url": "https://example.test/projects", "current": false, "icon": null },
        { "pageId": "projects.show", "label": "Apollo", "url": "https://example.test/projects/42", "current": true, "icon": null }
    ],
    "menus": {
        "primary": [
            { "pageId": "projects", "label": "Projects", "url": "https://example.test/projects", "current": false, "active": true, "children": [], "icon": "folder", "kind": "page" }
        ],
        "footer": []
    }
}
```

- `pageId` is null, and `breadcrumbs` empty, on routes without a registered
  page. Menus still render, with no active items.
- `subject` is the current subject from `current/current` (the active page's, or
  the nearest ancestor's that presents one), or null when there is none.
- `menus` holds the menus passed to `menus()`, in that order. With no
  `menus()` call it is an empty object. Unknown menu names raise
  `Current\Exceptions\ResolutionFailed` when the prop resolves. Each `menus()`
  call rejects a blank or duplicate name without adding any names from that call.
  The server preserves that insertion order in JSON text, but JavaScript object
  enumeration can reorder integer-like names. Menu-item arrays keep their order.
- Labels, URLs, and current and active states follow `current/current`'s rules.

The prop resolves when the response renders, after route-model binding, so
labels can use bound models. A partial reload that leaves out its key does not
resolve it at all. To change when it is sent, wrap it in Inertia's own prop
types, for example `Inertia::defer(fn () => CurrentProps::make()->menus('primary'))`.

## Independent presentation and action opt-ins

The default four-field prop is unchanged. Select each additional group explicitly.
"Presentation" means the title and description that the core's Description
primitive provides for a page or subject.

```php
'current' => CurrentProps::make()
    ->menus('primary', 'footer')
    ->pagePresentation()
    ->subjectPresentation()
    ->actions(),
```

- `pagePresentation()` adds top-level `title` and `description`, both nullable.
  On an unregistered route both are null. Page overrides and core fallbacks apply.
- `subjectPresentation()` adds the subject's own `title` (a title-or-label string)
  and nullable `description` inside the existing subject object. It preserves
  `subject: null` when there is no subject. These facts remain independent of
  page overrides and use the nearest presenting subject.
- `actions()` adds the ordered visible subject actions followed by page actions.
  Disabled actions retain `enabled: false` and nullable `reason`; hidden actions
  are absent. No active page produces `actions: []`.

Unselected fields are omitted, and their new readers are not evaluated. Requested
resolution errors propagate rather than becoming empty successful output. A present
null is different from an omitted field. Repeated opt-in calls are idempotent.
Opt-ins select fields and readers, not exclusive callbacks: page presentation
can use subject callbacks even without `subjectPresentation()`, and selecting
both may evaluate them more than once. Keep callbacks free of side effects.

Actions retain core's `{ id, name, label, url, method, icon, destructive, enabled,
reason, confirm, current }` shape, including present nullable icon/reason/confirm
fields and GET, HEAD, POST, PUT, PATCH, and DELETE methods. An action is data for an
application-owned route, not an instruction that the adapter executes. Its details
are visible to the client; do not put secrets in labels, reasons, or confirmation
text. Routes still validate and authorize requests. Rendering and document metadata
remain application-owned.

All selected facts travel under the application's chosen prop key. Standard
Inertia partial reload and deferred-prop wrappers still control whether that prop
resolves. A partial reload omitting it may leave old values on the client;
request the prop when a mutation changes its descriptions or availability.

## TypeScript types

The npm package `@currentphp/client` provides the types for the shared prop, plus
small helpers. Type-only imports add no JavaScript to your bundle.

Type the shared prop, passing your menu names and the exact PHP opt-ins:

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

With no second generic, `Current<'primary' | 'footer'>` retains the default shape.
Selected facts are required (with their meaningful nullable values); unselected
facts cannot be accessed through that declaration. The TypeScript selection must
match PHP configuration; it is not inferred from server code.

The package also exports `Subject`, `Breadcrumb`, `MenuItem`, `MenuItemKind`, `Action`,
`CurrentFeature`, `PagePresentation`, and `SubjectPresentation`. Base `Subject`
stays the four-field identity/link type; opt-in presentation enriches the current
subject only. The declarations are frontend-framework-neutral; the playground
exercises React, not separate Vue or Svelte paths.

## Upgrading from current/inertia

Move directly from the separate adapter to core 0.7; do not rely on the 0.6
adapter shim being downloadable. Then upgrade to 0.8 by following the
**Breaking** section of the [0.8.0 changelog](../CHANGELOG.md#080---2026-12-02). As of 2026-11-29, public archives for
`current/inertia` 0.5 and 0.6 returned 404. Preserve your working installation
and backups until the application has been verified.

1. Back up or otherwise preserve your application manifests, lockfiles, installed
   dependencies, and frontend configuration. Check your Laravel, PHP, Inertia,
   and other package constraints for compatibility with core 0.7 and Inertia 3.
2. From the application's Composer root, change both the adapter and core
   constraints, and require Inertia directly:

   ```sh
   composer remove current/inertia --no-update
   composer require 'current/current:^0.7' 'inertiajs/inertia-laravel:^3.0' --with-all-dependencies
   ```

   The first command changes the manifest without updating the lockfile or
   installed packages. If the second fails, do not treat the application as
   upgraded: reconcile the constraints or restore the preserved files and
   dependencies before retrying. Reinstalling the old adapter from the public
   registry may fail while its archives remain unavailable.
3. Keep the PHP import `Current\Inertia\CurrentProps`; it is supplied by core.
   Install `@currentphp/client` 0.1, replace imports from `@current/inertia`
   with `@currentphp/client`, and remove any TypeScript alias pointing into
   `vendor/current/inertia/resources/types`. Update the npm lockfile.
4. Run the application's PHP and frontend checks and exercise its Inertia
   responses, routes, and authorization. Resolve incompatibilities in its own
   constraints or application code rather than assuming this migration rewrites
   them.

This sequence was tested in one isolated 0.5-adapter consumer using a local
adapter tag because the public archive was unavailable. The upgrade loaded the
core class and one migrated TypeScript example compiled; it did not verify every
application constraint or a complete application migration. A separate
constraint-blocked upgrade was recovered by restoring the saved Composer
manifest, lockfile, and installed `vendor` directory; application behavior
after recovery was not tested.

## Development

From the monorepo, `composer test:types` creates fixtures from real PHP
serialization in the core's Inertia tests, then compiles every opt-in
combination against the declarations with strict checking, positive cases,
and expected negative cases. See `CONTRIBUTING.md` and `docs/monorepo.md`.

## Complete the Projects feature

Follow the shared declarations in [tutorial chapters 2–5](tutorial.md#2-describe-a-place),
then use this guide's install, sharing, and client-type instructions. No Blade
implementation is required. Your Inertia app must already have its root template,
client entry point, middleware, and page resolver configured.

For headings, subject presentation, and action controls, enable all three opt-ins
in the shared prop and select the same features in the client type. The
[examples middleware](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/app/Http/Middleware/HandleInertiaRequests.php)
and [type declaration](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/js/types/global.d.ts)
show the matching configuration. The examples use a local client alias;
consumer apps install `@currentphp/client` from npm as described above.

The [Projects page](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/js/pages/projects.tsx)
implements the complete resource feature: heading, subject, tasks, links, rename
form, processing state, confirmation, and field errors. It uses Inertia's
`useForm` for mutation visits. The application handler validates and redirects;
a normal Inertia browser submission must not return a bare JSON success payload.

The [Tasks page](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/js/pages/tasks.tsx) renders
the list and create/edit forms. The [action component](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/js/components/current/actions.tsx)
chooses a navigation link for GET or a form visit for mutation methods; it
honors enabled state, confirmation, and pending state. The
[feedback component](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/js/components/current/feedback.tsx)
renders shared errors/status and moves focus to feedback. The
[layout](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/js/layouts/playground-layout.tsx)
sets the document title with Inertia's `Head`.

Read these as application implementations, not components supplied by Current.
The declarations stay shared; React markup and form state belong to your app.

**Verify:** select Inertia in [Current Examples](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/README.md#local-setup),
submit an invalid rename and correct it. Check that field errors clear, feedback
receives focus, the new name appears in navigation and the document title, and
canceling an action sends no mutation. Follow [testing](testing.md) for assertions
and the browser suite. For undefined properties, first check opt-ins and partial
reloads using [troubleshooting](troubleshooting.md).

---

**Next:** [Test the feature](testing.md). **Need a type or helper?** [Client reference](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/packages/client/README.md).
