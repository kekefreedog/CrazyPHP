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
import Partial from "../../../../src/Front/Library/Loader/Partial";
import Crazypage from "../../../../src/Front/Library/Crazypage";
import Page from "../../../../src/Front/Library/Loader/Page";
import {afterEach, beforeEach, it, mock} from "node:test";
import State from "../../../../src/Front/Library/State";
import assert from "node:assert/strict";
import {JSDOM} from "jsdom";

/** @var dom Isolated browser document */
let dom:JSDOM;

/** @var originalWindow Existing browser global */
const originalWindow = globalThis.window;

/** @var originalDocument Existing document global */
const originalDocument = globalThis.document;

/** Browser globals used by the DOM renderer */
const originalDom = {DOMParser: globalThis.DOMParser, Node: globalThis.Node};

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
    Object.assign(globalThis, {DOMParser: dom.window.DOMParser, Node: dom.window.Node});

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
