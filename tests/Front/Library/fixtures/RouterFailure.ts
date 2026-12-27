/**
 * Router Failure Fixture
 *
 * Surface failures of asynchronous router callbacks in an isolated browser.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependencies
 */
import Pageregister from "../../../../src/Front/Library/Pageregister";
import Crazypage from "../../../../src/Front/Library/Crazypage";
import localforage from "localforage";
import {mock} from "node:test";
import {JSDOM} from "jsdom";

// Prepare an isolated browser
const {window} = new JSDOM("<main></main>", {url: "https://app.test/"});

// Expose browser event methods to the router
Object.assign(globalThis, {window, document: window.document, CustomEvent: window.CustomEvent});

// Resolve the relative router address in this fixture
const NativeRequest = globalThis.Request;

// Provide browser URL resolution
globalThis.Request = class extends NativeRequest {

    /**
     * Resolve Browser Address
     *
     * @param input Request address
     * @param options Request settings
     */
    constructor(input:RequestInfo|URL, options?:RequestInit){

        // Resolve relative requests locally
        super(typeof input === "string" ? new URL(input, window.location.href) : input, options);

    }

};

// Supply a read-only cached route list
mock.method(localforage, "createInstance", () => ({
    ready: async() => undefined,
    getItem: async(key:string) => key === "app" ? [] : "2026-01-01",
    setItem: async(key:string, value:unknown) => value,
}));

// Simulate an unavailable server or a cached response
mock.method(globalThis, "fetch", async() => process.argv[2] === "routes"
    ? new Response(null, {status: 503, statusText: "Service Unavailable"})
    : new Response(null, {status: 304})
);

// Simulate a missing page bundle
mock.method(Crazypage, "loadAction", async() => ({status: false}));

// Start router loading
const register = new Pageregister();

// Navigate after the cache is ready
if(process.argv[2] === "action")

    // Trigger the asynchronous action failure
    document.addEventListener("routerReady", () => register.loadInternalPage({name: "Broken", path: "/broken"} as RouterResponseSchema), {once: true});
