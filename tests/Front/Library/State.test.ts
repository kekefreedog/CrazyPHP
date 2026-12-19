/**
 * Frontend State Tests
 *
 * Exercise application snapshots, page isolation and subscription ownership.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import State from "../../../src/Front/Library/State";
import {afterEach, it, mock} from "node:test";
import assert from "node:assert/strict";

// Isolate each test from previous subscribers and values
afterEach(() => {

    // Dispose named listeners
    State.delete().event();

    // Restore data and dynamic methods
    State.get().reset();

});

// Verify all routes into the page namespace agree
it("round-trips root, page and partial paths with detached snapshots", () => {

    // Prepare page data
    const input = {items: [{id: 1}, {id: 2}]};

    // Write the page
    State.set().page("Home", input);

    // Modify the source after saving
    input.items[0].id = 99;

    // Add another page through the root API
    State.set().data("_page.Schedule.rows.0.hours", 8);

    // Set a shared value
    State.set().data("_global.enabled", false);

    // Set a shared partial
    State.set().globalPartial("toolbar", {count: 0});

    // Verify input isolation
    assert.equal(State.get().data("_page.Home.items.0.id"), 1);

    // Verify nested array construction
    assert.deepEqual(State.get().page("Schedule", "rows"), [{hours: 8}]);

    // Verify falsy values
    assert.equal(State.get().data("_global.enabled"), false);

    // Verify partial access
    assert.equal(State.get().globalPartial("toolbar.count"), 0);

    // Change a detached aggregate
    State.get().all()._page.Home.items.length = 0;

    // Remove an item by root path
    State.delete().data("_page.Home.items.0");

    // Verify array compaction
    assert.deepEqual(State.get().page("Home.items"), [{id: 2}]);

    // Remove a complete page
    State.delete().page("Schedule");

    // Verify the aggregated pages
    assert.deepEqual(State.get().data("_page"), {Home: {items: [{id: 2}]}});

    // Remove the shared partial
    State.delete().globalPartial("toolbar");

    // Verify removal
    assert.equal(State.get().globalPartial("toolbar"), null);

});

// Exercise the data reset and dynamic method contracts
it("deletes top-level keys, resets data and optionally keeps methods", () => {

    // Register a custom method
    State.set().method("answer", () => 42);

    // Create a top-level key
    State.set().data("temporary", "value");

    // Verify the same root path can be read
    assert.equal(State.get().data("temporary"), "value");

    // Remove the key
    State.delete().data("temporary");

    // Confirm the store did not merge it back
    assert.equal(State.get().data("temporary"), null);

    // Populate shared data
    State.set().data("_global.language", "fr");

    // Populate a page
    State.set().page("Home", {search: "test"});

    // Clear all data
    State.delete().all();

    // Verify the empty schema
    assert.deepEqual(State.get().all(), {_page: {}, _global: {}, _partial: {}});

    // Check method retention
    assert.equal(State.get().method("answer")(), 42);

    // Clear dynamic methods too
    State.get().reset();

    // Verify disposal
    assert.equal(State.get().method("answer"), undefined);

});

// Exercise individual unsubscribe handles
it("isolates selector changes, replacements and same-function subscriptions", () => {

    // Prepare a page listener
    const callback = mock.fn();

    // Select a target page
    const options = {context: "page", target: "Home"} as const;

    // Prepare the initial page
    State.set().page("Home", {search: "", count: 1});

    // Register two selectors with the same callback
    State.set().event("search", callback, "_page.Home.search", options);

    // Watch another field independently
    State.set().event("count", callback, "_page.Home.count", options);

    // Change an unrelated page
    State.set().page("Schedule.search", "a");

    // Repeat the same value
    State.set().page("Home.search", "");

    // Trigger one change
    State.set().page("Home.search", "a");

    // Check the previous and current page snapshots
    assert.deepEqual(callback.mock.calls.map(call => call.arguments), [
        [{search: "a", count: 1}, {search: "", count: 1}],
    ]);

    // Prepare a replacement
    const replacement = mock.fn();

    // Replace only the named listener
    State.set().event("search", replacement, "_page.Home.search", options);

    // Change the selected field
    State.set().page("Home.search", "b");

    // Remove the replacement
    State.delete().event("search");

    // Verify later changes are ignored
    State.set().page("Home.search", "c");

    // Trigger the other selector
    State.set().page("Home.count", 2);

    // Verify the original callback still serves the second selector
    assert.equal(callback.mock.callCount(), 2);

    // Verify the replacement ran exactly once
    assert.equal(replacement.mock.callCount(), 1);

});

// Verify the live store remains authoritative for raw consumers
it("preserves subscriptions when accessing the live store and leaves external subscribers attached", () => {

    // Populate the page
    State.set().page("Home", {search: "first"});

    // Prepare a page subscription
    const page = mock.fn();

    // Watch a page path before accessing the raw store
    State.set().event("page", page, "_page.Home.search", {context: "page", target: "Home"});

    // Capture the raw store
    const store = State.get().store();

    // Verify that joining stores was silent
    assert.equal(page.mock.callCount(), 0);

    // Prepare an independent consumer
    const external = mock.fn();

    // Attach directly
    const unsubscribe = store.subscribe(external);

    // Prepare a whole-store callback
    const root = mock.fn();

    // Subscribe to all changes
    State.set().event("root", root);

    // Update through the raw API
    store.setState(() => ({_page: {Home: {search: "next"}}}));

    // Verify page projection
    assert.deepEqual(page.mock.calls[0].arguments, [{search: "next"}, {search: "first"}]);

    // Confirm the root snapshot
    assert.deepEqual(root.mock.calls[0].arguments[0], State.get().all());

    // Remove named subscriptions
    State.delete().event();

    // Update through the wrapper
    State.set().page("Home.search", "last");

    // Check the live raw store
    assert.equal(store.getState()._page.Home.search, "last");

    // Check external subscription ownership
    assert.equal(external.mock.callCount(), 2);

    // Verify removal of named callbacks
    assert.equal(root.mock.callCount(), 1);

    // Release the raw subscriber
    unsubscribe();

    // Clear all data through the wrapper
    State.delete().all();

    // Verify that the retained store also reset
    assert.deepEqual(store.getState(), State.defaultSchema);

});

// Delete one application method without resetting the store
it("removes a dynamic method without touching built-in methods", () => {

    // Register the method
    State.set().method("total", () => 10);

    // Check the binding
    assert.equal(State.get().method("total")(), 10);

    // Remove the method
    State.delete().method("total");

    // Release the application method
    assert.equal(State.get().method("total"), undefined);

    // Reject deletion of a framework method
    State.delete().method("reset");

    // Preserve the framework API
    assert.equal(typeof State.get().reset, "function");

});
