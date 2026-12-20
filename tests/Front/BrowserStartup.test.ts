/**
 * Browser Startup Tests
 *
 * Bootstrap the public npm entry point with the same page registry used by applications.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import "./Library/Utility/fixtures/formBrowser";
import Socket from "reconnecting-websocket";
import assert from "node:assert/strict";
import {beforeEach, it} from "node:test";

// Keep the first-page listener active while isolating the external navigation
beforeEach(async(context) => {

    // Load the navigation boundary after browser setup
    const {LoaderPage} = await import("../../src/Front/index");

    // Stop this controlled transition before starting network work
    context.mock.method(LoaderPage, "loadPreAction", async() => {

        // Simulate cancellation by the page
        throw new Error("Navigation intercepted");

    });

    // Consume the expected cancellation
    context.mock.method(LoaderPage, "catchError", () => {});

});

// Resolve a page through the application facade after the browser startup sequence
it("registers global components and resolves pages only after registration", async(context) => {

    // Load the entry point after installing browser globals
    const {Crazyobject, Crazyconsole, Crazypage, Crazypartial} = await import("../../src/Front/index");

    // Provide the build identifier in the server document
    document.head.innerHTML = '<meta name="application-hash" content="a4bcde">';

    // Declare a component that can be upgraded before the first page opens
    class ReportCard extends HTMLElement {}

    // Declare a partial exposed to every page
    class Summary extends Crazypartial {}

    // Declare the page loaded by the application
    class Reports extends Crazypage {

        /** Stable name in compiled bundles */
        public static readonly className = "Reports";

        /** No page initialization is required for registration */
        public onReady = () => {};

    }

    // Start the library using the public browser entry point
    const app = window.Crazyobject = new Crazyobject({
        globalComponentsCollection: {"report-card": ReportCard},
        globalPartials: {summary: Summary},
        glabalAlerts: {},
        forceTheme: "dark"
    });

    // Queries during startup must tolerate an uninitialized registry
    assert.equal(app.getRegisteredPage("Reports"), null);

    // Wait for the startup promise chain to complete
    await new Promise(resolve => setImmediate(resolve));

    // Check the initialized browser services
    assert.ok(app.console instanceof Crazyconsole);

    // Register the supplied browser component
    assert.equal(customElements.get("report-card"), ReportCard);

    // Expose the supplied partial
    assert.equal(app.partials.get("summary"), Summary);

    // Preserve the application theme
    assert.equal(app.forcedTheme, "dark");

    // Observe registration while allowing the first-page listener to finish
    const event = context.mock.method(app.events, "dispatch");

    // Add a new page after startup
    app.register(Reports);

    // Drain the initial page transition before restoring the loader
    await new Promise(resolve => setImmediate(resolve));

    // Signal that the first page is available
    assert.equal(event.mock.calls[0].arguments[0], "onFirstPageRegistered");

    // Return the registered constructor through the application facade
    assert.equal(app.getRegisteredPage("Reports")?.classReference, Reports);

    // Include the build identifier in the page URL
    assert.equal(app.getRegisteredPage("Reports")?.scriptUrl.pathname, "/dist/Reports.a4bcde.js");

    // Keep an unknown name distinct from a registered one
    assert.equal(app.getRegisteredPage("Unknown"), null);

});

// Keep page registration ordered while fetching the build hash
it("queues early pages and connects the development socket after startup", async(context) => {

    // Load the public API from the installed browser context
    const {Crazyobject, Crazypage, LoaderPage} = await import("../../src/Front/index");

    // Start without an embedded hash
    document.head.replaceChildren();

    // Resolve the router endpoint relative to the browser's document
    const NativeRequest = globalThis.Request;

    // Restore the native request class after startup
    context.after(() => {

        // Release the browser URL resolver
        globalThis.Request = NativeRequest;

    });

    // Emulate browser handling of root-relative URLs
    globalThis.Request = class extends NativeRequest {

        // Preserve request objects and resolve relative string URLs
        constructor(input:RequestInfo|URL, init?:RequestInit){

            // Construct a native request
            super(typeof input === "string" ? new URL(input, document.baseURI) : input, init);

        }

    };

    // Simulate the build metadata received from the router
    const request = context.mock.method(globalThis, "fetch", async() => Response.json({}, {headers: {"Crazy-Hash": "bee123"}}));

    // Stop before opening a network transport while keeping the socket's event API
    const connect = context.mock.method(Socket.prototype as any, "_connect", () => {});

    // Observe the greeting
    const send = context.mock.method(Socket.prototype, "send", () => {});

    // Capture development diagnostics
    const log = context.mock.method(console, "log", () => {});

    // Observe transport errors
    const report = context.mock.method(console, "error", () => {});

    // Observe the initial page transition
    const load = context.mock.method(LoaderPage, "loadPageDetail");

    // Start without the optional theme and alerts
    const app = window.Crazyobject = new Crazyobject({
        globalComponentsCollection: {},
        websocket: "ws://localhost:9000"
    });

    // Represent a script executed before registration is ready
    class Dashboard extends Crazypage {

        /** Stable bundle name */
        public static readonly className = "Dashboard";

        /** No page initialization is required for registration */
        public onReady = () => {};

    }

    // Queue the page while hash resolution is pending
    app.register(Dashboard);

    // Allow service initialization to finish
    await new Promise(resolve => setImmediate(resolve));

    // Fetch missing build metadata exactly once
    assert.equal(request.mock.callCount(), 1);

    // Resolve the bundle against the hash returned by the router
    assert.equal(app.hash.get(false), "bee123");

    // Resolve the page queued during startup
    assert.equal(app.getRegisteredPage("Dashboard")?.classReference, Dashboard);

    // Activate the queued page exactly once
    assert.equal(load.mock.callCount(), 1);

    // Recover the isolated socket
    const socket = connect.mock.calls[0].this as Socket;

    // Complete the connection
    socket.dispatchEvent(new Event("open"));

    // Send the development greeting
    assert.deepEqual(send.mock.calls[0].arguments, ["Websocket | Hello Server!"]);

    // Deliver a server message
    socket.dispatchEvent(new MessageEvent("message", {data: "ready"}));

    // Include the payload in the development log
    assert.equal(log.mock.calls.at(-1)?.arguments[1], "ready");

    // Simulate a connection failure
    const failure = new Event("error");

    // Notify the registered error listener
    socket.dispatchEvent(failure);

    // Report the original error event
    assert.equal(report.mock.calls[0].arguments[1], failure);

});
