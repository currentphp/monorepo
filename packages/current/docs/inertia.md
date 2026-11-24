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

`current/current` 0.7 and `inertiajs/inertia-laravel` 3. Inertia is optional for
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
  `Current\Exceptions\ResolutionFailed` when the prop resolves.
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

`current/inertia` 0.6 contains no PHP: it requires `current/current` 0.7, so
`composer update` keeps `Current\Inertia\CurrentProps` working with no code
change. It also keeps the 0.5 type declarations at
`vendor/current/inertia/resources/types/current.d.ts`, so an existing
`tsconfig` alias still compiles. To finish moving:

1. `composer remove current/inertia` and require `inertiajs/inertia-laravel`
   directly if your application does not already.
2. `npm install @currentphp/client`, remove the `@current/inertia` alias, and
   import from `@currentphp/client`.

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
[examples middleware](../../../apps/playground/app/Http/Middleware/HandleInertiaRequests.php)
and [type declaration](../../../apps/playground/resources/js/types/global.d.ts)
show the matching configuration. The examples use a local client alias;
consumer apps install `@currentphp/client` from npm as described above.

The [Projects page](../../../apps/playground/resources/js/pages/projects.tsx)
implements the complete resource feature: heading, subject, tasks, links, rename
form, processing state, confirmation, and field errors. It uses Inertia's
`useForm` for mutation visits. The application handler validates and redirects;
a normal Inertia browser submission must not return a bare JSON success payload.

The [Tasks page](../../../apps/playground/resources/js/pages/tasks.tsx) renders
the list and create/edit forms. The [action component](../../../apps/playground/resources/js/components/current/actions.tsx)
chooses a navigation link for GET or a form visit for mutation methods; it
honors enabled state, confirmation, and pending state. The
[feedback component](../../../apps/playground/resources/js/components/current/feedback.tsx)
renders shared errors/status and moves focus to feedback. The
[layout](../../../apps/playground/resources/js/layouts/playground-layout.tsx)
sets the document title with Inertia's `Head`.

Read these as application implementations, not components supplied by Current.
The declarations stay shared; React markup and form state belong to your app.

**Verify:** select Inertia in [Current Examples](../../../apps/playground/README.md#local-setup),
submit an invalid rename and correct it. Check that field errors clear, feedback
receives focus, the new name appears in navigation and the document title, and
canceling an action sends no mutation. Follow [testing](testing.md) for assertions
and the browser suite. For undefined properties, first check opt-ins and partial
reloads using [troubleshooting](troubleshooting.md).

---

**Next:** [Test the feature](testing.md). **Need a type or helper?** [Client reference](../../client/README.md).
