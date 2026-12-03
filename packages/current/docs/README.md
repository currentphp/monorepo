# Start here

Current gives your Laravel interface one description of its pages, resources,
navigation, and available actions. Your application still owns routes, policies,
validation, writes, and rendering.

These guides target **current/current 0.8** and **@currentphp/client 0.2**, on
Laravel 13. You should already be comfortable defining a Laravel route and
rendering a view. You do not need previous Current knowledge. The
[requirements and support policy](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/docs/decisions.md#supported-versions)
own the supported versions; unreleased behavior must be labeled separately.

## Choose your path

| What you need | Start with |
| --- | --- |
| Learn Current by building a feature | [Projects and Tasks tutorial](tutorial.md) |
| Understand what belongs in Current | [The experience model](concepts.md) |
| Render with Blade | [Blade guide](blade.md) |
| Integrate an Inertia application | [Inertia guide](inertia.md) |
| Keep Livewire context correct | [Livewire guide](livewire.md) |
| Diagnose missing pages, bindings, or actions | [Troubleshooting](troubleshooting.md) |
| Verify declarations and application behavior | [Testing your integration](testing.md) |
| Upgrade from the separate adapter | [Inertia upgrade instructions](inertia.md#upgrading-from-currentinertia) |
| Remove Current from an application | [Removal checklist](../README.md#removing-current) |
| Look up exact options and return shapes | [Core API reference](../README.md) |
| Look up TypeScript types and is() | [Client reference](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/packages/client/README.md) |

## Your first visit

1. Run the app in [tutorial chapter 1](tutorial.md#1-install-and-run-the-working-feature).
2. Follow chapters 2–5 to understand the shared declarations.
3. Choose **one** renderer: [Blade](blade.md), [Inertia](inertia.md), or [Livewire](livewire.md).
4. Finish with [testing](testing.md). Return to the reference only when you need exact behavior.

Already integrating Current? Skip the tutorial and open your renderer guide.
Looking for a specific failure? Start with the [symptom table](troubleshooting.md).

## Learn once, choose your renderer

The tutorial progresses through installation, pages, hierarchy, breadcrumbs,
menus, subjects, actions, and verification. Each chapter gives a goal, a working
example, an explanation, and a check. Blade makes the request flow visible;
Inertia and Livewire readers can follow the shared declaration chapters and
then use their renderer guide without implementing the Blade view.

[Current Examples](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/README.md) is the executable companion.
It uses one set of declarations and policies for all three UIs and JSON.
[Onboarding](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/README.md#curated-examples) is an optional
recipe after Projects, not a prerequisite.

## Documentation ownership

The core README owns the API reference, the renderer guides own transport
behavior, and the client README owns its npm API. This index and tutorial link
to those sources rather than maintaining competing lists of every option.
[Contributor checks](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/CONTRIBUTING.md#complete-integration-checks) cover
the repository; the [release checklist](release-checklist.md) is for maintainers.
