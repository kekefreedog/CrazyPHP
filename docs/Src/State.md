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

`window.Crazyobject.state` is a separate `Crazystate` instance backed by LocalForage. The Killa store survives SPA navigation and starts fresh on a full browser reload.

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

Declare relative selectors in `statePageEvents`. After initialization call `this.registerEvents(this.statePageEvents)` as shown in [Pages](Pages.md). A selector such as `_ui.partials.workstation_collection` observes that path under the page name. Its callback receives the current and previous **page snapshots**. A page may be absent on creation, deletion or reset.

The loader releases outgoing page listeners after accepting the response and before writing the incoming state, including on a same-name route change. A rejected request or redirect-only response leaves the mounted page’s listeners in place until the next accepted navigation. Page data remains available by name.

For a listener with an independent lifetime, choose a unique event name and remove it when finished.

```typescript
// Watch Home from another part of the application
State.set().event(
    "home_search",
    callback,
    "_page.Home.search",
    {context: "page", target: "Home"}
);

// Release only this subscription
State.delete().event("home_search");
```

Re-registering a name replaces its subscription. `State.delete().event()` clears all named callbacks and preserves direct Killa subscribers. Page registration adds `lifetime: "page"` for automatic disposal.

### Page refresh and partials

- `this.pageState` is the snapshot captured at construction. Read `State.get().page(name)` for the latest value.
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

Each page normally uses its own Killa store. Reads and changes clone only the addressed store. Shared partials and globals use a common store. To inspect the whole application, prefer `all()`. Calling `store()`, registering an event that requires full application snapshots, or replacing the entire `_page` namespace joins the stores for the rest of the session. This preserves a live Killa reference and enables direct writes and cross-page subscriptions. Subsequent operations in that mode clone the combined data. A custom schema with preloaded pages also starts in combined mode.

Run `node --import tsx tests/Front/Bench/state.ts` in the library to measure the median cost of a read and a reactive write while an unrelated scheduling dataset grows.
