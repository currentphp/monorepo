# The experience model

[Start here](README.md) / Understand the model

## Goal

Decide what to describe in Current and what to leave in your application.
This explanation is useful before the [tutorial](tutorial.md), or when an
integration begins to duplicate application logic.

## A route, a page, and a subject answer different questions

A route dispatches an HTTP request. A Current page describes a place in the
interface and associates its stable ID with a named application route. A
subject describes the resource that place presents.

For example, `/projects/42/edit` dispatches to an edit handler; `projects.edit`
is the page; Apollo is the project subject. The heading can say “Edit Apollo”
while a task link, breadcrumb, and search result all describe the same project.
Changing a route's path does not require changing the page ID.

Hierarchy is explicit: dots in `projects.edit` do not establish parentage.
`children()` or `parent()` does. Breadcrumbs read that hierarchy. Menus are
placements of pages: changing a menu does not change page ancestry.

## Before and after

Without a shared description, a page may carry its own heading, breadcrumb
array, sidebar label, URL construction, and action flags. Updating a project
name requires all of those readers to agree.

With Current, the application declares the project label and the places that
present it. Views ask for the title, breadcrumbs, menus, subject, and actions.
They still decide which HTML to render and how it looks.

A single static page may be clearer with a literal heading and link. Current
becomes useful when several readers need the same identity, context, and rules.
It is not necessary to replace every link in an application with a declaration.

## Availability is not permission enforcement

An action answers “what may the interface offer here?” `visibleWhen()` can omit
it; `can()` can disable it and expose a policy denial reason. Neither executes
the action, validates input, or protects the destination route.

Keep the authoritative policy check in the handler or middleware. A caller can
ignore the UI and send the request directly. The same applies to menu visibility:
an absent menu item does not make its URL private.

## Context follows the selected experience

Ambient reads describe the active Laravel route after binding. Livewire updates
use a different transport route, so the component constructs an explicit reader
for a server-authored logical page with fresh bound objects.

`forPage()` changes the reader, not Laravel's request. It does not load a model,
check ownership, authenticate a user, or make a child rerender its parent. Keep
explicit readers local to a request or render and recreate them after mutations.
See [explicit experiences](../README.md#explicit-page-experiences) and the
[Livewire lifecycle guide](livewire.md).

## Verify your design

Ask whether a new fact has one owner. Resource names belong to subject
presentation, page-specific headings to pages, enforcement to policies and
handlers, and form state to the renderer. If a callback starts saving records
or dispatching work, move that behavior to application execution code.

Next: [build the Projects feature](tutorial.md), or jump to a renderer from
[Start here](README.md).

---

**Next:** [Work through the tutorial](tutorial.md) or [choose your renderer](README.md#choose-your-path).
