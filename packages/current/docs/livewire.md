# Livewire: keep page context explicit

[Start here](README.md) / Render with Livewire

An initial full-page render runs on the application's route. Later Livewire
requests run on Livewire's update endpoint. Ambient `Current::pageId()` therefore
need not identify the original page during an update. Persistent route middleware
still handles binding and authorization; it does not turn that endpoint into the
original HTTP request.

Use the public `Current::forPage()` reader with a server-authored page ID and
fresh, server-resolved objects. The full-page component owns that page experience;
a child may create a separate reader for its own subject without overwriting it.
Core has no Livewire runtime dependency, and this guide needs no Current adapter.

Register the project subject and its detail/edit page hierarchy as in the core
README. The edit page can have its own title while inheriting the project as its
current subject. In your application, a component can follow this pattern:

```php
use App\Models\Project;
use Current\Facades\Current;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class EditProject extends Component
{
    #[Locked]
    public int $projectId;

    public function mount(Project $project): void
    {
        Gate::authorize('view', $project);
        $this->projectId = (int) $project->getKey();
    }

    // An application-authored operation, not a Current action dispatcher.
    public function rename(string $name): void
    {
        $project = Project::query()->findOrFail($this->projectId);
        Gate::authorize('rename', $project);
        $data = validator(['name' => $name], ['name' => ['required', 'string', 'max:100']])->validate();
        $project->update($data);
    }

    public function render(): View
    {
        $project = Project::query()->findOrFail($this->projectId);
        Gate::authorize('view', $project);

        return view('livewire.edit-project', [
            'experience' => Current::forPage('projects.edit', ['project' => $project]),
        ]);
    }
}
```

Register the full-page route with normal web/authentication middleware and the
application's view policy. For example, a route with `can:view,project` causes
Livewire's persistent authorization middleware to check page access again on
updates. Locked IDs protect the component's identity; they do not grant access.
Reload objects and authorize operations on the server, including child methods.
Current does not query models, refresh them, authenticate, or authorize execution.

The component view can use the same escaped rendering as the
[Blade guide](blade.md). Its described actions still target the application's
named HTTP routes: render those links/forms using the description's URL and
method. The `rename()` component method above is a separate example of an
application-owned Livewire operation; do not infer callable method names from
client-supplied action IDs. Either path validates and reauthorizes its mutation.

**On this page**

- [Updates, freshness, and parent shells](#updates-freshness-and-parent-shells)
- [Verification boundary](#verification-boundary)
- [Complete the Projects feature](#complete-the-projects-feature)


## Updates, freshness, and parent shells

Retain trusted identity, not resolved labels, action lists, or a Current reader.
Construct a fresh reader during rendering after loading current model state.
Subject presentation remains separate from page presentation:
`subjectTitle()` reads the project's own title-or-label even when `title()` is
"Edit project". Menus and action callbacks receive the explicit selected Context;
an ambient facade call inside those callbacks still describes the actual request.

A child-only request hydrates and rerenders that child. It does not automatically
rerender the parent's heading, breadcrumbs, menus, or actions. The application
must coordinate parent refreshes after changes that affect the page shell.
Do not infer browser event delivery or document-title updates from fresh server
reader output. Document metadata and action confirmation interactions remain
application-owned.

Missing/deleted subjects and denied access should follow the application's
normal 404/403 paths. A missing or wrong binding supplied to a known Current page
raises a resolution error. Do not turn failed restoration into empty successful
output or retain a stale action list after an error.

## Verification boundary

The playground real-HTTP suite exercises the versions locked in the playground
(currently Laravel 13.43.0 and Livewire 4.4.9),
PHP 8.5.13, and SQLite, with actual cookies, CSRF, and signed snapshots. It checks
initial renders, parent and child-only updates, same-update and external model
changes, disabled reasons, revoked mutation/view permissions, deleted subjects,
tampered identity, and sequential/bundled page isolation. It checks escaped UI rendering and native route execution; feature tests also
compile the Blade guide's standalone example directly.

This is a tested combination, not a version support matrix. Browser event wiring,
`wire:navigate`, document metadata, authentication transitions, tenant/scoped
bindings, soft deletes, and Octane/concurrent workers are not established by it.
Core's PHP 8.3–8.5 matrix is separate from the playground's PHP 8.5 CI check.

## Complete the Projects feature

Use the shared declarations in [tutorial chapters 2–5](tutorial.md#2-describe-a-place).
In an existing Livewire app, install core and register the application provider;
no Inertia dependency or Blade tutorial implementation is needed. Current does
not install Livewire. Use the application's Livewire installation and layout;
the executable example is tested on the versions listed above.

The earlier component is a lifecycle pattern, not a complete form. The
[working ProjectPage](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/app/Livewire/ProjectPage.php)
adds editable `name` state and `saveName()`, which calls the authorized rename
operation. Its [panel](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/views/experience/panel.blade.php)
uses `wire:submit="saveName"`, a labeled `wire:model` field, `wire:confirm`, and
loading attributes. [The layout](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/views/experience/layout.blade.php)
loads the native application script and Livewire assets.

The mutation validates before saving, explicitly resets the prior `name`
validation error after successful validation, and flashes status. Rendering
reloads the project and rechecks view access. The parent component updates the
browser title with Livewire's `js()` and Laravel's escaped `Js::from()`; a nested
probe cannot overwrite the page title. This is application code, not a core
metadata feature. The [native script](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/js/native.ts)
focuses feedback after a Livewire morph.

Task forms and generic actions intentionally submit to the normal application
routes even inside the Livewire UI. The [task template](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/views/experience/tasks.blade.php)
and [action template](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/resources/views/experience/actions.blade.php)
retain CSRF/method fields. You do not need a Livewire method for every described
action. Onboarding demonstrates separate explicit Livewire methods sharing
application validation rules; it is an optional [recipe](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/README.md#curated-examples).

**Verify:** select Livewire in [Current Examples](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/README.md#local-setup),
submit whitespace, correct it, and confirm the rename. The error must clear,
feedback must receive focus, and both the heading and tab title must change.
Then check direct denial for a read-only/hidden project using the
[feature tests](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/tests/Feature/Current/RenderingTest.php).
See [testing](testing.md) for real browser and signed-update checks. These checks
do not establish `wire:navigate`, event-driven parent coordination, or a general
browser/version matrix; the verification boundary above still applies.

---

**Next:** [Test updates and browser behavior](testing.md). **Need help?** [Troubleshooting](troubleshooting.md).
