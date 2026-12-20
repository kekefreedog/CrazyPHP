/**
 * Browser Runtime Tests
 *
 * Exercise browser preferences, DOM event delivery and sequential tasks.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import NavigatorClient from "../../../src/Front/Library/Navigator/Client";
import PartialRegister from "../../../src/Front/Library/Register/Partial";
import RunnerError from "../../../src/Front/Library/Error/RunnerError";
import Crazynavigator from "../../../src/Front/Library/Crazynavigator";
import Crazylanguage from "../../../src/Front/Library/Crazylanguage";
import Crazypartial from "../../../src/Front/Library/Crazypartial";
import Crazyevents from "../../../src/Front/Library/Crazyevents";
import Events from "../../../src/Front/Library/Utility/Events";
import Runner from "../../../src/Front/Library/Utility/Runner";
import {afterEach, beforeEach, it} from "node:test";
import assert from "node:assert/strict";
import {JSDOM} from "jsdom";

/** Browser Fixtures
 ******************************************************
 */

// Preserve host APIs replaced by the document under test
const descriptors = new Map<string, PropertyDescriptor|undefined>();

// Isolate listeners and storage for each browser session
let dom:JSDOM;

// Install a fresh browser realm for native events and storage
beforeEach(() => {

    // Assign an origin that supports local storage
    dom = new JSDOM("", {url: "https://runtime.test/"});

    // Expose only the browser primitives used by the public APIs
    for(const key of ["window", "document", "navigator", "localStorage", "Event", "CustomEvent", "Element", "HTMLElement"]){

        // Save the original binding
        descriptors.set(key, Object.getOwnPropertyDescriptor(globalThis, key));

        // Use the fixture's constructors for DOM identity checks
        Object.defineProperty(globalThis, key, {
            configurable: true,
            value: Reflect.get(dom.window, key)
        });

    }

});

// Release all browser listeners and restore the host process
afterEach(() => {

    // Close the active document
    dom.window.close();

    // Restore each overwritten property
    for(const [key, descriptor] of descriptors){

        // Reinstate the host binding when present
        if(descriptor)

            // Restore the original descriptor
            Object.defineProperty(globalThis, key, descriptor);

        else

            // Remove globals introduced by the test
            Reflect.deleteProperty(globalThis, key);

    }

    // Drop references to the previous descriptors
    descriptors.clear();

});

/**
 * Set Browser Preferences
 *
 * @param userAgent Browser identification string
 * @param languages Ordered language preferences
 * @returns {void}
 */
function setPreferences(userAgent:string, languages:string[]):void {

    // Model the read-only browser properties together
    Object.defineProperties(window.navigator, {
        userAgent: {configurable: true, value: userAgent},
        language: {configurable: true, value: languages[0]},
        languages: {configurable: true, value: languages}
    });

}

/**
 * Check Unload Protection
 *
 * @returns {boolean} Whether the active document prevented navigation
 */
function preventsUnload():boolean {

    // Dispatch a cancellable browser event
    const result = !window.dispatchEvent(new Event("beforeunload", {cancelable: true}));

    // Return the observed navigation decision
    return result;

}

/** Browser Preferences
 ******************************************************
 */

// Exercise both short and regional language selection
for(const [agent, languages, short, long] of [
    ["Mozilla/5.0 Firefox/131", ["fr", "fr-CA"], "fr", "fr-CA"],
    ["Mozilla/5.0 Firefox/131", ["de-AT"], "de", "de-AT"],
    ["Mozilla/5.0 Firefox/131", [], "en", "en-US"],
    ["Mozilla/5.0 Chrome/125", ["pt-BR"], "pt", "pt-BR"],
    ["Version/17.0 Safari/605", ["es-MX"], "es", "es-MX"],
    ["Version/17.0 Safari/605", [], "en", "en-US"]
] as Array<[string, string[], string, string]>){

    // Check both language formats on the same document
    it("resolves " + long + " for " + agent, () => {

        // Configure the navigator's preferred locales
        setPreferences(agent, languages);

        // Default to the short language
        assert.equal(Crazylanguage.getNavigatorLanguage(), short);

        // Preserve the region on request
        assert.equal(Crazylanguage.getNavigatorLanguage(false), long);

    });

}

// Prioritize the browser's own marker over embedded compatibility tokens
for(const [agent, browser] of [
    ["Opera/9.80 Version/12.18", "opera"],
    ["Mozilla/5.0 Chrome/125.0 Safari/537.36 OPR/111.0", "opera"],
    ["Mozilla/5.0 Chrome/125.0 Safari/537.36 Edg/125.0", "edge"],
    ["Mozilla/5.0 Chrome/125.0 Safari/537.36", "chrome"]
]){

    // Keep the browser identity independent of the shared rendering engine
    it("identifies " + browser + " from " + agent, () => {

        // Use the advertised compatibility tokens in their actual order
        setPreferences(agent, ["fr-FR"]);

        // Check the standalone Opera detector
        assert.equal(Crazynavigator.isOpera(), browser === "opera");

        // Select the most specific browser
        assert.equal(Crazynavigator.get(), browser);

    });

}

// Check independent engine and browser capabilities
it("distinguishes browser markers and rejects unrecognized navigators", () => {

    // Emulate an Edge browser on Chromium
    setPreferences("Mozilla/5.0 Chrome/125.0 Safari/537.36 Edg/125.0", []);

    // Supply the Blink capability tested by the framework
    Object.defineProperty(window, "CSS", {configurable: true, value: {}});

    // Check the browser marker
    assert.equal(Crazynavigator.isEdge(), true);

    // Distinguish Chromium Edge from legacy Edge
    assert.equal(Crazynavigator.isEdgeChromium(), true);

    // Detect Blink support
    assert.equal(Crazynavigator.isBlink(), true);

    // Switch to a legacy browser
    setPreferences("Mozilla/4.0 (compatible; MSIE 9.0)", []);

    // Recognize the compatibility marker
    assert.equal(Crazynavigator.isIE(), true);

    // Use an unknown client
    setPreferences("Fixture/1.0", []);

    // Avoid assigning a supported browser to an unknown client
    assert.throws(() => Crazynavigator.get(), /Navigator/);

    // Model the legacy document fallback
    Object.defineProperty(document, "documentMode", {value: 11});

    // Recognize IE without the old user-agent marker
    assert.equal(Crazynavigator.get(), "ie");

});

// Release a navigation guard even when requested twice
it("protects the page until the navigator guard is released", () => {

    // Create a page guard
    const client = new NavigatorClient();

    // Allow ordinary navigation
    assert.equal(preventsUnload(), false);

    // Install the default guard
    client.preventClose();

    // Update the prompt while the guard is active
    client.preventClose("Unsaved work");

    // Reflect the current state
    assert.equal(client.isPreventCloseActive, true);

    // Cancel a navigation attempt
    assert.equal(preventsUnload(), true);

    // Remove the guard once
    client.disablePreventClose();

    // Permit navigation after cleanup
    assert.equal(preventsUnload(), false);

    // Keep the reported state consistent
    assert.equal(client.isPreventCloseActive, false);

});

/** Event Delivery
 ******************************************************
 */

// Check native events, custom details and dispatch order
it("delivers named events to the requested DOM target and ignores absent names", () => {

    // Set up the document event collection
    const events = new Events();

    // Reject empty registrations
    assert.throws(() => events.add(""), /valid name/);

    // Allow cleanup before initialization
    assert.equal(events.remove("ready"), true);

    // Return no event for unregistered names
    assert.equal(events.get("ready"), null);

    // Register a native signal
    events.add("ready");

    // Provide a payload for the second signal
    events.add("saved", {id: 42});

    // Avoid duplicate listeners for the same event name
    assert.throws(() => events.add("ready"), /already exists/);

    // Preserve insertion order
    assert.deepEqual(events.getAll().map(event => event.type), ["ready", "saved"]);

    // Locate the custom event
    assert.ok(events.get("saved") instanceof CustomEvent);

    // Observe the dispatch sequence
    const received:Array<number|string> = [];

    // Listen on the default document
    document.addEventListener("ready", event => received.push(event.type));

    // Listen on a separate target
    document.body.addEventListener("saved", event => received.push((event as CustomEvent).detail.id));

    // Ignore blank event names
    events.dispatch("");

    // Notify the default target
    events.dispatch("ready");

    // Skip unknown names while delivering the remaining selection
    events.dispatch(["missing", "saved"], document.body);

    // Deliver the payload once after readiness
    assert.deepEqual(received, ["ready", 42]);

    // Tolerate cleanup of an unknown event
    assert.equal(events.remove("missing"), true);

    // Remove the original registration
    assert.equal(events.remove("ready"), true);

    // Keep the remaining event addressable
    assert.equal(events.has("saved"), true);

    // Verify that removal left no empty entries
    assert.deepEqual(events.getAll().map(event => event.type), ["saved"]);

    // Deliver the surviving event after removing its predecessor
    events.dispatch("saved", document.body);

    // Keep the original details
    assert.deepEqual(received, ["ready", 42, 42]);

    // Allow a new registration under the released name
    events.add("ready");

    // Append the replacement after the existing event
    assert.deepEqual(events.getAll().map(event => event.type), ["saved", "ready"]);

});

// Check tag-based delegation using a real document capture listener
it("dispatches captured clicks to the handler matching the target tag", context => {

    // Keep the legacy event logger local to this test
    context.mock.method(console, "log", () => {});

    // Record custom button handling
    const buttonEvent = context.mock.fn();

    // Attach an application handler to the dispatcher
    const dispatcher = Object.assign(new Crazyevents(), {buttonEvent});

    // Register the same document listener again
    dispatcher.registerEventListeners();

    // Mount a handled button, a built-in anchor and an unrelated span
    document.body.innerHTML = "<button>Save</button><a>Home</a><span>Details</span>";

    // Send a click through each target
    for(const target of document.querySelectorAll<HTMLElement>("button, a, span"))

        // Trigger the original capture path
        target.click();

    // Dispatch once for the button
    assert.equal(buttonEvent.mock.callCount(), 1);

    // Pass the actual DOM node to the handler
    assert.equal(buttonEvent.mock.calls[0].arguments[0], document.querySelector("button"));

});

/** Persistent State
 ******************************************************
 */

// Exercise the real localForage implementation after installing localStorage
it("seeds missing state without replacing explicit false, zero or empty values", async context => {

    // Import the browser storage adapter after the document is available
    const State = (await import("../../../src/Front/Library/Crazystate")).default;

    // Initialize global defaults
    const state = new State({
        globalComponentsCollection: {},
        globalStateCollection: {language: "fr"}
    });

    // Wait for the constructor's asynchronous localStorage initialization
    await new Promise(resolve => setImmediate(resolve));

    // Keep the initial global preference
    assert.equal(await state.setItemIfNot("language", "en"), "fr");

    // Seed a separate local preference
    assert.equal(await state.setItemIfNot("language", "de", state.localStore), "de");

    // Leave the component store independent
    assert.equal(await state.componentStore!.getItem("language"), null);

    // Check each meaningful falsy state
    for(const value of [false, 0, ""]){

        // Store the explicit preference
        await state.globalStore!.setItem("setting", value);

        // Respect the current value
        assert.equal(await state.setItemIfNot("setting", "fallback"), value);

        // Preserve the serialized preference
        assert.equal(await state.globalStore!.getItem("setting"), value);

    }

    // Leave an absent store untouched
    assert.equal(await state.setItemIfNot("missing", "value", null), undefined);

    // Exercise storage failure reporting
    const failure = new Error("Storage unavailable");

    // Fail a read on the initialized system store
    context.mock.method(state.systemStore!, "getItem", async() => {

        // Report the browser failure
        throw failure;

    });

    // Capture diagnostics for the failed write
    const log = context.mock.method(console, "error", () => {});

    // Keep the error visible to the caller
    await assert.rejects(state.setItemIfNot("system", "default", state.systemStore), failure);

    // Report the underlying cause exactly once
    assert.equal(log.mock.calls[0].arguments[1], failure);

});

/** Task Execution
 ******************************************************
 */

// Run application steps sequentially with progress reporting
it("executes runner steps in order and reports the completed progress", async context => {

    // Track progress through the public viewer interface
    const open = context.mock.fn();

    // Record each status update
    const update = context.mock.fn();

    // Observe normal completion
    const close = context.mock.fn();

    /**
     * Capture progress notifications without mounting a toast.
     */
    class viewer {

        /** Public Parameters
         ******************************************************
         */

        /** Initial task notification */
        public open = open;

        /** Step progress notification */
        public update = update;

        /** Completion notification */
        public close = close;

    }

    // Declare the two application steps in execution order
    const runner = Object.assign(new Runner({quantity: 3}, viewer), {
        runRead:async(options:RunnerOption) => {

            // Carry the supplied input into the result
            const result = options;

            // Require protection while the task is running
            assert.equal(preventsUnload(), true);

            // Validate the active state
            assert.equal(result._info.status, "In Progress");

            // Complete the asynchronous read before the next task
            result.result.quantity = await Promise.resolve(options.extra.quantity);

            // Return the shared options
            return result;

        },
        runCalculateTotal:(options:RunnerOption) => {

            // Retain results from the previous step
            const result = options;

            // Keep the document protected after the first step completes
            assert.equal(preventsUnload(), true);

            // Compute the final value
            result.result.total = result.result.quantity * 4;

            // Pass the updated options to teardown
            return result;

        }
    });

    // Name the operation for the progress viewer
    runner.setName("Order");

    // Observe the completed task
    const completed = await runner.execute();

    // Keep the result from both steps
    assert.deepEqual(completed.result, {quantity: 3, total: 12});

    // Complete the job
    assert.equal(completed._info.status, "Complete");

    // Announce the initial count
    assert.deepEqual(open.mock.calls[0].arguments[0], {progression: "0/2", text: "Starting order"});

    // Label each step in order
    assert.deepEqual(update.mock.calls.map(call => call.arguments[0]), [
        {progression: "1/2", text: "Run Read"},
        {progression: "2/2", text: "Run Calculate Total"}
    ]);

    // Close the viewer exactly once
    assert.equal(close.mock.callCount(), 1);

    // Restore normal navigation
    assert.equal(preventsUnload(), false);

});

// Keep progress usable when application setup omits a display label
it("finishes an unnamed runner step and releases the guard", async context => {

    // Track the fallback progress notification
    const update = context.mock.fn();

    // Observe normal completion
    const close = context.mock.fn();

    // Register a single task with application-specific setup
    const runner = Object.assign(new Runner(), {
        setUpBeforeClass: async(options:RunnerOption) => {

            // Prepare the application context
            const result = options;

            // Omit display labels in the public setup hook
            result._info.run.name = [];

            // Pass the context to the task
            return result;

        },
        runSave: (options:RunnerOption) => {

            // Keep the task result
            const result = options;

            // Complete the save with navigation protected
            result.result.saved = preventsUnload();

            // Forward the completed context
            return result;

        }
    });

    // Install the application progress viewer
    runner.viewer = {open: context.mock.fn(), update, close};

    // Execute the task without a display name
    const completed = await runner.execute();

    // Keep progress visible with the fallback label
    assert.deepEqual(update.mock.calls.map(call => call.arguments[0]), [{progression: "1/1", text: "Oups"}]);

    // Run the protected task despite the missing label
    assert.equal(completed.result.saved, true);

    // Dismiss the viewer once
    assert.equal(close.mock.callCount(), 1);

    // Restore navigation after completion
    assert.equal(preventsUnload(), false);

});

// Exercise the lifecycle even when no work is registered
it("releases the navigation guard after an empty run", async() => {

    // Complete preparation and teardown without any intermediate steps
    const result = await new Runner().execute();

    // Confirm that no steps ran
    assert.equal(result._info.run.total, 0);

    // Allow normal navigation
    assert.equal(preventsUnload(), false);

});

// Reuse the result context across application tasks
it("uses registered options in a runner without a viewer", async() => {

    // Prepare the caller's context
    const options:RunnerOption = {
        result: {count: 2},
        _info: {
            name: "Batch",
            status: "Waiting",
            run: {total: 0, current: 0, name: []}
        },
        _viewer: null
    };

    // Supply a step that consumes the completed context
    const runner = Object.assign(new Runner(), {runLoad:(input:RunnerOption) => input});

    // Register the external result
    runner.registerOptions(options);

    // Preserve the registered object
    assert.equal(await runner.execute(), options);

    // Publish the recorded step
    assert.equal(options._info.run.current, 1);

});

// Distinguish application cancellation from an unexpected error
it("stops a runner before the next step and notifies the supplied callback", async context => {

    // Capture the cancellation notice
    const notice = context.mock.method(console, "log", () => {});

    // Observe the cancellation callback
    const cancelled = context.mock.fn();

    // Track subsequent work
    const runPublish = context.mock.fn();

    // Configure the stopped task
    const runner = new Runner();

    // Track dismissal of the progress display
    const close = context.mock.fn();

    // Attach a managed viewer
    runner.viewer = {open: context.mock.fn(), update: context.mock.fn(), close};

    // Stop from the first step
    Object.assign(runner, {
        runValidate:(options:RunnerOption) => runner.stop(options, "Cancelled", cancelled),
        runPublish
    });

    // Verify the typed cancellation
    await assert.rejects(runner.execute(), error => error instanceof RunnerError && error.message === "Cancelled");

    // Keep the original application message
    assert.equal(notice.mock.calls[0].arguments[0], "Cancelled");

    // Notify the application at the interrupted step
    assert.equal(cancelled.mock.calls[0].arguments[0]._info.run.current, 1);

    // Dismiss progress when the task stops
    assert.equal(close.mock.callCount(), 1);

    // Leave the subsequent step untouched
    assert.equal(runPublish.mock.callCount(), 0);

    // Release the navigation guard on explicit cancellation
    assert.equal(preventsUnload(), false);

});

// Propagate the original exception whether or not progress is displayed
for(const managed of [true, false]){

    // Check both public error reporting modes
    it("reports failed tasks " + (managed ? "through the viewer" : "to the console"), async context => {

        // Record console diagnostics
        const log = context.mock.method(console, "error", () => {});

        // Record the viewer's error payload
        const update = context.mock.fn();

        // Create the task owner
        const runner = new Runner();

        // Attach the requested viewer
        if(managed)

            // Capture the lifecycle calls
            runner.viewer = {open: context.mock.fn(), update, close: context.mock.fn()};

        // Prepare the original operation error
        const error = new Error("Cannot save");

        // Reject the first step
        Object.assign(runner, {runSave:() => Promise.reject(error)});

        // Leave the error available to the calling application
        await assert.rejects(runner.execute(), error);

        // Allow navigation after a rejected task
        assert.equal(preventsUnload(), false);

        // Route the diagnostic to the configured reporter
        if(managed){

            // Include the failure in the last progress notification
            assert.equal(update.mock.calls.at(-1)?.arguments[0].error, error);

            // Avoid duplicate console diagnostics
            assert.equal(log.mock.callCount(), 0);

        }else{

            // Report the underlying cause without a viewer
            assert.equal(log.mock.calls.at(-1)?.arguments[1], error);

        }

    });

}

// Discover real registered partials beneath a specific mount
it("indexes named partials with optional script initialization and releases them", () => {

    /**
     * Reuse the native partial constructor for binding element identifiers.
     */
    class notice extends Crazypartial {}

    // Register the page's application partials
    const partials = new PartialRegister();

    // Supply one known partial type
    partials.register({notice});

    // Expose the public application registry
    Object.defineProperty(window, "Crazyobject", {configurable: true, value: {partials}});

    // Include an unknown marker and a matching marker outside the mount
    document.body.innerHTML = '<div partial="notice"></div><main><p partial="notice"></p><p partial="missing"></p></main>';

    // Restrict discovery to the mount
    const mount = document.querySelector("main")!;

    // Create a runner for this section
    const runner = new Runner();

    // Discover the partial without running it
    const preview = runner.loadPartials(mount, false);

    // Ignore unknown and unrelated markers
    assert.equal(preview.length, 1);

    // Leave the script uninitialized during discovery
    assert.equal(preview[0].scriptRunning, undefined);

    // Clear the preview before initializing the same partial
    runner.cleanPartials();

    // Load the registered behavior
    const mounted = runner.loadPartials(mount);

    // Bind the application script to the original target
    assert.ok(mounted[0].scriptRunning instanceof notice);

    // Attach the partial identifier to the element
    assert.equal(mounted[0].target.getAttribute("data-partial-id"), String(mounted[0].id));

    // Retrieve only the registered name
    assert.deepEqual(runner.getPartialName("notice"), mounted);

    // Ignore absent names
    assert.equal(runner.getPartialName("absent"), null);

    // Ignore empty requests
    assert.equal(runner.getPartialName(""), null);

    // Release all retained records
    runner.cleanPartials();

    // Confirm no stale instances remain
    assert.deepEqual(runner.getAllPartials(), []);

});
