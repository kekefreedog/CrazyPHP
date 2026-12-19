/**
 * Pageregister Test
 *
 * Regression tests for the deprecated page register: router loading
 * failures, page replacement without a root and internal page loading.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import Pageregister from "../../../src/Front/Library/Pageregister";
import Crazypage from "../../../src/Front/Library/Crazypage";
import {afterEach, beforeEach, describe, it, mock} from "node:test";
import {spawnSync} from "node:child_process";
import assert from "node:assert/strict";
import localforage from "localforage";
import {JSDOM} from "jsdom";

/** @var dom Isolated browser document */
let dom:JSDOM;

/** @var storage In-memory router cache */
let storage:Map<string, unknown>;

/** @var originalGlobals Browser globals replaced by each test */
const originalGlobals = {
    window: globalThis.window,
    document: globalThis.document,
    CustomEvent: globalThis.CustomEvent,
    DOMParser: globalThis.DOMParser,
    Request: globalThis.Request,
};

/** @var originalRequest Native request constructor */
const originalRequest = globalThis.Request;

/** @var routes Router collection returned by the server */
const routes = [{name: "Start"}, {name: "Reports"}];

/**
 * Check Router Failure
 *
 * Isolate errors from fire-and-forget callbacks without changing test runner listeners.
 *
 * @param scenario Failing browser operation
 * @param diagnostic Expected rejection
 * @returns {void}
 */
function checkFailure(scenario:string, diagnostic:RegExp):void {

    // Run the failing operation in a separate Node process
    const child = spawnSync(process.execPath, [
        "--import", "tsx", "--unhandled-rejections=strict",
        "tests/Front/Library/fixtures/RouterFailure.ts", scenario,
    ], {encoding: "utf8", timeout: 15000});

    // Report unexpected timeouts or startup failures
    assert.ifError(child.error);

    // Check that Node surfaced the rejection
    assert.equal(child.status, 1, child.stderr);

    // Verify the exact router error
    assert.match(child.stderr, diagnostic);

}

/**
 * Wait For Router Ready
 *
 * @returns {Promise<CustomEvent>} Next routerReady event
 */
const waitForRouterReady = ():Promise<CustomEvent> => new Promise(resolve => document.addEventListener("routerReady", event => resolve(event as CustomEvent), {once: true}));

// Prepare a clean browser document and storage for each test
beforeEach(() => {

    // Create the document
    dom = new JSDOM('<head></head><body><div id="crazy-root">Start</div></body>', {url: "https://toolkit.test/start"});

    // Install browser globals
    Object.assign(globalThis, {
        window: dom.window,
        document: dom.window.document,
        CustomEvent: dom.window.CustomEvent,
        DOMParser: dom.window.DOMParser,
    });

    // Resolve relative requests against the document
    globalThis.Request = class extends originalRequest {

        /**
         * Resolve request input against the document URL.
         */
        public constructor(input:RequestInfo|URL, init?:RequestInit){

            // Construct the browser-style request
            super(typeof input === "string" ? new URL(input, window.location.href) : input, init);

        }

    };

    // Prepare the cached routes
    storage = new Map<string, unknown>([["dateUpdated", "2026-01-01T00:00:00Z"], ["app", routes]]);

    // Restrict the cache to this test
    mock.method(localforage, "createInstance", () => ({
        ready: async() => undefined,
        getItem: async(key:string) => storage.get(key) ?? null,
        setItem: async(key:string, value:unknown) => {

            // Persist value
            storage.set(key, value);

            // Return result
            return value;

        },
    }));

    // Silence the register's diagnostic output
    mock.method(console, "log", () => undefined);

});

// Restore globals
afterEach(() => {

    // Restore mocks
    mock.restoreAll();

    // Close the document
    dom.window.close();

    // Restore globals
    Object.assign(globalThis, originalGlobals);

});

// Verify router loading and page replacement
describe("Pageregister router loading", () => {

    // Surface router load failures
    it("rejects with the response status when the router cannot be loaded", () => {

        // Check the asynchronous error outside the parent process
        checkFailure("routes", /Error when loading config router : Service Unavailable\(503\)/);

    });

    // Swap pages when the root is missing
    it("replaces the page without rendering when the document has no crazy-root", async() => {

        // Answer with cached routes
        mock.method(globalThis, "fetch", async() => new Response(null, {status: 304}));

        // Define the initial page
        class startPage {

            /** Route name */
            public static readonly className = "Start";

            /** No scoped stylesheet */
            public static readonly css = null;

        }

        // Define the next page
        class reportsPage {

            /** Route name */
            public static readonly className = "Reports";

            /** No scoped stylesheet */
            public static readonly css = null;

            /** Page content */
            public static readonly html = () => '<main id="crazy-root">Reports</main>';

        }

        // Remove the application root
        document.getElementById("crazy-root")!.remove();

        // Keep a stale page style
        document.head.innerHTML = '<style specific-to-page="Old"></style>';

        // Observe readiness
        const ready = waitForRouterReady();

        // Start the register
        const register = new Pageregister();

        // Register the first page
        register.register(startPage as unknown as typeof Crazypage);

        // Register the second page
        register.register(reportsPage as unknown as typeof Crazypage);

        // Wait for the routes
        await ready;

        // Mount the latest page
        assert.ok(register.getCurrent() instanceof reportsPage);

        // Remove the previous page style without installing a new one
        assert.equal(document.querySelectorAll("[specific-to-page]").length, 0);

        // Do not create a root from the page HTML
        assert.equal(document.getElementById("crazy-root"), null);

    });

    // Ignore incomplete router events
    it("ignores router events without a route list or for pages without a class name", async() => {

        // Answer with cached routes
        mock.method(globalThis, "fetch", async() => new Response(null, {status: 304}));

        // Define a page without metadata
        class anonymousPage {}

        // Start the register
        const register = new Pageregister();

        // Register the page
        register.register(anonymousPage as unknown as typeof Crazypage);

        // Dispatch an event without route data
        document.dispatchEvent(new CustomEvent("routerReady", {detail: null}));

        // Wait for the constructor's own event
        await waitForRouterReady();

        // Keep the page unmounted
        assert.equal(register.getCurrent(), null);

        // Keep the router actions empty
        assert.deepEqual(register.routerAction, []);

    });

});

// Verify navigation helpers
describe("Pageregister navigation helpers", () => {

    // Keep redirects request-free
    it("prepares a redirect without sending the disabled lookup request", async() => {

        // Count network access
        const send = mock.method(globalThis, "fetch", async() => new Response(null, {status: 304}));

        // Start the register
        const register = new Pageregister();

        // Wait for the constructor's own event
        await waitForRouterReady();

        // Read the initial cache lookup count
        const before = send.mock.callCount();

        // Redirect to the default path
        assert.equal(register.redirect(), undefined);

        // Redirect to a custom path
        register.redirect("/reports");

        // Log the requested paths
        assert.deepEqual((console.log as unknown as ReturnType<typeof mock.fn>).mock.calls.slice(-2).map(call => call.arguments[0]), ["/", "/reports"]);

        // Do not send another request
        assert.equal(send.mock.callCount(), before);

    });

    // Keep setCurrent as a no-op
    it("accepts empty and named current page requests without side effects", async() => {

        // Answer with cached routes
        mock.method(globalThis, "fetch", async() => new Response(null, {status: 304}));

        // Start the register
        const register = new Pageregister();

        // Wait for the constructor's own event
        await waitForRouterReady();

        // Ignore an empty name
        assert.equal(register.setCurrent(), undefined);

        // Ignore a named page
        assert.equal(register.setCurrent("Reports"), undefined);

        // Keep the current page
        assert.equal(register.getCurrent(), null);

    });

    // Reuse loaded page actions
    it("only updates the URL for a page already in the router actions", async() => {

        // Answer with cached routes
        mock.method(globalThis, "fetch", async() => new Response(null, {status: 304}));

        // Detect action loading
        const load = mock.method(Crazypage, "loadAction", async() => ({status: true}));

        // Start the register
        const register = new Pageregister();

        // Wait for the constructor's own event
        await waitForRouterReady();

        // Mark the page as loaded
        register.routerAction["Reports"] = {instance: null, file: "", date: new Date()};

        // Navigate internally
        register.loadInternalPage({name: "Reports", path: "/reports?view=list"} as RouterResponseSchema);

        // Update the URL
        assert.equal(window.location.pathname + window.location.search, "/reports?view=list");

        // Reuse the loaded action
        assert.equal(load.mock.callCount(), 0);

    });

    // Load unknown page actions on demand
    it("loads a missing page action and dispatches the cached routes", async() => {

        // Answer with cached routes
        mock.method(globalThis, "fetch", async() => new Response(null, {status: 304}));

        // Load the action successfully
        const load = mock.method(Crazypage, "loadAction", async() => ({status: true}));

        // Start the register
        const register = new Pageregister();

        // Wait for the constructor's own event
        await waitForRouterReady();

        // Observe the navigation event
        const ready = waitForRouterReady();

        // Navigate internally
        register.loadInternalPage({name: "Reports", path: "/reports"} as RouterResponseSchema);

        // Read the event
        const event = await ready;

        // Load the requested action
        assert.deepEqual(load.mock.calls[0].arguments, ["Reports"]);

        // Dispatch the cached routes
        assert.deepEqual(event.detail, routes);

        // Update the URL
        assert.equal(window.location.pathname, "/reports");

    });

    // Surface action load failures
    it("rejects when the missing page action fails to load", () => {

        // Check the asynchronous error outside the parent process
        checkFailure("action", /Failed to load action of page/);

    });

    // Skip action loading for unnamed routes
    it("updates the URL without loading an action for an unnamed route", async() => {

        // Answer with cached routes
        mock.method(globalThis, "fetch", async() => new Response(null, {status: 304}));

        // Detect action loading
        const load = mock.method(Crazypage, "loadAction", async() => ({status: true}));

        // Start the register
        const register = new Pageregister();

        // Wait for the constructor's own event
        await waitForRouterReady();

        // Navigate without a name
        register.loadInternalPage({name: "", path: "/anonymous"} as RouterResponseSchema);

        // Skip action loading
        assert.equal(load.mock.callCount(), 0);

        // Update the URL
        assert.equal(window.location.pathname, "/anonymous");

    });

});
