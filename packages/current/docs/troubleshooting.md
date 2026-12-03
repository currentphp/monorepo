# Troubleshooting an integration

[Start here](README.md) / Solve a problem

Start with the failure you observe. Preserve the original error and reproduce it
with the smallest route or component; do not turn failed resolution into empty
successful output.

| Symptom | Check | Next step |
| --- | --- | --- |
| `pageId()` is null | The active named route has a page association; output is read after routing | Compare `current:pages --json` with the route name. Unregistered routes legitimately have no active page. |
| A known page has a missing/wrong subject binding | The route parameter name and bound object's class match `presents()` | Resolve and authorize the object in the application before creating an explicit reader. |
| Primary navigation throws for a missing project parameter | A global derived menu reaches a resource-specific branch | Exclude that branch or supply an intentional parameter mapping; see [menus](../README.md#derived-menus). |
| Registering another page/subject now fails | A reader finalized the registries before registration finished | Finish declarations during provider boot before reading; see [lifecycle](../README.md#lifecycle-and-route-caching). |
| A disabled action can still be requested | Only the UI description checked the policy | Add or restore the policy check at the execution boundary. Test direct requests. |
| Livewire loses its logical page | The update request uses Livewire's transport endpoint | Use a server-authored page ID and fresh bound objects with `forPage()`; see [Livewire](livewire.md). |
| A child is fresh but the parent is stale | Only the child rerendered | Coordinate parent refresh in application code; Current does not propagate browser events. |
| Inertia properties are absent | The corresponding opt-ins are enabled and the prop was requested | Check [opt-ins](inertia.md#independent-presentation-and-action-opt-ins), partial reloads, and your client feature types. |
| Both packages define the adapter | An old `current/inertia` remains installed with core 0.7 or later | Follow the [upgrade path](inertia.md#upgrading-from-currentinertia); do not copy adapter source. |
| Browser tests do not start | Dependencies, Chromium, or the fixed loopback port are unavailable | Follow [test setup](testing.md#run-the-examples-checks); keep the manual app database separate. |

## Distinguish declarations from output failures

`InvalidDefinition` points to a declaration problem. `ResolutionFailed` identifies
output that could not be resolved, such as a callback's invalid return value or
a missing bound object. The [errors reference](../README.md#errors) owns the exact
contracts. Use the named owner/page/parameter in the message to narrow the search.

## Recover from validation errors

Render field errors and a useful error summary. After correction, clear stale
component validation state and show success feedback. Do not infer that a fresh
server title also updated the browser's title. The examples'
[Livewire rename](https://github.com/currentphp/monorepo/blob/4c58c84c3e20a13554793a6687b113220901e060/apps/playground/app/Livewire/ProjectPage.php) handles
validation reset and escaped document-title updates explicitly.

Next: [testing](testing.md) to keep the fix from regressing, or [Start here](README.md)
to choose another learning path.

---

**Back to:** [Start here](README.md) · [API reference](../README.md).
