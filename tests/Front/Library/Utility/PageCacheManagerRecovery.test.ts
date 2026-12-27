/**
 * Page Cache Manager Recovery Test
 *
 * Regression tests for restricted storage, fallback lookups, full resets
 * and failed quota reclamation in the page cache manager.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import PageCacheManager from "../../../../src/Front/Library/Utility/PageCacheManager";
import {afterEach, beforeEach, describe, it, mock} from "node:test";
import assert from "node:assert/strict";
import localforage from "localforage";
import {JSDOM} from "jsdom";

/** Active page cache namespace */
const CACHE_NAME = "MyCrazyApp-PageCache";

/** Original browser global */
const originalWindow = globalThis.window;

/** Isolated browser document */
let dom:JSDOM;

/** Cached responses keyed by URL */
const entries = new Map<string, Response>();

/** Existing CacheStorage namespaces */
const namespaces = new Set<string>();

/** Dedicated localforage records */
const records = new Map<string, {hash:string, content:string}>();

/** Minimal browser cache */
const cache = {
    keys: async() => Array.from(entries.keys(), url => new Request(url)),
    match: async(request:Request) => entries.get(request.url)?.clone(),
    delete: async(request:Request) => entries.delete(request.url),
    put: async(request:Request, response:Response) => {

        // Store a readable copy
        entries.set(request.url, new Response(await response.text()));

    },
};

/** Minimal localforage instance */
const store = {
    getItem: async(key:string) => records.get(key) ?? null,
    setItem: async(key:string, value:{hash:string, content:string}) => records.set(key, value),
    removeItem: async(key:string) => records.delete(key),
    clear: async() => records.clear(),
    iterate: async(visit:(value:{hash:string, content:string}, key:string) => void) => records.forEach(visit),
};

/**
 * Install Caches
 *
 * @param value CacheStorage replacement
 * @returns {void}
 */
const installCaches = (value:unknown):void => {

    // Replace the CacheStorage property
    Object.defineProperty(window, "caches", {configurable: true, value});

};

// Install a fresh browser for each test
beforeEach(() => {

    // Start on a nested application route
    dom = new JSDOM("", {url: "https://toolkit.test/projects/"});

    // Install the browser window
    globalThis.window = dom.window as unknown as Window & typeof globalThis;

    // Reset cache data
    entries.clear();

    // Reset namespaces
    namespaces.clear();

    // Register the active and a retired namespace
    namespaces.add(CACHE_NAME).add(CACHE_NAME + "-v1").add("unrelated");

    // Reset fallback records
    records.clear();

    // Keep background cleanup from running during tests
    Object.defineProperty(window, "requestIdleCallback", {configurable: true, value: () => 0});

    // Install CacheStorage
    installCaches({
        open: async() => cache,
        keys: async() => Array.from(namespaces),
        delete: async(name:string) => namespaces.delete(name),
    });

    // Isolate localforage
    mock.method(localforage, "createInstance", () => store);

});

// Restore the environment after each test
afterEach(() => {

    // Restore mocks
    mock.restoreAll();

    // Release the document
    dom.window.close();

    // Restore the browser global
    globalThis.window = originalWindow;

});

// Verify storage backend selection
describe("PageCacheManager backend selection", () => {

    // Fall back when CacheStorage access is denied
    it("falls back to localforage when reading window.caches throws", () => {

        // Deny access to CacheStorage
        Object.defineProperty(window, "caches", {configurable: true, get: () => {

            // Simulate an opaque origin
            throw new DOMException("Denied", "SecurityError");

        }});

        // Observe the fallback warning
        const warn = mock.method(console, "warn", () => undefined);

        // Create the manager
        const manager = new PageCacheManager();

        // Select localforage
        assert.equal(manager.getMode(), "localforage");

        // Report the fallback once
        assert.deepEqual(warn.mock.calls.map(call => call.arguments[0]), ["CacheStorage unavailable, switching to localforage."]);

    });

    // Honor an explicit localforage mode
    it("selects localforage silently when it is requested explicitly", () => {

        // Observe warnings
        const warn = mock.method(console, "warn", () => undefined);

        // Create the manager
        const manager = new PageCacheManager("localforage");

        // Select localforage
        assert.equal(manager.getMode(), "localforage");

        // Avoid the automatic fallback warning
        assert.equal(warn.mock.callCount(), 0);

    });

});

// Verify localforage page operations
describe("PageCacheManager localforage operations", () => {

    // Reclaim outdated scripts before retrying a quota-limited fallback write
    it("keeps sibling pages from the same build when recovering localforage space", async() => {

        // Select the isolated fallback store
        const manager = new PageCacheManager("localforage");

        // Seed an outdated page
        await manager.set("Old", "aaaaaa", "stale");

        // Seed a current page
        await manager.set("Current", "bbbbbb", "current");

        // Reject the next write while both slots are occupied
        mock.method(store, "setItem", async() => {

            // Report the browser quota error
            throw new DOMException("Full", "QuotaExceededError");

        }, {times: 1});

        // Allow cleanup and a single retry
        await manager.set("Next", "bbbbbb", "next");

        // Retire the obsolete page
        assert.equal(await manager.get("Old"), null);

        // Preserve the unaffected sibling
        assert.equal(await manager.get("Current"), "current");

        // Publish the requested script
        assert.equal(await manager.get("Next"), "next");

    });

    // Keep an unversioned script separate from a directory-style endpoint
    it("reuses unversioned scripts and falls back to the full path for a trailing slash", async() => {

        // Use the isolated fallback store
        const manager = new PageCacheManager("localforage");

        // Serve unique bodies for both routes
        const download = mock.method(globalThis, "fetch", async(url:string) => new Response("script:" + url));

        // Exercise both public URL forms
        for(const url of ["/pages/Project.js", "/pages/Project/"]){

            // Download each script once
            assert.equal(await manager.fetch(url), "script:" + url);

            // Reuse the matching content
            assert.equal(await manager.fetch(url), "script:" + url);

        }

        // Keep both entries independent
        assert.equal(download.mock.callCount(), 2);

        // Look up an unversioned script by its regular name
        assert.equal(await manager.has("Project", "nohash"), true);

    });

    // Match pages by exact hash
    it("matches only the stored hash and rejects empty inputs", async() => {

        // Create the manager
        const manager = new PageCacheManager("localforage");

        // Store a page
        await manager.set("Project", "aaaaaa", "content");

        // Match the stored version
        assert.equal(await manager.has("Project", "aaaaaa"), true);

        // Reject another version
        assert.equal(await manager.has("Project", "bbbbbb"), false);

        // Reject a missing page
        assert.equal(await manager.has("Other", "aaaaaa"), false);

        // Reject an empty hash
        assert.equal(await manager.has("Project", ""), false);

    });

    // Delete pages by exact key
    it("deletes a single page by its exact key", async() => {

        // Create the manager
        const manager = new PageCacheManager("localforage");

        // Store two pages
        await manager.set("Project", "aaaaaa", "project");

        // Store a sibling with a longer name
        await manager.set("ProjectCrew", "aaaaaa", "crew");

        // Delete the exact page
        await manager.delete("Project");

        // Keep the sibling
        assert.deepEqual([...records.keys()], ["page-cache-ProjectCrew"]);

        // Ignore an empty page name
        await manager.delete("");

        // Keep the remaining record
        assert.equal(records.size, 1);

    });

});

// Verify CacheStorage failure recovery
describe("PageCacheManager CacheStorage recovery", () => {

    // A browser can evict an entry between listing its key and reading its body
    it("returns a cache miss if an enumerated response disappears", async() => {

        // Seed an existing page
        const manager = new PageCacheManager();

        // Store a valid version so enumeration succeeds
        await manager.set("Project", "abcdef", "content");

        // Simulate eviction after key enumeration
        const lookup = mock.method(cache, "match", async(request:Request) => {

            // Remove the matching entry
            entries.delete(request.url);

            // Report the missing response
            return undefined;

        });

        // Treat the missing body as an ordinary cache miss
        assert.equal(await manager.get("Project"), null);

        // Verify that the lookup reached the response read
        assert.equal(lookup.mock.callCount(), 1);

    });

    // Purge every page cache namespace
    it("deletes the active and retired page caches on a full reset", async() => {

        // Create the manager
        const manager = new PageCacheManager();

        // Reset every page cache
        await manager.deleteAll();

        // Keep unrelated namespaces
        assert.deepEqual([...namespaces], ["unrelated"]);

    });

    // Download when the cache is unavailable
    it("downloads the bundle when the cache cannot be opened", async() => {

        // Fail opening the page cache
        installCaches({open: async() => {

            // Simulate a storage failure
            throw new Error("open failed");

        }, keys: async() => [], delete: async() => false});

        // Observe warnings
        const warn = mock.method(console, "warn", () => undefined);

        // Serve the bundle
        const download = mock.method(globalThis, "fetch", async() => new Response("script"));

        // Create the manager
        const manager = new PageCacheManager();

        // Load the script
        assert.equal(await manager.fetch("/dist/page/app/Project.abcdef.js"), "script");

        // Download it once
        assert.equal(download.mock.callCount(), 1);

        // Report the read failure first
        assert.equal(warn.mock.calls[0].arguments[0], "Could not read the page cache");

        // Report the failed write afterwards
        assert.equal(warn.mock.calls[1].arguments[0], "Could not update the page cache");

    });

    // Retry quota failures once
    it("retries a quota-limited write once even when stale page reclamation fails", async() => {

        // Count write attempts
        let attempts = 0;

        // Fail only the first write and the cache enumeration
        installCaches({
            open: async() => ({
                ...cache,
                put: async(request:Request, response:Response) => {

                    // Count the attempt
                    attempts++;

                    // Reject the first write for quota
                    if(attempts === 1)

                        // Simulate a full disk
                        throw new DOMException("Full", "QuotaExceededError");

                    // Store the retried page
                    await cache.put(request, response);

                },
            }),
            keys: async() => {

                // Fail namespace enumeration during reclamation
                throw new Error("keys failed");

            },
            delete: async() => false,
        });

        // Observe warnings
        const warn = mock.method(console, "warn", () => undefined);

        // Create the manager
        const manager = new PageCacheManager();

        // Store the page
        await manager.set("Project", "abcdef", "content");

        // Retry once
        assert.equal(attempts, 2);

        // Publish the retried page
        assert.equal(await manager.get("Project"), "content");

        // Report the failed reclamation
        assert.equal(warn.mock.calls[0].arguments[0], "Could not reclaim page cache storage");

        // Report the failure reason
        assert.equal((warn.mock.calls[0].arguments[1] as Error).message, "keys failed");

    });

});
