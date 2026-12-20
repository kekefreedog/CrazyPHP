/**
 * Navigation Test
 *
 * Regression tests for proxy URLs and authentication redirects.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import MessagePack from "../../../../src/Front/Library/Utility/MessagePack";
import Pageregister from "../../../../src/Front/Library/Pageregister";
import Crazyrequest from "../../../../src/Front/Library/Crazyrequest";
import Partial from "../../../../src/Front/Library/Loader/Partial";
import Crazypage from "../../../../src/Front/Library/Crazypage";
import Crazyurl from "../../../../src/Front/Library/Crazyurl";
import Events from "../../../../src/Front/Library/Loader/Events";
import Page from "../../../../src/Front/Library/Loader/Page";
import {afterEach, beforeEach, it, mock} from "node:test";
import State from "../../../../src/Front/Library/State";
import Hash from "../../../../src/Front/Library/Utility/Hash";
import Root from "../../../../src/Front/Library/Dom/Root";
import localforage from "localforage";
import assert from "node:assert/strict";
import {JSDOM} from "jsdom";

/** @var dom Isolated browser document */
let dom:JSDOM;

/** @var originalWindow Existing browser global */
const originalWindow = globalThis.window;

/** @var originalDocument Existing document global */
const originalDocument = globalThis.document;

/** Browser globals used by the DOM renderer */
const originalDom = {DOMParser: globalThis.DOMParser, Node: globalThis.Node, CustomEvent: globalThis.CustomEvent};

/** @var originalRequest Native request constructor */
const originalRequest = globalThis.Request;

// Prepare a clean browser document for each navigation.
beforeEach(() => {

    // Create the initial loading screen.
    dom = new JSDOM('<div id="crazy-root">Loading</div>', {url: "https://toolkit.test/"});

    // Install the browser window.
    globalThis.window = dom.window as unknown as Window & typeof globalThis;

    // Install the browser document.
    globalThis.document = dom.window.document;

    // Provide the parser and node constants used by the page renderer
    Object.assign(globalThis, {DOMParser: dom.window.DOMParser, Node: dom.window.Node, CustomEvent: dom.window.CustomEvent});

    // Match browser resolution of relative fetch requests.
    globalThis.Request = class extends originalRequest {

        /**
         * Resolve request input against the document URL.
         */
        public constructor(input:RequestInfo|URL, init?:RequestInit){

            // Construct the browser-style request.
            super(typeof input === "string" ? new URL(input, window.location.href) : input, init);

        }

    };

    // Supply the framework services used by the loader.
    window.Crazyobject = {
        state: {globalStore: {iterate: async () => undefined}},
        currentPage: {get: () => null, set: () => undefined},
        hash: {get: () => "test"},
    } as unknown as typeof window.Crazyobject;

});

// Restore the environment after each test.
afterEach(() => {

    // Release page events before resetting data
    State.delete().event();

    // Clear the previous navigation
    State.get().reset();

    // Restore all replaced methods.
    mock.restoreAll();

    // Restore the native request constructor.
    globalThis.Request = originalRequest;

    // Restore the original renderer globals
    Object.assign(globalThis, originalDom);

    // Close the isolated document.
    dom.window.close();

    // Restore the browser global.
    globalThis.window = originalWindow;

    // Restore the document global.
    globalThis.document = originalDocument;

});

// Verify internal route URLs remain usable behind a reverse proxy.
it("uses the browser origin for named routes and preserves path, query and fragment", async () => {

    // Return a route containing an internal proxy hostname.
    mock.method(globalThis, "fetch", async () => Response.json({results: [{name: "Home", path: "http://host.docker.internal:444/en/?view=list#projects"}]}));

    // Resolve the route.
    const options = await Page.loadUrl({name: "Home"});

    // Verify the public URL.
    assert.equal(String(options.url), "https://toolkit.test/en/?view=list#projects");

    // Verify the resolved URL can be written to browser history.
    await Page.updateUrl(options);

    // Verify browser navigation retained the public origin.
    assert.equal(window.location.href, "https://toolkit.test/en/?view=list#projects");

    // Capture a new-tab navigation.
    const open = mock.method(window, "open", () => null);

    // Verify new-tab navigation terminates the current loader.
    await assert.rejects(Page.openNewTab({...options, openInNewTab: true}));

    // Verify URL objects remain supported for new tabs.
    assert.deepEqual(open.mock.calls[0].arguments, ["https://toolkit.test/en/?view=list#projects", "_blank"]);

});

// Preserve explicit caller URLs instead of rewriting arbitrary external targets.
it("preserves explicitly supplied URLs", async () => {

    // Prepare an explicit target.
    const url = new URL("https://external.test/page");

    // Resolve the supplied target.
    const options = await Page.loadUrl({name: "External", url});

    // Verify only Router API results are normalized.
    assert.equal(options.url, url);

});

/**
 * Check Redirect
 *
 * Exercise the real request, response-event and page-loader flow.
 *
 * @param entries Persistent global route arguments
 * @param argumentsOverride Explicit redirect arguments
 * @return Completed redirect options
 */
async function checkRedirect(entries:Array<[string, string]>, argumentsOverride?:Record<string, string>){

    // Prepare result.
    let result:LoaderPageOptions = {};

    // Track pages allowed to render.
    const rendered:string[] = [];

    // Capture the redirect route arguments.
    let redirectQuery = new URL(window.location.href);

    // Model localForage iteration, including its early-return behavior.
    window.Crazyobject.state.globalStore = {
        iterate: async(callback:(value:string, key:string) => unknown) => {

            // Prepare the iterator result.
            let iterationResult:unknown;

            // Visit each stored argument.
            for(const [key, value] of entries){

                // Invoke the iterator.
                iterationResult = callback(value, key);

                // Stop only when the callback explicitly returns a value.
                if(iterationResult !== undefined)

                    // Match localForage early termination.
                    break;

            }

            // Return the iterator result.
            return iterationResult;

        },
    } as unknown as typeof window.Crazyobject.state.globalStore;

    // Supply the Home authentication response and Login route/state.
    mock.method(globalThis, "fetch", async(request:Request) => {

        // Prepare the response.
        let response:Response;

        // Read the requested resource.
        const url = new URL(request.url);

        // Resolve the destination route.
        if(url.pathname === "/api/v2/Router/filter"){

            // Record all redirect arguments.
            redirectQuery = url;

            // Return a route behind a different proxy origin.
            response = Response.json({results: [{name: "Login", path: "http://internal:8080/en/login/"}]});

        }else if(url.pathname === "/en/login/"){

            // Return the destination state.
            response = Response.json({login: true});

        }else{

            // Redirect the unauthenticated Home request.
            response = Response.json({_events: [{type: "redirect", name: "Login", arguments: argumentsOverride}]});

        }

        // Return the response.
        return response;

    });

    // Skip unrelated script, theme and partial services.
    for(const method of ["loadPageCacheManager", "loadScript", "updateTitle", "cleanPotentialExisitingPartials", "loadStyle", "registerInHistory", "applyColorSchema", "scanPartials", "loadOnReadyScript"] as const)

        // Preserve the navigation options through unrelated stages.
        mock.method(Page, method, async(options:LoaderPageOptions) => options);

    // Observe rendering without requiring template assets.
    mock.method(Page, "loadContent", async(options:LoaderPageOptions) => {

        // Record the rendered page.
        rendered.push(options.name!);

        // Return the options.
        return options;

    });

    // Observe the final destination.
    mock.method(Page, "setCurrentPage", async(options:LoaderPageOptions) => {

        // Save the completed navigation.
        result = options;

        // Return the options.
        return options;

    });

    // Capture unexpected loader errors.
    const errors = mock.method(console, "error", () => undefined);

    // Preserve existing Home state to detect rejected payload writes.
    State.set().page("Home", {previous: true});

    // Start a Home navigation with its resolved URL.
    await new Page({name: "Home", url: new URL("https://toolkit.test/en/")});

    // Allow the asynchronous redirect chain to complete.
    for(let attempt = 0; attempt < 100 && !result.name; attempt++)

        // Yield to promise continuations and document-ready events.
        await new Promise(resolve => setTimeout(resolve, 5));

    // Verify the destination completed.
    assert.equal(result?.name, "Login");

    // Verify Home never rendered its redirect-only state.
    assert.deepEqual(rendered, ["Login"]);

    // Verify the discarded response did not replace Home state.
    assert.deepEqual(State.get().page("Home"), {previous: true});

    // Verify the visible URL belongs to Login.
    assert.equal(window.location.href, "https://toolkit.test/en/login/");

    // Verify expected cancellation was not logged as an error.
    assert.equal(errors.mock.callCount(), 0);

    // Verify every stored argument reached the redirect request.
    for(const [key, value] of entries)

        // Prefer explicit redirect values over global defaults.
        assert.equal(redirectQuery?.searchParams.get(`options[arguments][${key}]`), argumentsOverride?.[key] ?? value);

    // Return result.
    return result;

}

// Verify first-load redirects work before global storage is populated.
it("reaches Login without rendering Home when global storage is empty", async () => {

    // Exercise a fresh session.
    await checkRedirect([]);

});

// Verify route arguments are complete and explicit values win.
it("reads every global redirect argument and preserves explicit overrides", async () => {

    // Exercise multiple stored arguments and an explicit language.
    await checkRedirect([["project", "demo"], ["language", "fr"]], {language: "en"});

});

// Verify opening another tab does not cancel the current page.
it("accepts page state containing a new-tab redirect", async () => {

    // Capture the separate tab request.
    const open = mock.method(window, "open", () => null);

    // Return state containing a separate-tab redirect.
    mock.method(globalThis, "fetch", async () => Response.json({content: "Home", _events: [{type: "redirect", url: "https://external.test/", target: "_blank"}]}));

    // Load the current page state.
    const options = await Page.loadPageState({name: "Home", url: new URL("https://toolkit.test/en/")});

    // Verify the current state remains accepted.
    assert.equal(options.status?.hasState, true);

    // Verify the current page data was stored.
    assert.equal(State.get().page("Home").content, "Home");

    // Verify the separate destination was opened.
    assert.equal(open.mock.callCount(), 1);

});

/**
 * Navigation Fixture
 *
 * Register a reactive page using the real page lifecycle.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
class searchPage extends Crazypage {

    /** Public Parameters
     ******************************************************
     */

    /** Field change observer */
    public changed = mock.fn((state:{search:string}, _previous:unknown) => {

        // Render the observed value in the live document
        document.getElementById("crazy-root")!.textContent = state.search;

    });

    /** Public Methods
     ******************************************************
     */

    /**
     * Register Search
     *
     * @returns {void}
     */
    public onReady = ():void => {

        // Observe the search path relative to the mounted page
        this.registerEvents([{name: "search", selector: "search", callback: this.changed}]);

    }

}

// Exercise a direct HTML visit followed by two accepted SPA transitions
it("detaches outgoing events before replacing the same route and preserves shared listeners", async () => {

    // Prepare the direct page request
    const initial = await Page.loadUrl({name: "Home", status: {urlLoaded: true, contentLoaded: true}});

    // Supply page responses through the request layer
    mock.method(globalThis, "fetch", async(request:Request) => {

        // Read the URL of the state request
        const url = new URL(request.url);

        // Prepare result
        const result = Response.json({search: url.pathname});

        // Verify state mode even when the route has its own query
        assert.equal(url.searchParams.get("catch_state"), "true");

        // Verify explicit route parameters
        if(url.pathname === "/next")

            // Preserve the supplied filter
            assert.equal(url.searchParams.get("filter"), "active");

        // Return the simulated page
        return result;

    });

    // Load state for the existing server markup
    const first = new searchPage(await Page.loadPageState(initial));

    // Register the page selectors
    first.onReady();

    // Check the initial snapshot
    assert.deepEqual(first.pageState, {search: "/"});

    // Trigger a real page change
    State.set().page("Home.search", "first");

    // Observe the route independently of the page instance
    const shared = mock.fn();

    // Attach a persistent application subscription
    State.set().event("shared", shared, "_page.Home.search", {context: "page", target: "Home"});

    // Load the same route with new parameters
    const next = await Page.loadPageState({
        name: "Home",
        url: new URL("https://toolkit.test/next?filter=active#content"),
        content: (state:{search:string}) => '<div id="crazy-root">' + state.search + '</div>',
    });

    // Render the incoming page using the loader
    const second = new searchPage(await Page.loadContent(next));

    // Verify that the template received the new page snapshot
    assert.equal(document.getElementById("crazy-root")?.textContent, "/next");

    // Register the incoming page
    second.onReady();

    // Trigger its callback
    State.set().page("Home.search", "second");

    // Verify the reactive update reached the rendered document
    assert.equal(document.getElementById("crazy-root")?.textContent, "second");

    // Verify the outgoing instance never received the incoming payload
    assert.equal(first.changed.mock.callCount(), 1);

    // Verify the incoming instance received one update
    assert.deepEqual(second.changed.mock.calls[0].arguments, [{search: "second"}, {search: "/next"}]);

    // Load a different route
    await Page.loadPageState({name: "Schedule", url: new URL("https://toolkit.test/schedule")});

    // Simulate an update to a previously mounted page
    State.set().page("Home.search", "third");

    // Verify the old page could not overwrite the document
    assert.equal(document.getElementById("crazy-root")?.textContent, "second");

    // Verify the departed instance stayed detached
    assert.equal(second.changed.mock.callCount(), 1);

    // Verify application listeners survived both transitions
    assert.equal(shared.mock.callCount(), 3);

});

// Preserve active listeners when the next page fails to load
it("keeps outgoing page observers on failed navigation", async () => {

    // Mount the current page
    const current = new searchPage({name: "Home"});

    // Register the current observer
    current.onReady();

    // Reject the state request before a new page is accepted
    mock.method(globalThis, "fetch", async () => Promise.reject(new Error("offline")));

    // Check rejection
    await assert.rejects(Page.loadPageState({name: "Schedule", url: new URL("https://toolkit.test/schedule")}));

    // Update the active page
    State.set().page("Home.search", "still mounted");

    // Check the active observer
    assert.equal(current.changed.mock.callCount(), 1);

});

// Verify the partial loader updates its requesting page and retains the query
it("loads missing partial state once and ignores stale or read-only responses", async () => {

    // Supply a stable current page instance
    let current = {name: "Home"};

    // Provide the live page to both state helpers
    window.Crazyobject.currentPage.get = () => current;

    // Set a current query parameter
    window.history.replaceState({}, "", "/home?view=grid");

    // Return a distinct result for each fetch
    let count = 0;

    // Inspect the outgoing request
    const fetch = mock.method(globalThis, "fetch", async () => Response.json({search: ++count}));

    // Request content for a registered partial without supplied state
    const result = await Partial.loadContent({
        scriptLoaded: {html: () => ""} as unknown as LoaderPartialOptions["scriptLoaded"],
        status: {scriptRegistered: true},
    });

    // Read the input passed to fetch
    const request = fetch.mock.calls[0].arguments[0];

    // Confirm the framework built a request
    assert.ok(request instanceof Request);

    // Read the state URL
    const url = new URL(request.url);

    // Confirm query preservation
    assert.equal(url.searchParams.get("view"), "grid");

    // Confirm state mode
    assert.equal(url.searchParams.get("catch_state"), "true");

    // Verify the partial status
    assert.equal(result.status?.hasState, true);

    // Verify the correct page was updated
    assert.deepEqual(State.get().page(), {search: 1});

    // Reuse materialized content
    await Partial.loadContent(result);

    // Verify there was no second fetch
    assert.equal(count, 1);

    // Fetch without applying the response
    await Crazypage.loadPageState("", false);

    // Begin a refresh
    const pending = Crazypage.loadPageState();

    // Replace the active page while the request is in flight
    current = {name: "Schedule"};

    // Wait for the old response
    await pending;

    // Verify neither response changed the old page
    assert.deepEqual(State.get().page("Home"), {search: 1});

    // Verify the new page did not inherit old data
    assert.equal(State.get().page(), null);

});

// Verify request encoding, response decoding and internal hash updates together
it("round-trips MessagePack and handles text and empty responses", async() => {

    // Track the application version reported by internal requests
    const set = mock.fn();

    // Attach the hash receiver for this isolated window
    Object.assign(window.Crazyobject.hash, {set});

    // Include falsy values and nested data in the binary payload
    const data = {results: [{id: 0, active: false, name: "Été"}]};

    // Simulate the API, a plain text endpoint and an empty response
    const responses = [
        new Response(new Uint8Array(MessagePack.stringify(data)), {headers: {"Content-Type": "application/msgpack", "Crazy-Hash": "revision"}}),
        new Response("done", {headers: {"Content-Type": "text/plain; charset=utf-8", "Crazy-Hash": "ignored"}}),
        new Response(null, {status: 204}),
    ];

    // Keep every request local and inspect its wire format
    const send = mock.method(globalThis, "fetch", async() => responses.shift()!);

    // Send a binary request with a custom header
    const request = new Crazyrequest("/api/demo", {
        method: "post",
        requestType: "msgpack",
        responseType: "msgpack",
        header: {"X-View": "cards"},
    });

    // Decode the response using its actual media type
    assert.deepEqual(await request.fetch(data), data);

    // Read the resulting request
    const wire = send.mock.calls[0].arguments[0] as Request;

    // Check the outgoing content type
    assert.equal(wire.headers.get("Content-Type"), "application/msgpack");

    // Preserve custom headers
    assert.equal(wire.headers.get("X-View"), "cards");

    // Confirm the server can recover the submitted data
    assert.deepEqual(MessagePack.parse(new Uint8Array(await wire.arrayBuffer())), data);

    // Publish the application revision once
    assert.deepEqual(set.mock.calls[0].arguments, ["revision"]);

    // Opt out of revision changes for the plain response
    const plain = new Crazyrequest("/text", {ignoreHash: true});

    // Preserve plain text without JSON coercion
    assert.equal(await plain.fetch(), "done");

    // Extract the media type without its charset
    assert.equal(plain.lastResponseContentType, "text/plain");

    // Do not publish the ignored hash
    assert.equal(set.mock.callCount(), 1);

    // A bodyless response must clear the previous content type
    assert.equal(await plain.fetch(), null);

    // Keep response metadata scoped to the latest request
    assert.equal(plain.lastResponseContentType, undefined);

});

// Exercise the loader used by registered pages without downloading scripts
it("uses the application hash and handles loaded and missing page scripts", async() => {

    // Provide the fallback hash for a direct HTML visit
    document.head.innerHTML = '<meta name="application-hash" content="bundle">';

    // Request a stable production bundle without watch mode
    Object.assign(window.Crazyobject.hash, {isWatch: () => false, get: () => ""});

    // Start the first load
    const ready = Pageregister.loadAction("Reports", false);

    // Inspect the browser script node before dispatching its load event
    const script = document.querySelector<HTMLScriptElement>("#script-Reports")!;

    // Resolve the asset against the current origin
    assert.equal(script.src, "https://toolkit.test/dist/page/app/Reports.bundle.js");

    // Honor synchronous loading
    assert.equal(script.async, false);

    // Finish loading in the isolated DOM
    script.dispatchEvent(new window.Event("load"));

    // Confirm the caller can continue navigation
    assert.deepEqual(await ready, {status: true});

    // Reuse the same script for a second visit
    await Pageregister.loadAction("Reports");

    // Keep only one matching node
    assert.equal(document.querySelectorAll("#script-Reports").length, 1);

    // Check the direct page loader's failure path
    Object.assign(window.Crazyobject, {getHash: () => "bundle"});

    // Request an unavailable page
    const missing = Crazypage.loadAction("Missing");

    // Simulate a network error without a real request
    document.querySelector('script[src*="Missing.bundle"]')!.dispatchEvent(new window.Event("error"));

    // Include the failed asset in the error
    await assert.rejects(missing, {status: false, message: /Missing\.bundle\.js/});

});

// Cover a cached visit followed by an explicit refresh
it("refreshes page state with the current query and looks up mounted partials", async() => {

    // Start with the same query a user would enter in a shared link
    window.history.replaceState({}, "", "/reports?search=blue&limit=2");

    // Prepare two independent instances of the same partial
    const partials = [{id: 0, name: "header"}, {id: 11, name: "row"}, {id: 12, name: "row"}];

    // Provide server-rendered state for the first visit
    const page = new searchPage({name: "Reports", state: {count: 1}, status: {}, partials} as LoaderPageOptions);

    // Serve only the explicit refresh
    const send = mock.method(globalThis, "fetch", async() => Response.json({count: 2}));

    // Read the initial snapshot without a request
    assert.deepEqual(await page.getPageState(), {count: 1});

    // Preserve the cached response
    assert.equal(send.mock.callCount(), 0);

    // Resolve the first registered row by name
    assert.equal(page.getPartial("row")?.id, 11);

    // Look up the last occurrence without changing the order
    assert.equal(page.getPartial("row", true)?.id, 12);

    // Preserve the first occurrence
    assert.equal(page.getPartial("row")?.id, 11);

    // Preserve the original list
    assert.deepEqual(partials.map(item => item.id), [0, 11, 12]);

    // Resolve a zero-based identifier
    assert.equal(page.getPartialById(0)?.name, "header");

    // Resolve the other row by ID
    assert.equal(page.getPartialById(12)?.name, "row");

    // Missing IDs should be safe to query
    assert.equal(page.getPartialById(99), null);

    // Refresh from the server
    assert.deepEqual(await page.getPageState(true), {count: 2});

    // Verify that the loader retained user filters
    const url = new URL((send.mock.calls[0].arguments[0] as Request).url);

    // Request only the page state
    assert.equal(url.searchParams.get("catch_state"), "true");

    // Keep the search term
    assert.equal(url.searchParams.get("search"), "blue");

    // Verify the live state store received the refresh
    assert.deepEqual(State.get().page("Reports"), {count: 2});

    // Subsequent reads reuse the refreshed state
    assert.deepEqual(await page.getPageState(), {count: 2});

});

// Verify page registration and replacement with cached and fresh route data
for(const status of [200, 304]){

    // Exercise both halves of conditional route loading
    it("registers matching pages after router response " + status, async() => {

        // Supply route metadata for both pages
        const routes = [{name: "Start"}, {name: "Reports"}];

        // Use the browser cache interface without relying on IndexedDB
        const storage = new Map<string, unknown>();

        // Prepopulate the cached version for a conditional response
        if(status === 304){

            // Simulate an earlier successful visit
            storage.set("dateUpdated", "2026-01-01T00:00:00Z");

            // Supply the previously stored route list
            storage.set("app", routes);

        }

        // Restrict storage to this test's route data
        mock.method(localforage, "createInstance", () => ({
            ready: async() => undefined,
            getItem: async(key:string) => storage.get(key) ?? null,
            setItem: async(key:string, value:unknown) => {

                // Prepare the result
                const result = value;

                // Persist the response before the ready event
                storage.set(key, result);

                // Return the stored value like the browser driver
                return result;

            },
        }));

        // Return a full response on the first visit and no body for cached data
        const send = mock.method(globalThis, "fetch", async() => status === 200
            ? Response.json({results: {config: {Router: {app: routes}}}})
            : new Response(null, {status: 304})
        );

        // Define the initially rendered page
        class startPage extends searchPage {

            /** Route declared by the application */
            public static readonly className = "Start";

        }

        // Provide assets for the next registered page
        class reportsPage extends searchPage {

            /** Route declared by the application */
            public static readonly className = "Reports";

            /** Page-scoped stylesheet */
            public static readonly css = {default: status === 304 ? "" : ".report { color: blue }"};

            /** Content loaded after the first page */
            public static readonly html = () => '<main id="crazy-root">Reports</main>';

        }

        // Observe the browser event before the asynchronous lookup begins
        const ready = new Promise<Event>(resolve => document.addEventListener("routerReady", resolve, {once: true}));

        // Start the real registration sequence
        const register = new Pageregister();

        // Attach both page classes before the route list arrives
        register.register(startPage);

        // Replace the initial page when the router becomes available
        register.register(reportsPage);

        // Wait for the DOM notifications instead of using a timer
        await ready;

        // Verify the exact conditional request header
        const request = send.mock.calls[0].arguments[0] as Request;

        // Only previously cached routes should trigger revalidation
        assert.equal(request.headers.get("If-Modified-Since"), status === 304 ? "Thu, 01 Jan 2026 00:00:00 GMT" : null);

        // Resolve the page identifier on the registered subclass
        assert.equal(reportsPage.getClassName(), "Reports");

        // Resolve both client actions from the router data
        assert.deepEqual(Object.keys(register.routerAction), ["Start", "Reports"]);

        // Persist the route collection after the response
        assert.deepEqual(storage.get("app"), routes);

        // Resolve the most recently mounted instance
        assert.ok(register.getCurrent() instanceof reportsPage);

        // Render the second page in the existing application root
        assert.equal(document.getElementById("crazy-root")?.textContent, "Reports");

        // Install scoped styles for the mounted page
        assert.equal(document.querySelector("[specific-to-page]")?.getAttribute("specific-to-page"), "Reports");

        // Preserve an empty compiled stylesheet without inserting placeholder text
        assert.equal(document.querySelector<HTMLElement>("[specific-to-page]")?.innerText, reportsPage.css.default);

        // The one-shot registration listeners should be detached
        document.dispatchEvent(new CustomEvent("routerReady", {detail: routes}));

        // Avoid installing duplicate styles
        assert.equal(document.querySelectorAll("[specific-to-page]").length, 1);

    });

}

// Test URL changes against the browser history implementation
it("edits repeated query parameters while preserving unrelated values", () => {

    // Begin with an existing user preference
    window.history.replaceState({}, "", "/reports?sort=name&obsolete=1");

    // Apply booleans, repeated values and an explicit removal
    Crazyurl.updateQueryParameters({sort: "__KEEP__", tags: ["red", "blue"], active: false, obsolete: null});

    // Parse the resulting address independently
    const params = new URLSearchParams(window.location.search);

    // Check repeated parameters in order
    assert.deepEqual(params.getAll("tags"), ["red", "blue"]);

    // Preserve the existing sort preference
    assert.equal(params.get("sort"), "name");

    // Serialize a false value explicitly
    assert.equal(params.get("active"), "false");

    // Remove stale keys
    assert.equal(params.has("obsolete"), false);

    // Delete multiple parameters together
    Crazyurl.removeQueryParameters(["tags", "active"]);

    // Preserve the current path and remaining query
    assert.equal(window.location.href, "https://toolkit.test/reports?sort=name");

    // Remove the final parameter
    Crazyurl.removeQueryParameters("sort");

    // Avoid a dangling query marker
    assert.equal(window.location.href, "https://toolkit.test/reports");

});

// Render a registered partial in every placeholder and run its hooks once.
it("mounts repeated placeholders before the partial script and post action", async() => {

    // Track the order as seen by application code
    const events:string[] = [];

    // Supply two independent targets for the same template
    document.body.innerHTML = '<div class="slot"></div><div class="slot"></div>';

    // Register the template and its browser script
    class Summary {

        // Render the state passed to the loader
        static html = (state:{count:number}) => "<strong>" + state.count + "</strong>";

        // Check the mounted document when the script starts
        constructor(){

            // Capture the number of replacements visible to the script
            events.push("mounted " + document.querySelectorAll("strong").length);

        }

    }

    // Resolve only the requested partial
    Object.assign(window.Crazyobject, {partials: {get: (name:string) => name === "Summary" ? Summary : null}});

    // Keep existing state during the full load
    const options:LoaderPartialOptions = {
        name: "Summary",
        domTarget: ".slot",
        status: {hasState: true},
        state: {count: 3},
        preAction: value => (events.push("before"), value),
        postAction: value => (events.push("after"), value),
    };

    // Exercise the full sequence
    await new Partial(options);

    // Preserve the supplied state in both rendered instances
    assert.deepEqual(Array.from(document.querySelectorAll("strong"), element => element.textContent), ["3", "3"]);

    // Keep the mounted instance available for cleanup
    assert.ok(options.scriptRunning instanceof Summary);

    // Skip repeated actions after mounting
    await Partial.loadPreAction(options);

    // Avoid trying to replace the old slots again
    await Partial.pushToDomEl(options);

    // Avoid a duplicate completion callback
    await Partial.loadPostAction(options);

    // Verify the visible lifecycle
    assert.deepEqual(events, ["before", "mounted 2", "after"]);

});

// Keep the existing document intact when a partial cannot be mounted.
it("rejects a missing partial destination and ignores an unregistered component", async() => {

    // Attempt to replace a missing slot
    await assert.rejects(Partial.pushToDomEl({domTarget: ".absent", content: () => "<b>Missing</b>"}), /absent/);

    // Supply an empty registry
    Object.assign(window.Crazyobject, {partials: {get: () => null}});

    // Load the unregistered entry
    const options:LoaderPartialOptions = {name: "Absent", domTarget: "#crazy-root"};

    // Complete without running any script
    await new Partial(options);

    // Preserve the placeholder
    assert.equal(document.getElementById("crazy-root")?.textContent, "Loading");

    // Report registration and mount status separately from completion
    assert.equal(options.status?.scriptRegistered, false);

    // No browser script should be started
    assert.equal(options.scriptRunning, undefined);

});

// Exercise the lifecycle beyond URL resolution and authentication.
it("applies page metadata, mounts scripts and registers a replayable history entry", async(context) => {

    // Collect application lifecycle notifications
    const events:string[] = [];

    // Track the old component separately from the incoming one
    const destroy = mock.fn();

    // Record the mounted page and history snapshot
    const current = mock.fn();

    // Capture history registrations
    const register = mock.fn();

    // Provide the application services used during the transition
    Object.assign(window.Crazyobject, {
        currentPage: {get: () => ({partials: [{scriptRunning: {onDestroy: destroy}}]}), set: current},
        partials: {scan: () => ({summary: {callable: class Summary {}}})},
        historyPage: {register},
    });

    // Restore global hooks after this navigation
    context.after(() => {

        // Clear the pre-action
        Page.setGlobalPreAction(null);

        // Clear the completion hook
        Page.setGlobalPostAction(null);

    });

    // Observe the application hooks
    Page.setGlobalPreAction(value => (events.push("global before"), value));

    // Observe completion
    Page.setGlobalPostAction(value => (events.push("global after"), value));

    // Supply the page title from the store
    State.set().page("Reports", {_ui: {title: "Annual reports"}});

    // Prepare the page definition
    const options:LoaderPageOptions = {
        name: "Reports",
        url: new URL("https://toolkit.test/reports"),
        style: ".reports { display: block }",
        scriptLoaded: class Reports {},
        preAction: value => (events.push("before"), value),
        postAction: value => (events.push("after"), value),
    };

    // Process the outgoing page
    await Page.loadPreAction(options);

    // Release active components
    await Page.cleanPotentialExisitingPartials(options);

    // Verify teardown
    assert.equal(destroy.mock.callCount(), 1);

    // Update the visible page metadata
    await Page.updateTitle(options);

    // Use the state title
    assert.equal(document.title, "Annual reports");

    // Apply the page stylesheet
    await Page.loadStyle(options);

    // Re-entry should not add another stylesheet
    await Page.loadStyle(options);

    // Keep the stylesheet unique
    assert.equal(document.querySelectorAll("#style-Reports").length, 1);

    // Discover the partials
    await Page.scanPartials(options);

    // Start the registered component
    assert.ok(options.partials?.summary.scriptRunning);

    // Create the page script and mark it as current
    await Page.loadOnReadyScript(options);

    // Publish the mounted page
    await Page.setCurrentPage(options);

    // Verify the active instance
    assert.equal(current.mock.calls[0].arguments[0], options);

    // Complete the transition
    await Page.loadPostAction(options);

    // Verify global hooks run before page-specific hooks
    assert.deepEqual(events, ["global before", "before", "global after", "after"]);

    // Record the destination for a future visit
    await Page.registerInHistory(options);

    // Verify the replay entry
    const entry = register.mock.calls[0].arguments[0];

    // Preserve the complete address
    assert.equal(entry.href, "https://toolkit.test/reports");

    // Re-run the script on replay
    assert.equal(entry.loader.status.onReadyExecuted, false);

    // Keep the original page data
    assert.deepEqual(entry.state, State.get().page("Reports"));

});

// Serializes legacy query names and nested values without inherited fields
it("serializes legacy query names and nested values without inherited fields", async() => {

    // Build a request with an inherited field
    const values = Object.assign(Object.create({skip: 1}), {"tags[]": "a b", active: false, filters: {id: 5}});

    // Check bracket placement for repeated entries
    assert.deepEqual(Array.from(new URLSearchParams(Crazyrequest.toQueryStringLegacy(values, "task"))), [
        ["task[tags][]", "a b"],
        ["task[active]", "false"],
        ["task[filters][id]", "5"],
    ]);

    // Retain standalone bracket names
    assert.equal(Crazyrequest.toQueryStringLegacy({"tags[]": "a"}), "tags%5B%5D=a");

    // Set the application route
    Crazyurl.set("/task?sort=name&count=2#top");

    // Clear the fragment and query for the base URL
    assert.equal(Crazyurl.get(true), "https://toolkit.test/task");

    // Read all scalar values as strings
    assert.deepEqual(Crazyurl.getQueryParametersLegacy(), {sort: "name", count: "2"});

    // Read the selected parameter only
    assert.deepEqual(Crazyurl.getQueryParametersLegacy(["count"]), {count: "2"});

    // Accept native URL objects
    Crazyurl.set(new URL("https://toolkit.test/task?keep=1"));

    // Merge ordinary and repeated parameters
    Crazyurl.addQueryParameters(new URLSearchParams("tag%5B%5D=a&tag%5B%5D=b"));

    // Update a boolean inside a named group
    Crazyurl.addQueryParameters({active: true}, "filters");

    // Preserve repeated entries
    assert.deepEqual(new URLSearchParams(window.location.search).getAll("tag[]"), ["a", "b"]);

    // Decode the namespaced parameter
    assert.equal(new URLSearchParams(window.location.search).get("filters[active]"), "true");

    // Remove nested filter state
    Crazyurl.removeQueryParameters(["filters.active", "tag"]);

    // Preserve unrelated parameters
    assert.equal(window.location.search, "?keep=1");

    // Remove the last parameter
    Crazyurl.removeQueryParameters("keep");

    // Avoid an empty query delimiter
    assert.equal(Crazyurl.get(), "https://toolkit.test/task");

    // An empty link cannot supply an origin
    assert.equal(Crazyurl.isSameDomain(""), false);

    // Reject malformed absolute URLs
    assert.equal(Crazyurl.isSameDomain("invalid"), false);

    // A different port identifies a separate origin
    assert.equal(Crazyurl.isSameDomain("https://toolkit.test:8443/other"), false);

    // Match only the same origin
    assert.equal(Crazyurl.isSameDomain("https://toolkit.test/other"), true);

});

// Exercise the browser's real request serialization without sending network traffic
for(const method of ["post", "put", "delete"] as const){

    // Preserves structured and literal bodies for each HTTP method
    it("preserves structured and literal bodies for " + method, async() => {

        // Return one fresh response per request
        const send = mock.method(globalThis, "fetch", async() => Response.json({ok: true}));

        // Include falsy values in the outgoing data
        const data = {id: 0, active: false};

        // Prepare a JSON request
        const request = new Crazyrequest("/api/demo", {method, requestType: "json", cache: false});

        // Read the decoded result
        assert.deepEqual(await request.fetch(data), {ok: true});

        // Inspect the wire representation
        const wire = send.mock.calls[0].arguments[0] as Request;

        // Preserve the requested method
        assert.equal(wire.method, method.toUpperCase());

        // Send JSON without dropping values
        assert.deepEqual(await wire.json(), data);

        // Use another request for literal text
        await new Crazyrequest("/api/demo", {method, cache: false}).fetch("example");

        // Preserve the exact text
        assert.equal(await (send.mock.calls[1].arguments[0] as Request).text(), "example");

        // Check both supported binary mutation methods
        if(method === "post" || method === "put"){

            // Request a compact binary payload
            await new Crazyrequest("/api/demo", {method, requestType: "msgpack", cache: false}).fetch(data);

            // Read the binary request
            const binary = send.mock.calls[2].arguments[0] as Request;

            // Verify binary negotiation
            assert.equal(binary.headers.get("Content-Type"), "application/msgpack");

            // Decode the complete round trip
            assert.deepEqual(MessagePack.parse(new Uint8Array(await binary.arrayBuffer())), data);

        }

    });

}

// Keeps the most recent history values and resolves one-based positions
it("keeps the most recent history values and resolves one-based positions", async() => {

    // Use the same bounded history as application hashes
    const History = (await import("../../../../src/Front/Library/History/History")).default;

    // Create an independent history
    const history = new History();

    // Choose a small bound
    history.setLimit(2);

    // Store an initial version
    history.set("first");

    // Store a numeric value
    history.set(0);

    // Replace the oldest entry
    history.set("latest");

    // Read the most recent value
    assert.equal(history.get(), "latest");

    // Preserve falsy entries
    assert.equal(history.get(2), 0);

    // Report an evicted item as missing
    assert.equal(history.get(3), undefined);

    // Filter previous values by type
    assert.deepEqual(history.getAllPrevious("number"), [0]);

    // Reverse the order without changing storage
    assert.deepEqual(history.getAllPrevious(null, "older"), [0, "latest"]);

    // Ignore negative limits
    history.setLimit(-1);

    // Preserve the previous limit
    assert.equal(history.getLimit(), 2);

    // Disable retention
    history.setLimit(0);

    // Discard retained entries
    assert.deepEqual(history.getAllPrevious(), []);

});

// Use real script loading events to check both cache outcomes
for(const failed of [false, true]){

    // Releases the temporary script URL after a cache load
    it("releases the temporary script URL after a cache load with fallback " + failed, async(context) => {

        // Set registered HTML and CSS
        Object.assign(window.Crazyobject, {
            registerPage: {
                getRegistered: () => ({
                    classReference: {
                        html: "<main>Saved</main>",
                        css: {default: "main {}"},
                    },
                }),
            },
        });

        // Create options for an unloaded script
        const options = {name: "Reports", status: {scriptRegistered: false}} as LoaderPageOptions;

        // Stub only the cache content
        const cache = {fetch: mock.fn(async() => "/* example */")};

        // Capture the previous shared manager
        const previous = Reflect.get(Page, "cache");

        // Use the isolated manager
        Reflect.set(Page, "cache", cache);

        // Restore the manager after the test
        context.after(() => {

            // Release the fixture
            Reflect.set(Page, "cache", previous);

        });

        // Capture URL cleanup
        const revoke = mock.method(URL, "revokeObjectURL");

        // Handle the expected fallback warning
        const warning = mock.method(console, "warn", () => undefined);

        // Start loading from the cache
        const loading = Page.loadScript(options);

        // Wait for the asynchronous cache lookup
        await new Promise(resolve => setImmediate(resolve));

        // Inspect the transient script
        const script = document.querySelector<HTMLScriptElement>("#script-Reports")!;

        // Use a local blob
        assert.match(script.src, /^blob:/);

        // Resolve or reject the cached script
        script.dispatchEvent(new window.Event(failed ? "error" : "load"));

        // Exercise the fallback path
        if(failed){

            // Wait for the replacement script
            await new Promise(resolve => setImmediate(resolve));

            // Locate the replacement
            const fallback = document.querySelector<HTMLScriptElement>("#script-Reports")!;

            // Fetch the original URL with the current version
            assert.equal(fallback.src, "https://toolkit.test/dist/page/app/Reports.test.js");

            // Complete the fallback
            fallback.dispatchEvent(new window.Event("load"));

        }

        // Read the registered page metadata
        const page = await loading;

        // Use the registered view
        assert.equal(page.content, "<main>Saved</main>");

        // Use its stylesheet
        assert.equal(page.style, "main {}");

        // Warn only on a failed script
        assert.equal(warning.mock.callCount(), Number(failed));

        // Release the temporary URL once
        assert.deepEqual(revoke.mock.calls.map(call => call.arguments[0]), [script.src]);

    });

}

// Runs waits and alerts in order and stops after redirection
it("runs waits and alerts in order and stops after redirection", async(context) => {

    // Observe the requested delay
    const delay = context.mock.method(globalThis, "setTimeout", (resolve:() => void) => queueMicrotask(resolve));

    // Record notifications
    const success = mock.fn();

    // Provide an isolated notification handler
    Object.assign(window.Crazyobject, {alert: {success}});

    // Observe browser navigation
    const open = mock.method(window, "open", () => null);

    // Apply the response events
    new Events({_events: [
        {type: "wait", second: 2},
        {type: "alert", message: "Ready", messageType: "success"},
        {type: "redirect", url: "/done", target: "_blank"},
        {type: "alert", message: "Unexpected", messageType: "success"}
    ]});

    // Let the asynchronous event chain settle
    await new Promise(resolve => setImmediate(resolve));

    // Use the actual duration in milliseconds
    assert.equal(delay.mock.calls[0].arguments[1], 2000);

    // Stop after redirection
    assert.equal(success.mock.callCount(), 1);

    // Retain the message and level
    assert.deepEqual(success.mock.calls[0].arguments, [{type: "success", detail: "Ready"}]);

    // Resolve the relative destination
    assert.deepEqual(open.mock.calls[0].arguments, ["https://toolkit.test/done", "_blank"]);

});

// A failed alert should not suppress later notifications
it("continues the response event queue after a driver fails", async() => {

    // Simulate an unavailable widget
    const warning = mock.fn(() => {

        // Report the rendering failure to the loader
        throw new Error("Warning widget unavailable");

    });

    // Record a subsequent message
    const success = mock.fn();

    // Supply independent alert handlers
    Object.assign(window.Crazyobject, {alert: {warning, success}});

    // Run both notifications through the loader
    new Events({_events: [
        {type: "alert", message: "Warning", messageType: "warning"},
        {type: "alert", message: "Saved", messageType: "success"}
    ]});

    // Wait for the promise chain to settle
    await new Promise(resolve => setImmediate(resolve));

    // Avoid retrying the failed widget
    assert.equal(warning.mock.callCount(), 1);

    // Preserve the next message and its level
    assert.deepEqual(success.mock.calls.map(call => call.arguments[0]), [{type: "success", detail: "Saved"}]);

});

// Uses the refreshed build hash in watch mode
it("uses the refreshed build hash in watch mode", async() => {

    // Track the current build
    let hash = "old";

    // Install a watch-mode hash provider
    Object.assign(window.Crazyobject.hash, {isWatch: () => true, get: () => hash, setFromRequest: async() => {

        // Publish the refreshed value
        hash = "latest";

    }});

    // Start loading the new page
    const result = Pageregister.loadAction("Detail");

    // Wait for hash resolution
    await new Promise(resolve => setImmediate(resolve));

    // Find the requested bundle
    const script = document.querySelector<HTMLScriptElement>("#script-Detail")!;

    // Check the URL
    assert.equal(script.src, "https://toolkit.test/dist/page/app/Detail.latest.js");

    // Signal success
    script.dispatchEvent(new window.Event("load"));

    // Complete the action
    assert.deepEqual(await result, {status: true});

});

// Loads standalone actions and rejects a missing script
it("loads standalone actions and rejects a missing script", async() => {

    // Supply the application hash
    Object.assign(window.Crazyobject, {getHash: () => "rev"});

    // Request a page script
    const ready = Crazypage.loadAction("Search", false);

    // Find the script
    const script = document.querySelector<HTMLScriptElement>("script")!;

    // Check the bundle URL
    assert.equal(script.src, "https://toolkit.test/dist/page/app/Search.rev.js");

    // Preserve execution order
    assert.equal(script.async, false);

    // Finish loading
    script.dispatchEvent(new window.Event("load"));

    // Check success
    assert.deepEqual(await ready, {status: true});

    // Start a failing load
    const missing = Crazypage.loadAction("Missing");

    // Report the error
    document.querySelectorAll("script")[1].dispatchEvent(new window.Event("error"));

    // Expose the failed URL
    await assert.rejects(missing, {status: false, message: "Failed to load the script /dist/page/app/Missing.rev.js"});

});

// Resolves a named reload with route arguments
it("resolves a named reload with route arguments", async() => {

    // Respond with a same-document target
    const send = mock.method(globalThis, "fetch", async() => Response.json({results: [{name: "Report", path: "#detail"}]}));

    // Create the current page
    const page = new searchPage();

    // Resolve a named page
    page.redirectByName("Report", {arguments: {id: 42}, mimetype: "json"}, true);

    // Wait for the route lookup
    await new Promise(resolve => setImmediate(resolve));

    // Read the lookup address
    const url = new URL((send.mock.calls[0].arguments[0] as Request).url);

    // Verify the router endpoint
    assert.equal(url.pathname, "/api/v2/Router/filter");

    // Preserve the identifier
    assert.equal(url.searchParams.get("options[arguments][id]"), "42");

    // Navigate to the returned path
    assert.equal(window.location.hash, "#detail");

    // Accept an absolute redirect
    page.redirectTo("https://toolkit.test/#next", true);

    // Apply the new fragment
    assert.equal(window.location.hash, "#next");

});

// Refreshes the build hash from an internal response and ignores opted-out responses
it("refreshes the build hash from an internal response and ignores opted-out responses", async() => {

    // Create a build history
    const hash = new Hash("previous");

    // Provide the hash store
    Object.assign(window.Crazyobject, {hash});

    // Prepare a fresh build response
    const send = mock.method(globalThis, "fetch", async() => Response.json({count: 2}, {headers: {"Crazy-Hash": "fresh"}}));

    // Fetch the current hash
    assert.deepEqual(await hash.setFromRequest(), {count: 2});

    // Check the default endpoint
    assert.equal(new URL((send.mock.calls[0].arguments[0] as Request).url).pathname, "/api/v2/Router/count");

    // Verify the updated value
    assert.equal(hash.get(false), "fresh");

    // Read previous hashes
    assert.deepEqual(hash.getAllFromHistory(), ["previous"]);

    // Change the active build
    hash.set("newer");

    // Ignore an old response
    await new Crazyrequest("/report", {from: "internal", ignoreHash: true}).fetch();

    // Keep the new hash
    assert.equal(hash.get(false), "newer");

});

// Reports themed elements and restores the default page color
it("reports themed elements and restores the default page color", async(context) => {

    // Preserve the previous browser type
    const previous = globalThis.HTMLElement;

    // Use the document's native element class
    globalThis.HTMLElement = window.HTMLElement;

    // Restore the test environment
    context.after(() => globalThis.HTMLElement = previous);

    // Provide a light browser theme
    Object.assign(window, {matchMedia: () => ({matches: false, addEventListener: mock.fn()})});

    // Check the mounted root
    assert.equal(Root.checkEl(), true);

    // Remember the application color
    document.body.dataset.defaultColor = "#123456";

    // Supply a page-specific override
    State.set().page("Report", {_ui: {materialDynamicColors: {source: "#009688"}}});

    // Apply the override
    const result = await Page.applyColorSchema({name: "Report", status: {}});

    // Check the reported status
    assert.equal(result.status?.hasColorApplied, true);

    // Verify the new color
    assert.equal(document.body.dataset.crazyColor, "#009688");

    // Switch to a page without overrides
    await Page.applyColorSchema({name: "Home", status: {}});

    // Restore the default source
    assert.equal(document.body.dataset.crazyColor, "#123456");

    // Remove the root
    Root.getEl().remove();

    // Check the missing root
    assert.equal(Root.checkEl(), false);

    // Report the missing wrapper
    assert.throws(() => Root.getEl(), /crazy-root/);

});

// Uploads form data and keeps the browser-generated boundary
it("uploads form data and keeps the browser-generated boundary", async() => {

    // Prepare a native form
    const data = new FormData();

    // Include a zero value
    data.set("count", "0");

    // Capture the request
    const send = mock.method(globalThis, "fetch", async() => new Response(null, {status: 204}));

    // Submit the form
    await new Crazyrequest("/items", {method: "put", from: "internal"}).fetch(data);

    // Get the native request
    const request = send.mock.calls[0].arguments[0] as Request;

    // Require a generated boundary
    assert.match(request.headers.get("content-type")!, /multipart.*boundary=/);

    // Read back the serialized value
    assert.equal((await request.formData()).get("count"), "0");

});

// Use server-supplied state and reject ambiguous routes before navigation
it("retains route state and rejects a missing page", async() => {

    // Keep navigation local
    const send = mock.method(globalThis, "fetch", async() => Response.json({results: []}));

    // Include the state in the resolution response
    send.mock.mockImplementationOnce(async() => Response.json({
        results: [{path: "/jobs", state: {jobs: [17]}}],
    }));

    // Resolve the page URL
    const route = await Page.loadUrl({name: "Jobs"});

    // Keep state from the route
    assert.deepEqual(route.state, {jobs: [17]});

    // Prevent redundant state loading
    assert.equal(route.status?.hasState, true);

    // Report the requested name for missing pages
    await assert.rejects(Page.loadUrl({name: "Absent"}), /No page corresponding to "Absent"/);

});

// Propagate errors thrown while the browser is inserting a script
it("rejects a script when the browser refuses insertion", async() => {

    // Load the standalone script utility
    const Script = (await import("../../../../src/Front/Library/Loader/Script")).default;

    // Supply the active build
    Object.assign(window.Crazyobject, {getHash: () => "rev"});

    // Simulate the failure before a load event can fire
    mock.method(document.body, "appendChild", () => {

        // Report the same error to either script implementation
        throw new window.DOMException("Insertion failed", "HierarchyRequestError");

    });

    // Surface the original error to component callers
    await assert.rejects(Script.load("/widget.js"), /Insertion failed/);

    // Surface the original error to page callers
    await assert.rejects(Crazypage.loadAction("Jobs"), /Insertion failed/);

});

// A page should keep a single register across successive client-side redirects
it("reuses the router when redirecting to two paths without a reload", async() => {

    // Keep the register's metadata in memory
    mock.method(localforage, "createInstance", () => ({
        ready: async() => undefined,
        getItem: async() => null,
        setItem: async(_key:string, value:unknown) => value,
    }));

    // Return a valid empty route collection
    const request = mock.method(globalThis, "fetch", async() => Response.json({
        results: {config: {Router: {app: []}}},
    }));

    // Observe the paths received by the register
    const redirect = mock.method(Pageregister.prototype, "redirect", () => undefined);

    // Observe registration before resolving the request
    const ready = new Promise<Event>(resolve => document.addEventListener("routerReady", resolve, {once: true}));

    // Start on a single page instance
    const page = new searchPage();

    // Follow two paths during registration
    page.redirectTo("/reports");

    // Include a filter in the second path
    page.redirectTo("/reports?active=1");

    // Wait for the real cache initialization
    await ready;

    // Load the register only once
    assert.equal(request.mock.callCount(), 1);

    // Send both original paths to the same register
    assert.deepEqual(redirect.mock.calls.map(call => call.arguments[0]), ["/reports", "/reports?active=1"]);

    // Verify that the receiver was reused
    assert.equal(redirect.mock.calls[0].this, redirect.mock.calls[1].this);

});

// Keep post-render work pending while the document is still loading
it("starts the page hooks in order when the DOM becomes ready", async() => {

    // Override the read-only browser state during the fixture
    Object.defineProperty(document, "readyState", {configurable: true, value: "loading"});

    // Observe the named route handed to the loader
    const detail = mock.method(Page, "loadPageDetail", async(options:LoaderPageOptions) => options);

    // Stub the stages unrelated to document readiness
    for(const stage of [
        "loadPreAction", "loadPageCacheManager", "loadScript", "loadUrl", "openNewTab",
        "loadPageState", "updateUrl", "updateTitle", "cleanPotentialExisitingPartials", "loadStyle",
        "loadContent", "registerInHistory",
    ] as const)

        // Preserve the current navigation options
        mock.method(Page, stage, async(options:LoaderPageOptions) => options);

    // Record the order of post-render actions
    const observed:string[] = [];

    // Specify the expected initialization sequence
    const stages = ["applyColorSchema", "scanPartials", "loadOnReadyScript", "loadPostAction", "setCurrentPage"] as const;

    // Observe the real promise chain
    for(const stage of stages)

        // Track the current step
        mock.method(Page, stage, async(options:LoaderPageOptions) => {

            // Carry forward the page options
            const result = options;

            // Record the stage
            observed.push(stage);

            // Return the same page
            return result;

        });

    // Start a named client-side navigation with a route argument
    const page = new searchPage();

    // Forward route arguments to the real page loader
    page.redirectByName("Jobs", {arguments: {id: 42}, mimetype: "json"});

    // Let the pre-render queue drain
    await new Promise(resolve => setImmediate(resolve));

    // Do not mount against an incomplete DOM
    assert.deepEqual(observed, []);

    // Keep the route name and arguments through the loader
    assert.deepEqual(detail.mock.calls[0].arguments[0], {
        name: "Jobs",
        arguments: {id: 42},
    });

    // Complete parsing
    document.dispatchEvent(new window.Event("DOMContentLoaded"));

    // Flush the remaining stages
    await new Promise(resolve => setImmediate(resolve));

    // Preserve hook order
    assert.deepEqual(observed, stages);

});

// Navigate to a fragment in the active tab
it("handles an explicit same-document redirect without a new tab", async() => {

    // Observe external navigation
    const open = mock.method(window, "open", () => null);

    // Use the current document
    new Events({_events: [{type: "redirect", url: "#details"}]});

    // Allow response events to run
    await new Promise(resolve => setImmediate(resolve));

    // Apply the target to this tab
    assert.equal(window.location.hash, "#details");

    // Avoid a second browser tab
    assert.equal(open.mock.callCount(), 0);

});

// Report a failed partial before mounting its content
it("reports an asynchronous partial error and skips the mount", async() => {

    // Capture the diagnostic
    const log = mock.method(console, "error", () => undefined);

    // Preserve the original error
    const error = new Error("Missing partial data");

    // Reject the pre-action before the script stage
    await new Partial({name: "Summary", preAction: () => Promise.reject(error)});

    // Surface the original exception
    assert.deepEqual(log.mock.calls[0].arguments, [error]);

    // Leave the previous page intact
    assert.equal(Root.getEl().textContent, "Loading");

});

// Avoid requesting a malformed filename without a build identifier
it("rejects a page registration with no cached or embedded build hash", () => {

    // Simulate an initial document with no published hash
    document.querySelector('meta[name="application-hash"]')?.remove();

    // Disable watch-mode refresh
    Object.assign(window.Crazyobject.hash, {isWatch: () => false, get: () => ""});

    // Stop before appending the script
    assert.throws(() => Pageregister.loadAction("MissingHash"), /Hash is empty/);

    // Leave the document untouched
    assert.equal(document.querySelector("#script-MissingHash"), null);

});

// Reapply the theme when the operating system switches appearance
it("updates the material palette on a matching dark mode event", async() => {

    // Load the theme bridge
    const Crazycolor = (await import("../../../../src/Front/Library/Crazycolor")).default;

    // Capture the registered media listeners
    const addEventListener = mock.fn();

    // Start in light mode
    let matches = false;

    // Simulate the browser preference
    Object.assign(window, {matchMedia: () => ({matches, addEventListener})});

    // An empty fragment has no themed descendants
    assert.equal(Crazycolor.scanCrazyColor(document.createElement("section")), null);

    // Apply the initial palette
    new Crazycolor("#123456").applyTheme();

    // Record a primary color
    const primary = () => document.body.style.getPropertyValue("--md-sys-color-primary");

    // Save the light value
    const light = primary();

    // Check that styles were applied
    assert.ok(light);

    // Switch to dark mode
    matches = true;

    // Notify the listener
    addEventListener.mock.calls[0].arguments[1]({matches});

    // Reflect the preference without reloading the document
    assert.notEqual(primary(), light);

    // Switch the operating system back to light mode
    matches = false;

    // Notify the matching light-mode listener
    addEventListener.mock.calls[1].arguments[1]({matches: true});

    // Restore the original palette
    assert.equal(primary(), light);

});

// Resume a navigation after its visible changes and hooks have already run
it("preserves completed page stages and initializes the remaining status flags", async() => {

    // Track hooks that must not run a second time
    const replay = mock.fn();

    // Supply the page state restored by a previous navigation
    const options = await Page.loadPageDetail({
        name: "Reports",
        url: new URL("https://toolkit.test/reports"),
        status: {
            preActionExecuted: true,
            urlUpdated: true,
            titleUpdated: true,
            contentLoaded: true,
            partialsScanned: true,
            historyRegistered: true,
            onReadyExecuted: true,
            postActionExecuted: true,
        },
        preAction: replay,
        content: replay,
        scriptLoaded: searchPage,
        postAction: replay,
    });

    // Initialize missing flags without clearing completed ones
    assert.equal(options.status?.hasState, false);

    // Check that already completed stages return the same navigation
    for(const stage of [
        Page.loadPreAction, Page.updateUrl, Page.updateTitle, Page.loadContent,
        Page.scanPartials, Page.registerInHistory, Page.loadOnReadyScript, Page.loadPostAction,
    ]){

        // Preserve the original options object
        assert.equal(await stage(options), options);

    }

    // Avoid re-running hooks and template generation
    assert.equal(replay.mock.callCount(), 0);

    // Leave the active route unchanged
    assert.equal(window.location.pathname, "/");

    // Preserve the current title
    assert.equal(document.title, "");

    // Skip duplicate page instantiation
    assert.equal(options.scriptRunning, undefined);

});

// Use fallback metadata when the page state or route is unavailable
it("uses the page name as a fallback title and records anonymous history without state", async() => {

    // Use the route name in the absence of title metadata
    await Page.updateTitle({name: "Reports"});

    // Keep the tab identifiable
    assert.equal(document.title, "Reports");

    // Capture history registrations
    const register = mock.fn();

    // Install the browser history service
    Object.assign(window.Crazyobject, {historyPage: {register}});

    // Register a page that has no route
    await Page.registerInHistory({});

    // Store an empty address
    assert.equal(register.mock.calls[0].arguments[0].href, "");

    // Avoid borrowing the state of a named route
    assert.equal(register.mock.calls[0].arguments[0].state, null);

});

// Keep only page-declared query fields when reloading the current path
it("filters the current query when loading state for a page without a supplied query", async() => {

    /**
     * Filtered Search
     *
     * Restrict state requests to the declared search key.
     */
    class filteredSearch extends searchPage {

        /** @var queryParameters Query keys used in page state */
        public static readonly queryParameters = ["search"];

    }

    // Simulate a shared search URL with unrelated tracking metadata
    window.history.replaceState({}, "", "/reports?search=blue&tracking=42#chart");

    // Capture the state request without issuing a network call
    const send = mock.method(globalThis, "fetch", async() => Response.json({search: "blue"}));

    // Supply the current route without query or fragment
    await Page.loadPageState({name: "Reports", url: new URL("https://toolkit.test/reports"), scriptLoaded: filteredSearch});

    // Inspect the page-state request
    const url = new URL((send.mock.calls[0].arguments[0] as Request).url);

    // Forward only the declared filter and state marker
    assert.deepEqual(Object.fromEntries(url.searchParams), {search: "blue", catch_state: "true"});

    // Keep browser-only metadata on the current document
    assert.equal(window.location.hash, "#chart");

});

// Abort a pending state replacement when the response redirects the current tab
it("keeps the existing page state when a response redirects to a URL", async() => {

    // Save the state of the mounted page
    State.set().page("Reports", {search: "blue"});

    // Redirect within the document to avoid external navigation
    mock.method(globalThis, "fetch", async() => Response.json({_events: [{type: "redirect", url: "#login"}]}));

    // Cancel the attempted state replacement
    await assert.rejects(Page.loadPageState({name: "Reports", url: new URL("https://toolkit.test/reports")}));

    // Honor the redirect
    assert.equal(window.location.hash, "#login");

    // Retain the previous state
    assert.equal(State.get().page("Reports").search, "blue");

});

// Surface errors from a failed navigation instead of continuing to render
it("reports a rejected pre-action through the page loader", async() => {

    // Prepare the application error
    const failure = new Error("Cannot prepare the report");

    // Capture the diagnostic
    const report = mock.method(console, "error", () => {});

    // Stop before fetching any page state
    await new Page({name: "Reports", preAction: () => {

        // Abort the navigation
        throw failure;

    }});

    // Preserve the original error
    assert.deepEqual(report.mock.calls.map(call => call.arguments), [[failure]]);

});

// Support pages initialized outside the route loader
it("returns the fetched state without requiring loader options", async() => {

    // Supply a fresh response
    mock.method(globalThis, "fetch", async() => Response.json({items: [1, 2]}));

    // Create a standalone page
    const page = new searchPage();

    // Return the state to the caller
    assert.deepEqual(await page.getPageState(), {items: [1, 2]});

    // Leave loader state uninitialized
    assert.equal(page.options, null);

});

// Reject invalid bundles without requesting a script
for(const scenario of ["missing application", "empty legacy hash", "missing hash service", "empty current hash"]){

    // Verify each unavailable hash source independently
    it("rejects a standalone action with an unavailable build hash (" + scenario + ")", async() => {

        // Prepare the selected application state
        if(scenario === "missing application")

            // Simulate a request before the framework starts
            Reflect.deleteProperty(window, "Crazyobject");

        else if(scenario === "empty legacy hash")

            // Retain the legacy getter's precedence
            Object.assign(window.Crazyobject, {getHash: () => ""});

        else if(scenario === "missing hash service")

            // Remove the current hash service during startup
            Reflect.deleteProperty(window.Crazyobject, "hash");

        else

            // Reproduce a service without a known build
            Object.assign(window.Crazyobject.hash, {get: () => null});

        // Start the standalone action
        const action = Crazypage.loadAction("MissingHash");

        // Refuse to insert a script with a malformed URL
        assert.equal(document.querySelector("script"), null);

        // Report the missing hash through the promise
        await assert.rejects(action, /build hash/i);

    });

}

// Support the hash service exposed by the current application
it("loads a standalone action with the current build hash", async() => {

    // Start the action with the installed hash service
    const action = Crazypage.loadAction("Current");

    // Find the requested page script
    const script = document.querySelector("script")!;

    // Include the current build identifier
    assert.equal(script.src, "https://toolkit.test/dist/page/app/Current.test.js");

    // Complete the request in the isolated document
    script.dispatchEvent(new window.Event("load"));

    // Preserve the loader response
    assert.deepEqual(await action, {status: true});

});

// Keep failed reloads on the active page
it("reports an unresolved named reload without redirecting", async() => {

    // Return no matching routes
    mock.method(globalThis, "fetch", async() => Response.json({results: []}));

    // Observe the application diagnostic
    const report = mock.method(console, "error", () => {});

    // Attempt a full reload
    const result = new searchPage().redirectByName("Missing", {mimetype: "json"}, true);

    // Keep the public fire-and-forget contract
    assert.equal(result, undefined);

    // Allow route processing to finish
    await new Promise(resolve => setImmediate(resolve));

    // Report the route name once
    assert.equal(report.mock.callCount(), 1);

    // Identify the missing route
    assert.match(report.mock.calls[0].arguments[0].message, /No page corresponding to "Missing"/);

    // Preserve the active page
    assert.equal(window.location.href, "https://toolkit.test/");

});

// Keep failed requests out of the browser's unhandled promise queue
it("reports the original network failure for a named reload", async() => {

    // Prepare a failing router request
    const failure = new Error("Offline");

    // Simulate transport failure
    mock.method(globalThis, "fetch", async() => Promise.reject(failure));

    // Capture the original error
    const report = mock.method(console, "error", () => {});

    // Resolve the named destination
    new searchPage().redirectByName("Reports", {mimetype: "json"}, true);

    // Wait for the failed request
    await new Promise(resolve => setImmediate(resolve));

    // Preserve the transport diagnostic
    assert.deepEqual(report.mock.calls.map(call => call.arguments), [[failure]]);

    // Preserve the active page
    assert.equal(window.location.href, "https://toolkit.test/");

});
