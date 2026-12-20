/**
 * State Integration Tests
 *
 * @package    kzarshenas/crazyphp
 */

/**
 * Dependances
 */
import {equal, read, snapshot} from "../../../src/Front/Library/stateValues";
import Crazypage from "../../../src/Front/Library/Crazypage";
import State from "../../../src/Front/Library/State";
import {EventEmitter, once} from "node:events";
import {afterEach, it, mock} from "node:test";
import assert from "node:assert/strict";

// Isolate each case from shared and page subscriptions
afterEach(() => {

    // Dispose all direct and named listeners
    State.get().store().destroy();

    // Restore data and methods
    State.get().reset();

});

// Reject actual asynchronous callbacks before they register any side effects
it("rejects an asynchronous event wait before subscribing and restores immediate writes", () => {

    // Prepare the event source
    const source = new EventEmitter();

    // Use a native async callback independent of TypeScript's compilation target
    const wait = once.bind(null, source, "ready");

    // Reject the wait before it starts
    assert.throws(() => State.batch(wait), /synchronous callback/);

    // Leave no listener waiting outside the transaction
    assert.equal(source.listenerCount("ready"), 0);

    // Confirm immediate edits resume after rejection
    State.set().page("Home.loaded", true);

    // Read the committed update
    assert.equal(State.get().page("Home.loaded"), true);

});

// Keep user-defined methods separate from the framework API
it("allows application method replacement while protecting built-ins and unnamed partials", () => {

    // Remember the framework implementation
    const original = State.get().page;

    // Try to override a framework method
    State.set().method("page", () => "override");

    // Preserve the original binding
    assert.equal(State.get().page, original);

    // Register the first application implementation
    State.set().method("caption", () => "first");

    // Replace the application-owned binding
    State.set().method("caption", () => "second");

    // Resolve the new implementation
    assert.equal(State.get().method("caption")(), "second");

    // Ignore writes without a partial name
    assert.equal(State.set().globalPartial("", {value: 1}), null);

    // Preserve the shared namespace
    assert.deepEqual(State.get().all()._partial, {});

});

// Supply a complete detached replacement through the stable store handle
it("isolates custom resets and ignores an empty update from a JavaScript callback", () => {

    // Retain a single handle across resets
    const store = State.get().store();

    // Supply a complete initial document
    const initial = {_global: {locale: "fr"}, _page: {}, _partial: {}};

    // Reset directly to the custom document
    store.resetState(initial);

    // Mutate the caller's original object
    initial._global.locale = "en";

    // Observe subsequent publications
    const changed = mock.fn();

    // Watch the entire store
    store.subscribe(changed);

    // Simulate a JavaScript updater without a return value
    Reflect.apply(store.setState, store, [() => undefined]);

    // Skip empty updates
    assert.equal(changed.mock.callCount(), 0);

    // Keep the isolated reset value intact
    assert.equal(State.get().data("_global.locale"), "fr");

    // Reset to the built-in schema
    store.resetState();

    // Deliver the restored document and previous custom value
    assert.deepEqual(changed.mock.calls[0].arguments, [State.defaultSchema, {_global: {locale: "fr"}, _page: {}, _partial: {}}]);

});

// Verify subscriptions that intentionally omit selectors
it("resolves the active page on each delivery and keeps unscoped selections at the root", context => {

    // Save the browser global for the surrounding tests
    const previous = Object.getOwnPropertyDescriptor(globalThis, "window");

    // Start on the home page
    let active = "Home";

    // Restore the original environment even after a failed assertion
    context.after(() => {

        // Restore the existing descriptor when present
        if(previous)

            // Return the previous window
            Object.defineProperty(globalThis, "window", previous);

        else

            // Remove the test window
            Reflect.deleteProperty(globalThis, "window");

    });

    // Expose the current page dynamically
    Object.defineProperty(globalThis, "window", {
        configurable: true,
        value: {Crazyobject: {currentPage: {get: () => ({name: active})}}}
    });

    // Track page deliveries
    const page = mock.fn();

    // Track root deliveries without a selector
    const root = mock.fn();

    // Observe only changes to the first page
    const home = mock.fn();

    // Observe the active page without fixing a target
    State.set().event("page", page, undefined, {context: "page"});

    // Request selected snapshots without narrowing the root
    State.set().event("root", root, undefined, {payload: "selection"});

    // Filter entire root snapshots using application equality
    State.set().event("home", home, undefined, {
        equality: (next, previous) => next._page.Home?.title === previous._page.Home?.title
    });

    // Publish the home page
    State.set().page("Home", {title: "Welcome"});

    // Navigate before the next delivery
    active = "Reports";

    // Publish a second page
    State.set().page("Reports", {title: "Totals"});

    // Resolve the current page without an explicit name
    assert.deepEqual(State.get().page(), {title: "Totals"});

    // Suppress unrelated page writes through the root comparator
    assert.equal(home.mock.callCount(), 1);

    // Resolve both current and previous values against the active page
    assert.deepEqual(page.mock.calls.map(call => call.arguments), [[{title: "Welcome"}, null], [{title: "Totals"}, null]]);

    // Retain both pages in the full selection
    assert.deepEqual(root.mock.calls[1].arguments[0]._page, {Home: {title: "Welcome"}, Reports: {title: "Totals"}});

    // Preserve only the prior page in the earlier snapshot
    assert.deepEqual(root.mock.calls[1].arguments[1]._page, {Home: {title: "Welcome"}});

});

// Observe page registration through the public page API
class testPage extends Crazypage {

    /** Register this instance's event list */
    public onReady = () => this.registerEvents(this.statePageEvents ?? []);

}

// Check both page and selected payloads
it("preserves detached page arguments and supports typed selected values", () => {

    // Initialize two unrelated fields
    State.set().page("Home", {rows: [{id: 1}], view: "grid"});

    // Instantiate the real page base class
    const page = new testPage({name: "Home"});

    // Track the original payload contract
    const legacy = mock.fn();

    // Capture selected data independently
    const values:number[][] = [];

    // Supply a typed selection
    const rows:stateEvent<{id:number}[]> = {
        name: "rows",
        selector: "rows",
        payload: "selection",
        equality: "shallow",
        callback: (next, previous) => {

            // Record the detached values
            values.push([next[0].id, previous[0].id]);

            // Try to modify both snapshots
            next[0].id = 99;

            // Remove all old rows
            previous.length = 0;

        }
    };

    // Register the same handlers twice
    page.statePageEvents = [rows, {name: "all", selector: "rows", callback: legacy}];

    // Mount
    page.onReady();

    // Simulate repeated initialization
    page.onReady();

    // Update an unrelated field
    State.set().page("Home.view", "report");

    // Change the observed record
    State.set().page("Home.rows.0.id", 2);

    // Check isolated selected data
    assert.deepEqual(values, [[2, 1]]);

    // Check independent page snapshots
    assert.deepEqual(legacy.mock.calls[0].arguments, [
        {rows: [{id: 2}], view: "report"}, {rows: [{id: 1}], view: "report"}
    ]);

    // Verify user changes did not leak
    assert.equal(State.get().page("Home.rows.0.id"), 2);

    // Simulate SPA disposal
    State.get().releasePageEvents();

    // Verify the registry released both handlers
    assert.deepEqual(State.get().event(), {});

});

// Exercise comparison policies with shared and replaced ancestors
it("compares selections before making isolated callback snapshots", () => {

    // Seed two nested levels
    State.set().page("Home", {project: {child: {id: 1}}, flag: 1});

    // Count each equality strategy
    const calls = {deep: 0, shallow: 0, reference: 0, custom: 0};

    // Compare built-in strategies
    for(const equality of ["deep", "shallow", "reference"] as const)

        // Subscribe to the same selection
        State.set().event(equality, () => calls[equality]++, "_page.Home.project", {equality, payload: "selection"});

    // Track custom comparisons separately from deliveries
    const compare = mock.fn((next, old) => {

        // Compare by a domain field
        const result = next.child.id === old.child.id;

        // Attempt to corrupt the new branch
        next.child.id = -1;

        // Attempt to corrupt the prior branch
        old.child.id = -2;

        // Return result
        return result;

    });

    // Register a custom comparison strategy
    State.set().event("custom", () => calls.custom++, "_page.Home.project", {equality: compare});

    // Preserve the project reference
    State.set().page("Home.flag", 2);

    // Skip user code on the shared branch
    assert.equal(compare.mock.callCount(), 0);

    // Replace an ancestor with a changed sibling
    State.set().page("Home", {project: {child: {id: 1}}, flag: 3});

    // Expect structural comparison to suppress only equal data
    assert.deepEqual(calls, {deep: 0, shallow: 1, reference: 1, custom: 0});

    // Trigger all strategies
    State.set().page("Home.project.child.id", 2);

    // Confirm custom comparison could not mutate storage
    assert.equal(State.get().page("Home.project.child.id"), 2);

    // Compare total deliveries
    assert.deepEqual(calls, {deep: 1, shallow: 2, reference: 2, custom: 1});

});

// Verify the outer batch owns all nested modifications
it("publishes once across pages and reuses a large pending array safely", () => {

    // Prepare ten thousand records
    const input = Array.from({length: 10000}, (_, id) => ({id}));

    // Store an independent copy
    State.set().page("Home.rows", input);

    // Track the full publication
    const changed = mock.fn();

    // Register a direct subscriber
    const raw = State.get().store();

    // Observe the whole transaction
    raw.subscribe(changed);

    // Count selected events
    const selected = mock.fn();

    // Observe a single row
    State.set().event("first", selected, "_page.Home.rows.0", {payload: "selection"});

    // Stage dependent edits
    const result = State.batch(() => {

        // Modify every record
        for(let index = 0; index < input.length; index++)

            // Write one leaf in the collection
            State.set().page("Home.rows." + index + ".id", index + 10);

        // Nest a second update
        State.batch(() => {

            // Read the pending value
            assert.equal(State.get().page("Home.rows.0.id"), 10);

            // Edit it again
            State.set().page("Home.rows.0.id", 42);

            // Delete an item from the pending collection
            State.delete().page("Home.rows.1");

            // Write through the direct interface
            raw.setState(() => ({_global: {active: true}}));

        });

        // Verify read isolation inside the batch
        raw.getState()._page.Home.rows.length = 0;

        // Check splice semantics
        assert.equal(State.get().page("Home.rows.1.id"), 12);

        // Write another page
        State.set().page("Other.zoom", 1.5);

        // Reject premature publication
        assert.equal(changed.mock.callCount(), 0);

        // Capture the pending scalar
        const result = State.get().page("Home.rows.0.id");

        // Return result
        return result;

    });

    // Preserve the synchronous return value
    assert.equal(result, 42);

    // Check one publication
    assert.equal(changed.mock.callCount(), 1);

    // Check one selected callback with the original previous value
    assert.deepEqual(selected.mock.calls.map(call => call.arguments), [[{id: 42}, {id: 0}]]);

    // Confirm the prior collection was never mutated
    assert.deepEqual(changed.mock.calls[0].arguments[1]._page.Home.rows, input);

    // Confirm both stores see the final state
    assert.deepEqual(changed.mock.calls[0].arguments[0], State.get().all());

});

// Define rollback and subscriber error boundaries
it("rolls back escaped edit errors, skips net-zero batches and retains committed subscriber writes", () => {

    // Seed a nested record
    State.set().page("Home.items", [{value: 1}]);

    // Observe every publication
    const changed = mock.fn();

    // Attach the observer
    State.get().store().subscribe(changed);

    // Throw from a nested batch
    assert.throws(() => State.batch(() => {

        // Stage a replacement
        State.set().page("Home.items.0.value", 2);

        // Fail a nested operation
        State.batch(() => {

            // Splice inside the private copy
            State.delete().page("Home.items.0");

            // Abort the outer batch
            throw new Error("abort");

        });

    }), /abort/);

    // Reject promise-based batches
    assert.throws(() => State.batch(() => Promise.resolve()), /synchronous/);

    // Restore the original value before publishing
    State.batch(() => {

        // Change the record
        State.set().page("Home.items.0.value", 5);

        // Restore the field
        State.set().page("Home.items.0.value", 1);

    });

    // Check for unnecessary publications
    assert.equal(changed.mock.callCount(), 0);

    // Fail while delivering committed data
    State.set().event("fail", () => {

        // Propagate the application failure
        throw new Error("listener");

    });

    // Require synchronous propagation
    assert.throws(() => State.batch(() => State.set().page("Home.items.0.value", 3)), /listener/);

    // Verify the commit survived
    assert.equal(State.get().page("Home.items.0.value"), 3);

    // Remove the failed callback
    State.delete().event("fail");

    // Resume immediate publication
    State.set().page("Home.items.0.value", 4);

    // Verify normal operation
    assert.equal(changed.mock.callCount(), 2);

});

// Check synchronous reentrant delivery
it("advances each selector before a nested write and retains registration order", () => {

    // Record callback order
    const trace:string[] = [];

    // Register the first observer
    State.set().event("first", () => {

        // Enter the outer listener
        trace.push("start");

        // Trigger the second event
        State.set().page("Home.b", 1);

        // Finish the outer listener
        trace.push("end");

    }, "_page.Home.a");

    // Register an observer that must fire only once
    State.set().event("second", (next, previous) => trace.push([next, previous].join("/")), "_page.Home.b", {payload: "selection"});

    // Start the chain at commit
    State.batch(() => State.set().page("Home.a", 1));

    // Check synchronous nesting
    assert.deepEqual(trace, ["start", "1/", "end"]);

});

// Preserve raw compatibility and isolate all object boundaries
it("protects the raw store, selectors, server state and stale unsubscribe handles", () => {

    // Obtain the public store
    const raw = State.get().store();

    // Supply a mutable object
    const page = {id: 1};

    // Force a complete replacement
    raw.setState(() => ({_page: {Home: page}}), true);

    // Change the caller's object
    page.id = 55;

    // Change the returned server state
    raw.getServerState()._page.test = true;

    // Verify isolation
    assert.equal(raw.getServerState()._page.test, undefined);

    // Track primitive deliveries
    const listener = mock.fn();

    // Mutate the selector input
    const off = raw.subscribe(listener, state => {

        // Capture the selected field
        const result = state._page.Home.id;

        // Attempt to modify the live root
        state._page.Home.id = 77;

        // Return result
        return result;

    }, {payload: "selection"});

    // Verify the selector did not alter the value
    assert.equal(State.get().page("Home.id"), 1);

    // Trigger a notification
    State.set().page("Home.id", 2);

    // Verify the selected arguments
    assert.deepEqual(listener.mock.calls[0].arguments, [2, 1]);

    // Unsubscribe directly
    assert.equal(off(), true);

    // Re-register the same callback
    raw.subscribe(listener);

    // Reject a stale handle
    assert.equal(off(), false);

    // Notify only the active subscription
    State.set().page("Home.id", 3);

    // Verify total deliveries
    assert.equal(listener.mock.callCount(), 2);

});

// Cover supported data types and invalid paths
it("detaches maps, sets, dates, expressions, sparse arrays and binary views", () => {

    // Build nested values
    const data = {
        date: new Date(42), regex: /test/gi, items: new Set([{id: 1}]),
        map: new Map([["row", {id: 1}]]), bytes: new Uint8Array([5]), list: [1, , 3]
    };

    // Write the page
    State.set().page("Home", data);

    // Capture an expected copy
    const expected = structuredClone(data);

    // Change a source collection
    data.map.clear();

    // Change a returned collection
    State.get().page("Home.items").clear();

    // Change a detached timestamp
    State.get().page("Home.date").setTime(1);

    // Attempt prototype traversal
    State.set().page("Home.__proto__.flag", true);

    // Delete a missing nested record
    State.delete().page("Home.missing.0");

    // Confirm isolation
    assert.deepEqual(State.get().page("Home"), expected);

});

// Preserve subscription ownership across replacement and direct disposal
it("rejects stale handles and releases each retired page without disturbing unrelated listeners", () => {

    // Track application events independently
    const shared = mock.fn();

    // Register the persistent observer
    State.set().event("shared", shared, "_page.Home.id");

    // Mount and retire many instances
    for(let visit = 0; visit < 200; visit++){

        // Capture a new page-local subscriber
        const local = mock.fn();

        // Attach page-owned events
        State.set().event("visit", local, "_page.Home.id", {lifetime: "page"});

        // Retain a stale disposal handle
        const stale = State.get().event("visit").unsubscribe;

        // Replace only this name
        State.set().event("visit", local, "_page.Home.id", {lifetime: "page"});

        // Keep the new registration alive
        assert.equal(stale(), false);

        // Update the page once
        State.set().page("Home.id", visit);

        // Check for duplicates
        assert.equal(local.mock.callCount(), 1);

        // Dispose the current page
        State.get().releasePageEvents();

        // Check that no retired entries remain
        assert.deepEqual(Object.keys(State.get().event()), ["shared"]);

    }

    // Check independent ownership
    assert.equal(shared.mock.callCount(), 200);

    // Exercise direct named disposal
    assert.equal(State.get().event("shared").unsubscribe(), true);

    // Release the callback reference from the registry
    assert.equal(State.get().event("shared"), null);

});

// Ensure subscriptions created mid-batch never retain private draft references
it("shares edits after caught inner errors and compares once against committed data", () => {

    // Initialize a nested selection
    State.set().page("Home.project", {id: 1});

    // Count deliveries
    const callback = mock.fn();

    // Count comparisons
    const compare = mock.fn((next, old) => next.id === old.id);

    // Share one rollback boundary
    State.batch(() => {

        // Handle an inner failure before it escapes the outer callback
        assert.throws(() => State.batch(() => {

            // Change the pending record
            State.set().page("Home.project.id", 2);

            // Abort only the inner control flow
            throw new Error("caught");

        }), /caught/);

        // Retain the staged value
        assert.equal(State.get().page("Home.project.id"), 2);

        // Subscribe during the transaction
        State.set().event("project", callback, "_page.Home.project", {payload: "selection", equality: compare});

        // Edit the same private branch again
        State.set().page("Home.project.id", 3);

        // Defer selector comparison until commit
        assert.equal(compare.mock.callCount(), 0);

    });

    // Compare exactly once
    assert.equal(compare.mock.callCount(), 1);

    // Use the pre-batch value as the previous snapshot
    assert.deepEqual(callback.mock.calls[0].arguments, [{id: 3}, {id: 1}]);

});

// Isolates snapshots of collections, regular expressions and binary ranges
it("isolates snapshots of collections, regular expressions and binary ranges", async() => {

    // Start with a byte range that does not begin at zero
    const bytes = new Uint8Array([9, 1, 2, 9]);

    // Prepare mixed state values
    const state = {map: new Map([["active", {count: 2}]]), selected: new Set([{id: 1}]), pattern: /test/gi, bytes: bytes.subarray(1, 3), buffer: bytes.buffer};

    // Copy the stored values
    const copy = snapshot(state);

    // Check deep equality
    assert.equal(equal(state, copy), true);

    // Distinguish a shared entry from a copied object
    assert.equal(equal(state.map, copy.map, false), false);

    // Compare collection entries by key
    assert.equal(equal(state.map, new Map([["inactive", {count: 2}]])), false);

    // Compare regular expression flags
    assert.equal(equal(state.pattern, /test/g), false);

    // Compare only visible bytes
    assert.equal(equal(state.bytes, new Uint8Array([1, 2])), true);

    // Modify the original buffer
    bytes[1] = 4;

    // Detect the changed bytes
    assert.equal(equal(state.bytes, copy.bytes), false);

    // Retain original bytes
    assert.deepEqual(Array.from(copy.bytes), [1, 2]);

    // Modify the original entry
    state.map.get("active")!.count = 3;

    // Preserve the snapshot
    assert.equal(copy.map.get("active")!.count, 2);

    // Compare typed arrays by type
    assert.equal(equal(copy.bytes, new Int8Array([1, 2])), false);

});

// Preserves sparse indices and reads only own state keys
it("preserves sparse indices and reads only own state keys", async() => {

    // Keep a missing array entry distinct from undefined
    const items = new Array(2);

    // Add an explicit undefined entry
    items[1] = undefined;

    // Verify the copied structure
    assert.equal(equal(items, snapshot(items)), true);

    // Distinguish a dense array
    assert.equal(equal(items, [undefined, undefined]), false);

    // Parse a key with a special JavaScript spelling
    const data = JSON.parse('{"__proto__":{"label":"own"},"count":0}');

    // Copy the value
    const copy = snapshot(data);

    // Keep the normal object prototype
    assert.equal(Object.getPrototypeOf(copy), Object.prototype);

    // Read the own property
    assert.equal(read(copy, ["__proto__", "label"]), "own");

    // Preserve zero
    assert.equal(read(copy, ["count"]), 0);

    // Ignore inherited properties
    assert.equal(read(copy, ["toString"]), null);

});
