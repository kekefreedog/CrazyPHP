# State

PHP controllers prepare page data. The browser stores accepted responses in memory and subscribes to changes through the TypeScript `State` API.

---

## PHP — building the state

Use the inherited `static::State()` helper in the page controller.

```php
# Build the page payload
$data = static::State()
    ->pushTitle("My Page")
    ->pushResults($queryResults)
    ->pushForm(Form::MY_FORM)
    ->pushPartialState("workstation_collection", $workstations)
    ->pushContext()
    ->render()
;
```

`Library\State\Page::render()` normally returns an array for the HTML template. Pass it to the controller’s `static::Structure()` and send the HTML with `static::Response()`. The same controller also serves state requests.

- A truthy `?catch_state=true` requests an API response and ends the PHP request. The transport can be JSON or MessagePack.
- In the framework’s catch-state environment mode, `render()` throws `CatchState` with the payload. Let the framework handle it.
- On the first interactive visit the loader can reuse cached state identified by the page UUID. Subsequent SPA navigation requests the destination state before rendering.

### `Library\State\Page` — key methods

| Method | Purpose |
|---|---|
| `pushTitle(string $title)` | Set `document.title` on the frontend |
| `pushColorSchema(string $source)` | Set Material Dynamic Colors source color |
| `pushResults(mixed $result, ?string $entity)` | Push query results (main data) |
| `pushResultsWithKey(string $key, mixed $result)` | Push results at a specific dot-notation path |
| `pushForm(array $form)` | Add a form definition to `_ui.forms` |
| `pushPartialState(string $id, mixed $data)` | Push data for a specific partial into `_ui.partials` |
| `pushUiContent(string $key, mixed $value)` | Set arbitrary data under `_ui` |
| `pushRedirection(string $nameOrUrl, ...)` | Schedule a page redirect event |
| `pushEvent(array $event)` | Push a generic event (modal, redirect, etc.) |
| `pushContext()` | Include app context (user, permissions) in the response |
| `pushCookie()` | Include cookie values |
| `pushConfig()` | Include selected config values |
| `pushError(array $options)` | Add an error to the response |
| `pushException(Exception $e)` | Convert an exception to a standard error |
| `setStatusCode(int $code, array $opts)` | Set the HTTP response status code |
| `render()` | Finalise and return the state array |

### State object shape

```json
{
  "results": { … },
  "errors": [ … ],
  "_context": { … },
  "_cookies": { … },
  "_config": { … },
  "_ui": {
    "title": "My Page",
    "forms": [ … ],
    "partials": {
      "workstation_collection": { … }
    }
  },
  "_events": [ … ]
}
```

---

## Frontend state

Import `State` from `crazyphp`. The singleton initializes on first access. Use an accessor and its operation together. A nested accessor or an `await` between them can change the shared access mode.

| Path | Data |
|---|---|
| `_page.<Name>` | Page data keyed by the registered page name |
| `_global` | Application data held in memory |
| `_partial.<name>` | Shared partial data |

`window.Crazyobject.state` is a separate `Crazystate` instance backed by LocalForage. The in-memory state survives SPA navigation and starts fresh on a full browser reload.

### Conventions for new pages

| When writing a page | Preferred approach |
|---|---|
| A callback uses only the watched value | Set `payload: "selection"` explicitly. Use the current and previous values passed to the callback. |
| A callback also needs other page fields | Set `payload: "page"` and read those fields from the supplied snapshots. Only a change to the selector triggers delivery. |
| Several writes describe one action | Group them in a synchronous `State.batch()` after awaiting any requests. |
| A control needs a value | Read the narrowest useful branch, such as `State.get().page("Planning.View")`. |
| Reading, updating or subscribing | Prefer the public State methods and `registerEvents`. Reserve `State.get().store()` for integrations requiring a live store handle. |

The default for existing page events remains `"page"` when `payload` is omitted. When switching to `"selection"`, update the callback to use its arguments directly. A change to `View` now passes the view value instead of an object containing `View`.

### Read and write

```typescript
/**
 * Dependances
 */
import {State} from "crazyphp";

// Store a complete page response
State.set().page("Home", response);

// Read a nested field from a detached snapshot
const search = State.get().page("Home", "search");

// Update just that field
State.set().page("Home.search", "today");

// Read the same value by root path
const query = State.get().data("_page.Home.search");

// Remove an item and close the gap in the array
State.delete().data("_page.Home.results.0");

// Share a partial across pages
State.set().globalPartial("toolbar", {compact: true});

// Set an application preference for this session
State.set().data("_global.language", "fr");
```

`State.get().page()` resolves the current page. During mounting, prefer the explicit page name because the loader sets the current page at the end of navigation. Missing paths return `null`. Write through `State.set()` to notify listeners. Changing a returned snapshot only affects that copy.

### Page events

Declare relative selectors in `statePageEvents`. After initialization call `this.registerEvents(this.statePageEvents)` as shown in [Pages](Pages.md). A selector such as `_ui.partials.workstation_collection` observes that path under the page name. With `payload: "selection"`, the callback receives the current and previous values at that path. A page may be absent on creation, deletion or reset.

The loader releases outgoing page listeners after accepting the response and before writing the incoming state, including on a same-name route change. A rejected request or redirect-only response leaves the mounted page’s listeners in place until the next accepted navigation. Page data remains available by name.

For a listener with an independent lifetime, choose a unique event name and remove it when finished.

```typescript
// Render the selected search value from another part of the application
State.set().event<string|null>(
    "home_search",
    search => renderSearch(search),
    "_page.Home.search",
    {context: "page", target: "Home", payload: "selection"}
);

// Release only this subscription
State.delete().event("home_search");
```

Re-registering a name replaces its subscription. `State.delete().event()` clears all named callbacks and preserves direct store subscribers. Page registration adds `lifetime: "page"` for automatic disposal.

### Page refresh and partials

- `this.pageState` is the snapshot captured at construction. Read the live field you need, for example `State.get().page("Home.search")`.
- `this.getPageState(true)` requests a fresh response for the page instance.
- The partial loader uses `Crazypage.loadPageState()` when state is missing. It preserves the URL query and updates the requesting page only if it is still current. Pass `false` as the second argument when fetching a different URL for inspection.

### Reset and store access

| Call | Effect |
|---|---|
| `State.get().all()` | Collect detached shared and page data |
| `State.delete().page("Home")` | Remove the Home data |
| `State.delete().all()` or `State.get().reset(false)` | Restore the initial data and keep dynamic methods |
| `State.get().reset()` | Restore the initial data and remove dynamic methods |

Reset preserves subscriptions. Dispose listeners first when they must not run during reset.

### Subscribe to selected values

Existing page subscriptions receive two detached page snapshots. Setting `payload: "page"` makes this default explicit. A listener registered without page context receives the application root. The optional `payload: "selection"` sends only the selected value and its previous value. Objects and arrays are detached for each matching callback. A missing selection reads as `null`.

```typescript
// Observe a scalar using the generated page's event list
public statePageEvents:stateEvent<string | null>[] = [
    {
        name: "view",
        selector: "View",
        payload: "selection",
        callback: (view, previousView) => this._showView(view, previousView)
    }
];

// Register once after the page initializes
public onReady = ():void => {

    // Attach this page's listeners
    this.registerEvents(this.statePageEvents);

};
```

The generated page already calls `registerEvents` from `onReady`. Keep that call after initialization. For mixed lists, type individual items with `stateEvent<CallbackPayload, SelectedValue>` before collecting them in a `stateEvent[]`. The second generic defaults to the first. The same options work with a root path.

```typescript
// Observe a small subtree independently from the page instance
State.set().event<{name:string} | null>(
    "current_project",
    project => renderProject(project),
    "_page.Planning.Project",
    {payload: "selection", equality: "shallow"}
);
```

Equality applies to the **selector**, independently of the payload. Shared branches skip comparison. Equal writes are suppressed before publication, including replacement with structurally identical data.

| Equality | Delivery rule |
|---|---|
| `deep` (default) | Compare values recursively, stopping at shared references |
| `reference` | Compare selected identities using `Object.is`. Replacing an ancestor can create a fresh but equal child |
| `shallow` | Compare fields or array elements one level down by identity |
| `(next, previous) => boolean` | Return `true` to skip delivery. Inputs are detached. Prefer a narrower path when possible |

### When a callback needs page snapshots

For example, opening a report may require both the new view and the current zoom. The following page event runs when `View` changes. Changing `Zoom` alone does not trigger it. If both fields change in the same batch, it sees the final zoom.

```typescript
/** Read the zoom when the view changes */
public statePageEvents:stateEvent[] = [
    {
        name: "report",
        selector: "View",
        payload: "page",
        callback: page => {

            // Render the report with the current page scale
            if(page?.View === "report")

                // Apply the stored zoom or use the initial scale
                this._showReport(page.Zoom ?? 1);

        },
    },
];
```

### Batch synchronous edits

```typescript
// Commit related edits as one publication
State.batch(() => {

    // Select the report
    State.set().page("Planning.View", "report");

    // Set its scale
    State.set().page("Planning.Zoom", 1.5);

    // Restrict visible rows
    State.set().page("Planning.Filter", "active");

});
```

Reads see pending changes, including through the live store. Nested batches join the outer batch. A successful outer call returns the callback result and publishes once if the final values changed. Matching listeners receive final data first and original data second. A listener that writes again starts a separate synchronous publication before the outer notification loop continues.

An exception escaping the outer callback discards pending data and propagates. Catching an inner exception inside the outer callback keeps edits made before the catch. There are no nested savepoints. An exception in a listener occurs after commit and propagates to the caller. Listener registration, method registration and external side effects are outside data rollback.

Keep callbacks synchronous. Fetch or await data first. Returning a promise raises a `TypeError` and discards pending edits. A promise already started by user code can continue later.

### Large datasets

- Read a leaf with `State.get().page("Planning.rows.42.status")`. Reading the entire page copies the entire page.
- Edit the smallest useful path. A single indexed edit copies the containing array's slots once and shares untouched rows. Group many edits to that array in one batch so the copy is reused.
- Prefer selected scalar or small record subscriptions. Each matching legacy listener makes independent copies of both the previous and current page. Full snapshots remain proportional to page size and listener count.
- Use `State.get().all()` for an intentional application snapshot. Calling `store()` keeps the same storage and cost model for ordinary path operations.

```typescript
// Apply received edits without reading or replacing the full collection
State.batch(() => {

    // Group all changes to this array
    for(const edit of edits)

        // Change only the affected leaf
        State.set().page("Planning.rows." + edit.index + ".status", edit.status);

});
```

### Storage and compatibility

CrazyPHP uses one internal Zustand Vanilla store. Only `stateStore.ts` imports the backend. Applications continue importing `State` from `crazyphp`. No React runtime, backend selection or application rewrite is needed. Refresh dependencies and rebuild frontend bundles when upgrading. Linked installations must resolve `zustand/vanilla` from the framework's own location.

`State.get().store()` returns a stable facade with `getState`, `getServerState`, `setState`, `subscribe`, `resetState` and `destroy`. The updater receives a private draft. Return a partial root to merge top-level fields or pass `true` as the second argument to replace the root. Both paths isolate incoming values. `subscribe` returns an individual disposer. `destroy` clears every subscription including named ones, so page owners should use their own disposers. Arbitrary live-store function selectors run against a detached root, which costs a full copy. Prefer named path selectors for large data, especially for reference comparisons.

Keep state as acyclic data. Arrays, enumerable object data, dates, regular expressions, maps and sets are copied. Class instances become data records. Opaque functions retain their identity. Use dynamic methods for behavior. Compare values by path instead of relying on the enumeration order of page names after deletion and recreation. The live store's marker symbol is internal. Server snapshots and forced replacements are now isolated. Redundant root merges no longer notify observers. Map comparison checks all entries and regular expressions include their flags.

See the [interactive performance report](StatePerformance.html) and [validation and reproduction notes](StateMigration.md).
