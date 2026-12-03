# Learn Current with Projects and Tasks

[Start here](README.md) / Learn Current

Build an understanding of a resource workspace: list projects, view a project,
edit its name, and navigate its tasks. Each chapter introduces one part of the
shared description. The examples app already contains the finished feature;
use it as a runnable starting point and make the small changes suggested below.
This is not a fresh Laravel scaffold or a second application to maintain.

**On this page**

- [1. Install and run the working feature](#1-install-and-run-the-working-feature)
- [2. Describe a place](#2-describe-a-place)
- [3. Build hierarchy and resource presentation](#3-build-hierarchy-and-resource-presentation)
- [4. Read breadcrumbs and menus](#4-read-breadcrumbs-and-menus)
- [5. Describe actions; enforce them in the application](#5-describe-actions-enforce-them-in-the-application)
- [6. Complete your renderer path](#6-complete-your-renderer-path)
- [7. Verify the whole feature](#7-verify-the-whole-feature)


## 1. Install and run the working feature

**Goal:** see the result before changing declarations.

For an existing Laravel 13 application, the package installation is:

```sh
composer require current/current:^0.8
```

For this tutorial, clone the monorepo instead and run the included application:

```sh
git clone https://github.com/currentphp/monorepo.git
cd monorepo/apps/playground
composer setup
composer dev
```

Use the toolchain and setup details in the [examples README](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/README.md#local-setup).
Setup is for a fresh local checkout; do not point it at a shared or production
database. The examples use local path dependencies, so they demonstrate the
checked-out source, not a second install of the published package.

Open `http://localhost:8000/projects?view=blade`, then a project's edit page.
Switch between Blade, Inertia, and Livewire. You do not need an account. The
synthetic demo actor is application scaffolding, not Current authentication.

**Explanation:** the same page identity and resource label feed three renderers.
Without Current, these screens would each need their own heading, breadcrumb
array, menu state, and action metadata. Current centralizes those facts; it
does not supply their markup.

**Verify:** rename Apollo and switch renderers. The new name persists. Tasks
are deliberately read-only fixtures: create/update/archive forms demonstrate
validation, policies, and feedback but do not save task changes.

## 2. Describe a place

**Goal:** associate a stable page ID with the application's project-list route.

Open [ExperienceServiceProvider](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/app/Providers/ExperienceServiceProvider.php).
The snippets here are excerpts, not replacement files. Do not register a second
copy of an existing declaration.

```php
Page::make('projects')->route('projects.index')->label('Projects')
```

`Page` is `Current\Pages\Page`. The provider registers its builders through
`PageRegistry` during boot. The [application route](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/routes/web.php)
already exists; Current does not create it. The ID `projects` identifies the
place, while `projects.index` is the route name Laravel dispatches.

Try adding `->title('Your projects')` to this declaration. The title changes
the page heading while the label remains suitable for navigation.

**Verify:** reload `/projects?view=blade`; its heading and document title should
use the new title. Revert the exercise before running the unchanged test suite.
See [pages reference](../README.md#pages) for registration and title fallbacks.

## 3. Build hierarchy and resource presentation

**Goal:** let detail and edit pages describe the same resource without copying
its name into each view.

In the same provider, the project subject includes these excerpts:

```php
Subject::make('project')->for(ProjectExample::class)
    ->label(fn (ProjectExample $project): string => $project->name)
```

The complete declaration supplies a title, description, and canonical detail
page. `Subject` comes from `Current\Subjects`; `ProjectExample` is the app model.
The registered detail page presents that subject:

```php
Page::make('projects.show')->route('projects.show')->presents('project')
```

Its edit child has its own “Edit …” heading and inherits the project subject.
The route binder supplies a real object under `project`; Current does not query
it. The provider's `children()` calls establish ancestry explicitly.

**Explanation:** a page is a place; the subject is what you are looking at.
The project remains Apollo even when the selected page is its edit page.
Task detail pages present a task instead; task-list pages inherit their project.

**Verify:** visit `/projects/42/edit?view=blade` and `/projects/42/tasks/1?view=blade`.
The first describes project 42, the second task 1. A task under the wrong project
must return 404. Follow the binder in the provider to see where ownership is
checked. See [subjects](../README.md#subjects) for canonical links and bindings.

## 4. Read breadcrumbs and menus

**Goal:** make navigation follow the description rather than separate arrays.

The provider derives primary navigation and excludes resource-specific branches:

```php
$menus->derive('primary', 'examples', 'projects', 'onboarding')->except('projects.show')
```

This is a partial fluent declaration; the actual provider also excludes the
onboarding steps. A global menu cannot construct every project's URL without
choosing a project. Excluding the branch avoids resolving unavailable bindings.
The project still contributes to breadcrumbs and makes Projects active.

In Blade, iterate the reader's data:

```blade
<nav aria-label="Breadcrumbs">
    @foreach ($experience->breadcrumbs() as $crumb)
        @if ($crumb->url !== null)
            <a href="{{ $crumb->url }}" @if ($crumb->current) aria-current="page" @endif>{{ $crumb->label }}</a>
        @else
            <span>{{ $crumb->label }}</span>
        @endif
    @endforeach
</nav>
```

The controller supplies `$experience` after binding. The
[Blade guide](blade.md) shows the complete rendering pattern; the app's
[menu partial](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/views/experience/menu.blade.php)
handles nested entries. Keep labels escaped with `{{ }}`.

**Verify:** on the edit page, the breadcrumb includes the project and Edit;
Projects stays active in primary navigation. Renaming the project changes its
breadcrumb label. Hiding a menu item must not replace a route's policy check.

## 5. Describe actions; enforce them in the application

**Goal:** show availability and explain denial without treating a button as security.

The provider's project rename action targets `projects.rename` with POST and
uses the `rename` policy ability. Task actions similarly describe edit and
archive; task 2 is protected from archive.

Read the concrete implementation in
[ProjectExamplePolicy](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/app/Policies/ProjectExamplePolicy.php),
[TaskExamplePolicy](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/app/Policies/TaskExamplePolicy.php),
and [ProjectController::rename](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/app/Http/Controllers/ProjectController.php).
The project controller authorizes again, validates `name`, saves, and redirects
browser requests with a status message. JSON requests get a JSON response.

**Explanation:** Current's `confirm` is text for the application's confirmation
interaction. The app must actually display the dialog and honor cancellation.
Disabled reasons help the user understand an unavailable action, but direct
requests must still be denied. All project-specific routes also check view access.

**Verify:** try archiving the protected task and cancel an allowed archive dialog.
A canceled operation sends no mutation; an unauthorized request is denied even
without a UI. Task feedback explicitly says that fixture changes were not saved.
See [actions reference](../README.md#actions) for exact availability rules.

For a task-list row, the example combines a canonical subject link with that
task's available actions. Given the already loaded `$project`, its
[TaskPresentation](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/app/TaskPresentation.php) uses:

```php
use App\TaskExample;
use Current\Actions\Actions;
use Current\Subjects\Subjects;

$rows = array_map(fn (TaskExample $task): array => [
    'subject' => app(Subjects::class)->of($task),
    'actions' => app(Actions::class)->for($task),
], TaskExample::forProject($project));
```

The app renders the subject's URL and each action's label, method, and state;
its routes still execute and authorize requests. Subject and action URL mappings
can run once per resolved value. Here each calls `TaskExample::project()`,
which queries for the project, so a list can issue repeated queries. In your
application, consider using available route IDs or appropriately loaded
relationships. Current does not batch or cache those callbacks.

## 6. Complete your renderer path

**Goal:** connect description, forms, and errors using your application's transport.

| Renderer | Read and implement | Executable source |
| --- | --- | --- |
| Blade | [Blade](blade.md): pass the reader, render escaped data, submit native forms, display errors/status | [Project views](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/views/experience/panel.blade.php) |
| Inertia | [Inertia](inertia.md): share opt-ins, type the prop, render components, use form visits | [Projects page](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/js/pages/projects.tsx) |
| Livewire | [Livewire](livewire.md): lock identity, reload/authorize, use an explicit reader, validate and refresh | [ProjectPage](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/app/Livewire/ProjectPage.php) |

You can implement any path without building the other two views. All three use
the declarations from chapters 2–5. The examples' `?view=` switch is an
application feature, not an API Current installs in your application.

**Verify:** submit whitespace as the project name, then correct it. Errors must
appear and then clear, feedback must receive focus, and the heading and browser
title must reflect the saved name. Compare the same route in all three UIs.

## 7. Verify the whole feature

**Goal:** protect both the description and what the application does with it.

From `apps/playground`, inspect the declarations:

```sh
php artisan current:check
php artisan current:pages --json
php artisan current:menus --json
```

Run the feature tests and follow the
[testing guide](testing.md) for browser prerequisites and the complete gate:

```sh
php artisan test --filter=Current
```

**Explanation:** valid declarations do not prove policy enforcement or browser
behavior. Test those separately. The existing suite verifies bindings, shared
state, disabled actions, denied requests, validation recovery, document titles,
and renderer parity. Tests use isolated databases, not your manual demo data.

**Verify:** all checks should pass after reverting tutorial experiments. Then
read [the experience model](concepts.md) for design tradeoffs, use
[troubleshooting](troubleshooting.md) for failures, or explore the optional
[onboarding example](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/README.md#curated-examples).

---

**Choose your next step:** [Blade](blade.md) · [Inertia](inertia.md) · [Livewire](livewire.md) · [API reference](../README.md)
