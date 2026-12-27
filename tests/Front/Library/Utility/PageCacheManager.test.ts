/**
 * Page Cache Manager Test
 *
 * Exercise page version replacement, background purges and script loading.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import PageCacheManager from "../../../../src/Front/Library/Utility/PageCacheManager";
import LoaderScript from "../../../../src/Front/Library/Loader/Script";
import Hash from "../../../../src/Front/Library/Utility/Hash";
import Page from "../../../../src/Front/Library/Loader/Page";
import {afterEach, beforeEach, it, mock} from "node:test";
import assert from "node:assert/strict";
import localforage from "localforage";
import {JSDOM} from "jsdom";

/** Active and retired page cache namespaces */
const CACHE_NAME = "MyCrazyApp-PageCache";

/** Storage marker shared across manager instances */
const MARKER_KEY = "crazy-page-cache-hash";

/** Original browser global */
const originalWindow = globalThis.window;

/** Isolated browser document */
let dom:JSDOM;

/** Cached responses in insertion order */
const entries = new Map<string, Response>();

/** Existing CacheStorage namespaces */
const namespaces = new Set<string>();

/** Minimal browser cache that consumes a response body on put */
const cache = {
    keys: async () => Array.from(entries.keys(), url => new Request(url)),
    match: async (request:Request) => entries.get(request.url)?.clone(),
    delete: async (request:Request) => entries.delete(request.url),
    put: async (request:Request, response:Response) => {

        // Consume the response as a browser cache would
        const body = await response.text();

        // Store a readable response
        entries.set(request.url, new Response(body, response));

    },
};

/** Dedicated localforage records */
const records = new Map<string, {hash:string, content:string}>();

/** Minimal localforage instance */
const store = {
    getItem: async (key:string) => records.get(key) ?? null,
    setItem: async (key:string, value:{hash:string, content:string}) => records.set(key, value),
    removeItem: async (key:string) => records.delete(key),
    clear: async () => records.clear(),
    iterate: async (visit:(value:{hash:string, content:string}, key:string) => void) => records.forEach(visit),
};

/** Background tasks scheduled by the manager */
const idle:Array<() => Promise<void>> = [];

/** Persisted hash marker */
const markers = new Map<string, string>();

// Install a fresh browser for each test
beforeEach(() => {

    // Start on a nested application route
    dom = new JSDOM("", {url: "https://toolkit.test/projects/list/"});

    // Install the browser window
    globalThis.window = dom.window as unknown as Window & typeof globalThis;

    // Reset the active cache
    entries.clear();

    // Reset cache namespaces
    namespaces.clear();

    // Register the active namespace
    namespaces.add(CACHE_NAME);

    // Reset fallback records
    records.clear();

    // Reset scheduled cleanup
    idle.length = 0;

    // Reset the stored marker
    markers.clear();

    // Capture idle callbacks without a timing dependency
    Object.defineProperty(window, "requestIdleCallback", {configurable: true, value: (run:() => Promise<void>) => idle.push(run)});

    // Expose an inspectable persistent marker
    Object.defineProperty(window, "localStorage", {
        configurable: true,
        value: {getItem: (key:string) => markers.get(key) ?? null, setItem: (key:string, value:string) => markers.set(key, value)},
    });

    // Install the page cache namespace and its enumeration methods
    Object.defineProperty(window, "caches", {
        configurable: true,
        value: {
            open: async () => cache,
            keys: async () => Array.from(namespaces),
            delete: async (name:string) => namespaces.delete(name),
        },
    });

});

// Restore the environment after each test
afterEach(() => {

    // Restore mocked browser and library methods
    mock.restoreAll();

    // Release the browser document
    dom.window.close();

    // Restore the original browser global
    globalThis.window = originalWindow;

});

/**
 * Install Localforage
 *
 * Exercise the automatic fallback with the shared default store instrumented.
 */
function installLocalforage(){

    // Capture the options used for the dedicated instance
    const result = mock.method(localforage, "createInstance", () => store);

    // Simulate a browser without CacheStorage
    Object.defineProperty(window, "caches", {value: undefined});

    // Return the instance factory spy
    return result;

}

// Exercise exact matching with the longer page name inserted first
it("gets and deletes Project without matching ProjectCrew or URL query strings", async () => {

    // Create the page manager
    const manager = new PageCacheManager();

    // Seed a request containing a misleading query string
    entries.set("https://toolkit.test/other?page-cache-Project-aaaaaa", new Response("other"));

    // Store the longer page name first
    await manager.set("ProjectCrew", "aaaaaa", "crew");

    // Verify that a prefix alone cannot produce a hit
    assert.equal(await manager.get("Project"), null);

    // Store the exact page
    await manager.set("Project", "bbbbbb", "project");

    // Read the exact page
    assert.equal(await manager.get("Project"), "project");

    // Delete the exact page
    await manager.delete("Project");

    // Verify the exact page was removed
    assert.equal(await manager.get("Project"), null);

    // Verify both unrelated entries survived
    assert.equal(entries.size, 2);

    // Verify the sibling still contains its own script
    assert.equal(await manager.get("ProjectCrew"), "crew");

});

// Exercise both publication paths under overlapping writes
it("replaces a page on set and fetch and reuses the downloaded version", async () => {

    // Create the page manager
    const manager = new PageCacheManager();

    // Publish successive versions without waiting between calls
    await Promise.all([manager.set("Project", "aaaaaa", "one"), manager.set("Project", "bbbbbb", "two")]);

    // Verify the later write survived
    assert.equal(await manager.get("Project"), "two");

    // Verify the old version was removed
    assert.equal(await manager.has("Project", "aaaaaa"), false);

    // Supply the next build
    const download = mock.method(globalThis, "fetch", async () => new Response("three"));

    // Download the next version
    assert.equal(await manager.fetch("/dist/page/app/Project.cccccc.js"), "three");

    // Read the next version again
    assert.equal(await manager.fetch("/dist/page/app/Project.cccccc.js"), "three");

    // Verify there was only one network fetch
    assert.equal(download.mock.callCount(), 1);

    // Verify the store contains only the latest canonical request
    assert.deepEqual([...entries.keys()], ["https://toolkit.test/page-cache-Project-cccccc"]);

});

// Exercise cleanup of existing users' page entries and retired namespaces
it("counts stale pages, including legacy relative keys, and deletes retired page caches", async () => {

    // Create the page manager
    const manager = new PageCacheManager();

    // Seed a legacy request created under a nested route
    entries.set("https://toolkit.test/en/page-cache-Project-aaaaaa", new Response("old"));

    // Seed a stale sibling
    await manager.set("ProjectCrew", "bbbbbb", "crew");

    // Seed a current page
    await manager.set("Home", "cccccc", "home");

    // Seed a malformed key in the active namespace
    entries.set("https://toolkit.test/page-cache-Home-bad", new Response("unrelated"));

    // Include a retired page namespace
    namespaces.add(CACHE_NAME + "-v1");

    // Include another application's cache
    namespaces.add("MyCrazyApp-Assets");

    // Verify only stale page entries count toward the purge
    assert.equal(await manager.purgeStale("cccccc"), 2);

    // Verify the purge is idempotent
    assert.equal(await manager.purgeStale("cccccc"), 0);

    // Verify the current version survived
    assert.equal(await manager.has("Home", "cccccc"), true);

    // Verify malformed keys were skipped
    assert.equal(entries.size, 2);

    // Verify only the retired namespace was deleted
    assert.deepEqual([...namespaces], [CACHE_NAME, "MyCrazyApp-Assets"]);

});

// Protect the dedicated fallback against caching HTTP errors
it("leaves a non-ok localforage response uncached and retries on the next visit", async () => {

    // Select the fallback backend
    installLocalforage();

    // Create the page manager
    const manager = new PageCacheManager();

    // Supply a successful response after the initial error
    const download = mock.method(globalThis, "fetch", async () => new Response("script"));

    // Fail the first download
    download.mock.mockImplementationOnce(async () => new Response("error page", {status: 404}));

    // Verify the loader can fall back after an HTTP error
    assert.equal(await manager.fetch("/Project.aaaaaa.js"), null);

    // Verify the error body was discarded
    assert.equal(records.size, 0);

    // Fetch the script successfully
    assert.equal(await manager.fetch("/Project.aaaaaa.js"), "script");

    // Read the cached script
    assert.equal(await manager.fetch("/Project.aaaaaa.js"), "script");

    // Verify the successful response was reused
    assert.equal(download.mock.callCount(), 2);

});

// Check fallback store ownership and hash-based pruning
it("purges stored hashes and clears only the dedicated localforage instance", async () => {

    // Capture the dedicated instance configuration
    const create = installLocalforage();

    // Observe any attempt to reconfigure the shared store
    const configure = mock.method(localforage, "config", () => true);

    // Observe any attempt to clear the shared store
    const clear = mock.method(localforage, "clear", async () => undefined);

    // Create the fallback manager
    const manager = new PageCacheManager();

    // Verify the selected backend
    assert.equal(manager.getMode(), "localforage");

    // Verify the dedicated database and store names
    assert.deepEqual(create.mock.calls[0].arguments, [{name: "crazy-page-cache", storeName: "page_cache"}]);

    // Seed a stale page
    await manager.set("Project", "aaaaaa", "old");

    // Seed a current sibling
    await manager.set("ProjectCrew", "bbbbbb", "crew");

    // Verify the purge count
    assert.equal(await manager.purgeStale("bbbbbb"), 1);

    // Verify the current script survived
    assert.equal(await manager.get("ProjectCrew"), "crew");

    // Clear the dedicated store
    await manager.deleteAll();

    // Verify the page records were cleared
    assert.equal(records.size, 0);

    // Verify the shared store was never cleared
    assert.equal(clear.mock.callCount(), 0);

    // Verify the shared configuration was never changed
    assert.equal(configure.mock.callCount(), 0);

});

// Exercise quota recovery using a consumed response on the first attempt
it("purges for quota and retries cache.put once with a fresh body", async () => {

    // Create the page manager
    const manager = new PageCacheManager();

    // Seed a stale page whose removal can free space
    await manager.set("Home", "aaaaaa", "old");

    // Observe write attempts
    const put = mock.method(cache, "put");

    // Fail after consuming the first response
    put.mock.mockImplementationOnce(async (request:Request, response:Response) => {

        // Consume the first body before the failed write
        await response.text();

        // Simulate a browser quota error
        throw new DOMException("Full", "QuotaExceededError");

    });

    // Supply the current build
    mock.method(globalThis, "fetch", async () => new Response("new"));

    // Verify the caller receives the downloaded script
    assert.equal(await manager.fetch("/Project.bbbbbb.js"), "new");

    // Verify there was one retry
    assert.equal(put.mock.callCount(), 2);

    // Verify quota reclamation removed another page's stale data
    assert.equal(await manager.get("Home"), null);

    // Verify the retry stored the complete script
    assert.equal(await manager.get("Project"), "new");

});

// Protect the previous version from ordinary storage failures
it("keeps the previous version when publication fails", async () => {

    // Create the page manager
    const manager = new PageCacheManager();

    // Seed the last working version
    await manager.set("Project", "aaaaaa", "old");

    // Reject the new version without reporting a quota error
    const put = mock.method(cache, "put", async () => Promise.reject(new Error("Unavailable")));

    // Observe the storage warning
    const warn = mock.method(console, "warn", () => undefined);

    // Attempt publication
    await manager.set("Project", "bbbbbb", "new");

    // Verify ordinary storage errors are not retried
    assert.equal(put.mock.callCount(), 1);

    // Verify the old version remains readable
    assert.equal(await manager.get("Project"), "old");

    // Verify the write failure was reported
    assert.equal(warn.mock.callCount(), 1);

});

// Protect navigation when quota recovery cannot free enough space
it("returns the download after two failed localforage writes", async () => {

    // Select the fallback backend
    installLocalforage();

    // Create the page manager
    const manager = new PageCacheManager();

    // Reject every write with the browser's quota error name
    const write = mock.method(store, "setItem", async () => Promise.reject({name: "QuotaExceededError"}));

    // Observe the cache warning
    const warn = mock.method(console, "warn", () => undefined);

    // Supply a valid script
    mock.method(globalThis, "fetch", async () => new Response("script"));

    // Verify navigation still receives the script
    assert.equal(await manager.fetch("/Project.bbbbbb.js"), "script");

    // Verify the retry limit
    assert.equal(write.mock.callCount(), 2);

    // Verify the final failure was reported
    assert.equal(warn.mock.callCount(), 1);

    // Verify the failure left the store empty
    assert.equal(records.size, 0);

});

// Exercise real Hash.set notifications with watch mode enabled
it("schedules the initial and changed hashes once and drops late downloads from older builds", async () => {

    // Prepare the initial build before the manager exists
    const hash = new Hash("aaaaaa");

    // Enable watch behavior without making a real hash request
    mock.method(hash, "isWatch", () => true);

    // Observe watch refreshes
    const refresh = mock.method(hash, "setFromRequest", async () => null);

    // Install the actual hash service
    window.Crazyobject = {hash} as unknown as typeof window.Crazyobject;

    // Create the page manager
    const manager = new PageCacheManager();

    // Verify initialization did not request another watch refresh
    assert.equal(refresh.mock.callCount(), 0);

    // Verify the initial cleanup is deferred
    assert.equal(markers.size, 0);

    // Perform the first idle callback
    await idle.shift()!();

    // Verify initialization recorded the completed build
    assert.equal(markers.get(MARKER_KEY), "aaaaaa");

    // Seed an old page
    await manager.set("Home", "aaaaaa", "old");

    // Capture the late network response
    let finish!:(response:Response) => void;

    // Wait until the old request reaches the network
    const started = new Promise<void>(resolve => {

        // Hold the old script download open
        mock.method(globalThis, "fetch", () => new Promise<Response>(accept => {

            // Capture the pending response
            finish = accept;

            // Announce that the request has started
            resolve();

        }));

    });

    // Start fetching the script from the previous build
    const pending = manager.fetch("/Project.aaaaaa.js");

    // Wait for the cache miss and network request
    await started;

    // Announce the next build
    hash.set("bbbbbb");

    // Announce the same build again
    hash.set("bbbbbb");

    // Verify duplicate headers scheduled only one callback
    assert.equal(idle.length, 1);

    // Verify navigation did not wait for cleanup
    assert.equal(await manager.get("Home"), "old");

    // Perform the deferred purge
    await idle.shift()!();

    // Store the new version before the old download returns
    await manager.set("Project", "bbbbbb", "current");

    // Complete the old network request
    finish(new Response("late"));

    // Verify the original caller still receives its requested version
    assert.equal(await pending, "late");

    // Verify the new version survived the late response
    assert.equal(await manager.get("Project"), "current");

    // Verify the stale unvisited page was removed
    assert.equal(await manager.get("Home"), null);

    // Verify the changed hash was persisted
    assert.equal(markers.get(MARKER_KEY), "bbbbbb");

});

// Retry failed background maintenance during the next startup
it("reports a failed background purge without marking the build complete", async() => {

    // Expose the initial build to both manager instances
    window.Crazyobject = {hash: new Hash("aaaaaa")} as unknown as typeof window.Crazyobject;

    // Simulate transient denial of cache enumeration
    const failure = new Error("Page keys are unavailable");

    // Fail only the first scan
    mock.method(cache, "keys", async() => {

        // Reject the background operation
        throw failure;

    }, {times: 1});

    // Observe the diagnostic without writing to the test output
    const warning = mock.method(console, "warn", () => undefined);

    // Start the first maintenance job
    new PageCacheManager();

    // Settle the background failure
    await idle.shift()!();

    // Report the underlying cause
    assert.deepEqual(warning.mock.calls[0].arguments, ["Could not purge the page cache", failure]);

    // Leave the build eligible for another cleanup
    assert.equal(markers.has(MARKER_KEY), false);

    // Start a new manager on the same build
    new PageCacheManager();

    // Complete the retry
    await idle.shift()!();

    // Remember the successfully cleaned build
    assert.equal(markers.get(MARKER_KEY), "aaaaaa");

});

// Verify a successful purge survives a manager restart
it("skips a previously completed hash and tolerates denied marker storage", async () => {

    // Seed a marker from a previous browser session
    markers.set(MARKER_KEY, "aaaaaa");

    // Install the initial hash
    const hash = new Hash("aaaaaa");

    // Expose the service to the manager
    window.Crazyobject = {hash} as unknown as typeof window.Crazyobject;

    // Observe cache scans
    const scan = mock.method(cache, "keys");

    // Create a manager for the already-purged hash
    new PageCacheManager();

    // Allow scheduled maintenance to consult the marker
    await idle.shift()!();

    // Verify the store was not scanned twice
    assert.equal(scan.mock.callCount(), 0);

    // Deny subsequent localStorage access
    Object.defineProperty(window, "localStorage", {
        get: () => {

            // Simulate a restricted browser context
            throw new DOMException("Blocked", "SecurityError");

        },
    });

    // Trigger a purge with storage unavailable
    hash.set("bbbbbb");

    // Complete the purge despite the denied marker write
    await idle.shift()!();

    // Verify the changed build was scanned
    assert.equal(scan.mock.callCount(), 1);

});

// Exercise a watch rollback before cleanup for the intermediate build runs
it("purges pages from an intermediate build when watch mode returns to the previous hash", async () => {

    // Prepare the original build
    const hash = new Hash("aaaaaa");

    // Install the hash service
    window.Crazyobject = {hash} as unknown as typeof window.Crazyobject;

    // Create the page manager
    const manager = new PageCacheManager();

    // Complete the original build's cleanup
    await idle.shift()!();

    // Switch to the intermediate build
    hash.set("bbbbbb");

    // Visit a page while that build is active
    await manager.set("Project", "bbbbbb", "intermediate");

    // Return to the original build before either idle callback runs
    hash.set("aaaaaa");

    // Run the superseded callback
    await idle.shift()!();

    // Run cleanup for the restored build
    await idle.shift()!();

    // Verify the old marker did not hide the intermediate page
    assert.equal(await manager.get("Project"), null);

});

// Exercise the zero-delay timer in browsers without idle callbacks or localStorage
it("defers startup cleanup to a timer when idle callbacks and marker storage are unavailable", async () => {

    // Disable idle scheduling
    Object.defineProperty(window, "requestIdleCallback", {value: undefined});

    // Capture the scheduled timer
    const timer = mock.method(window, "setTimeout", (run:() => Promise<void>) => idle.push(run));

    // Deny marker reads and writes
    Object.defineProperty(window, "localStorage", {
        get: () => {

            // Simulate denied access to the storage object
            throw new DOMException("Blocked", "SecurityError");

        },
    });

    // Install the current build
    window.Crazyobject = {hash: new Hash("aaaaaa")} as unknown as typeof window.Crazyobject;

    // Schedule startup maintenance
    const manager = new PageCacheManager();

    // Verify the timer delay
    assert.equal(timer.mock.calls[0].arguments[1], 0);

    // Seed a stale page before the deferred task runs
    await manager.set("Home", "bbbbbb", "old");

    // Perform the deferred purge
    await idle.shift()!();

    // Verify marker access was optional
    assert.equal(await manager.get("Home"), null);

});

// Exercise the loader's normal cache initialization and script fallback
it("reuses the navigation cache and avoids a second fetch after a direct script load", async () => {

    // Capture page cache initialization
    const listen = mock.method(window, "addEventListener");

    // Provide the registration lookup used after script loading
    window.Crazyobject = {
        hash: {get: () => "aaaaaa"},
        registerPage: {getRegistered: () => null},
    } as unknown as typeof window.Crazyobject;

    // Initialize two navigations
    await Page.loadPageCacheManager({});

    // Reuse the manager on the next navigation
    await Page.loadPageCacheManager({});

    // Verify only one manager subscribed to changes
    assert.equal(listen.mock.calls.filter(call => call.arguments[0] === "crazyHashChange").length, 1);

    // Force the direct script fallback
    const download = mock.method(globalThis, "fetch", async () => new Response("missing", {status: 404}));

    // Simulate a successful direct script load
    const script = mock.method(LoaderScript, "load", async () => true);

    // Run the script-loading stage
    await Page.loadScript({name: "Project", status: {scriptRegistered: false}});

    // Verify the fallback received the versioned URL
    assert.deepEqual(script.mock.calls[0].arguments, ["/dist/page/app/Project.aaaaaa.js", "Project", true]);

    // Verify there was no post-fallback download
    assert.equal(download.mock.callCount(), 1);

    // Seed a cached script for a second navigation
    entries.set("https://toolkit.test/page-cache-Home-aaaaaa", new Response("home"));

    // Observe cleanup of the temporary URL
    const revoke = mock.method(URL, "revokeObjectURL");

    // Model a failed script element left in the DOM by the direct loader
    script.mock.mockImplementationOnce(async (url:string, id:string = "") => {

        // Create the failed script
        const element = window.document.createElement("script");

        // Match the loader's element identity
        element.id = `script-${id}`;

        // Record its temporary source
        element.src = url;

        // Leave the failed element in the document
        window.document.body.appendChild(element);

        // Simulate a browser that blocks blob script URLs
        throw new Error("Blob script blocked");

    });

    // Suppress the expected warning for the failed blob
    mock.method(console, "warn", () => undefined);

    // Navigate with the cached script
    await Page.loadScript({name: "Home", status: {scriptRegistered: false}});

    // Verify the failed element cannot block the direct fallback
    assert.equal(window.document.getElementById("script-Home"), null);

    // Verify the temporary URL was released
    assert.equal(revoke.mock.callCount(), 1);

    // Verify the loader retried the original URL
    assert.deepEqual(script.mock.calls[2].arguments, ["/dist/page/app/Home.aaaaaa.js", "Home", true]);

    // Verify the failed blob did not trigger a redundant download
    assert.equal(download.mock.callCount(), 1);

});
