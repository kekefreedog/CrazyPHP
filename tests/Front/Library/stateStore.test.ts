/**
 * State Store Test
 *
 * Check path validation at the internal store boundary.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import stateStore from "../../../src/Front/Library/stateStore";
import { describe, it } from "node:test";
import assert from "node:assert/strict";

/** Update
 ******************************************************
 */
describe("Front/Library/stateStore", () => {

    // Check repeated edits below a new branch
    it("creates a local sparse array and reuses it during a batch", () => {

        // Prepare an empty store
        const store = new stateStore({});

        // Group the edits into one publication
        store.batch(() => {

            // Shadow a built-in name with a local data field
            store.update(["toString", "2", "name"], "Local", false);

            // Retain the newly allocated array
            const rows = store.current()["toString"];

            // Add a sibling field
            store.update(["toString", "2", "active"], true, false);

            // Keep the draft array by reference
            assert.equal(store.current()["toString"], rows);

        });

        // Resolve the new local data
        const rows = Object.getOwnPropertyDescriptor(store.current(), "toString")?.value;

        // Check the array shape
        assert.equal(Array.isArray(rows), true);

        // Preserve missing entries
        assert.equal(Object.hasOwn(rows, 0), false);

        // Check both edits
        assert.deepEqual(rows[2], {name:"Local", active:true});

    });

    // Check creation of missing branches
    it("validates the entire path before creating containers", () => {

        // Prepare an empty store
        const store = new stateStore({});

        // Retain the original version
        const before = store.current();

        // Try each invalid segment below a missing parent
        for(const segment of ["", "prototype", "constructor", "__proto__"])

            // Request a nested field
            store.update(["missing", segment, "name"], "Local", false);

        // Reject a missing path as well
        store.update([], "Local", false);

        // Keep the original root
        assert.equal(store.current(), before);

        // Create an ordinary array branch
        store.update(["rows", "0", "name"], "Local", false);

        // Check the expected container types
        assert.deepEqual(store.current(), {rows:[{name:"Local"}]});

    });

    // Check ordinary writes and special array descriptors
    it("detaches a new field and preserves array length semantics", () => {

        // Prepare a list and a separate input record
        const store = new stateStore({rows:[1, 2, 3]});

        // Retain a caller-owned value
        const input = {name:"Local"};

        // Create a new field
        store.update(["selection"], input, false);

        // Change the caller's copy
        input.name = "External";

        // Shorten the stored array
        store.update(["rows", "length"], 1, false);

        // Verify the published values
        assert.deepEqual(store.current(), {rows:[1], selection:{name:"Local"}});

        // Keep the array length descriptor intact
        assert.deepEqual(Object.getOwnPropertyDescriptor(store.current().rows, "length"), {
            value:1, writable:true, enumerable:false, configurable:false
        });

    });

    // Check direct leaf writes
    it("rejects reserved leaf names without publishing a change", () => {

        // Prepare an existing parent
        const store = new stateStore({settings:{theme:"light"}});

        // Retain the original version
        const before = store.current();

        // Try each invalid leaf
        for(const field of ["", "prototype", "constructor", "__proto__"])

            // Request a direct write
            store.update(["settings", field], "Local", false);

        // Keep the original root
        assert.equal(store.current(), before);

        // Keep the original data
        assert.deepEqual(store.current().settings, {theme:"light"});

        // Update an ordinary leaf
        store.update(["settings", "theme"], "dark", false);

        // Verify the ordinary write
        assert.equal(store.current().settings.theme, "dark");

    });

    // Check deletion when an inherited name becomes visible again
    it("deletes a local field once and leaves the previous version intact", () => {

        // Shadow a built-in name with ordinary data
        const store = new stateStore({settings:{toString:"Local", theme:"dark"}});

        // Retain the published version
        const before = store.current();

        // Delete the local field
        store.update(["settings", "toString"], undefined, true);

        // Retain the changed version
        const after = store.current();

        // Check the previous data
        assert.equal(before.settings.toString, "Local");

        // Keep the remaining field
        assert.deepEqual(after.settings, {theme:"dark"});

        // Ignore deletion of an inherited name
        store.update(["settings", "toString"], undefined, true);

        // Suppress a redundant publication
        assert.equal(store.current(), after);

    });

    // Check direct deletions
    it("preserves reserved data and supports normal object and array deletions", () => {

        // Prepare existing fields and an array
        const store = new stateStore({settings:{prototype:{name:"Default"}, theme:"dark"}, rows:[1, 2]});

        // Retain the original version
        const before = store.current();

        // Request deletion through a reserved ancestor
        store.update(["settings", "prototype", "name"], undefined, true);

        // Request deletion of a reserved leaf
        store.update(["settings", "prototype"], undefined, true);

        // Keep the original version
        assert.equal(store.current(), before);

        // Delete a normal field
        store.update(["settings", "theme"], undefined, true);

        // Delete an array element
        store.update(["rows", "0"], undefined, true);

        // Check the remaining data
        assert.deepEqual(store.current(), {settings:{prototype:{name:"Default"}}, rows:[2]});

    });

    // Check an update through an existing array entry
    it("copies only the edited branch and preserves the previous version", () => {

        // Prepare two independent rows
        const store = new stateStore({rows:[{name:"A"}, {name:"B"}]});

        // Retain the published version
        const before = store.current();

        // Change just the first row
        store.update(["rows", "0", "name"], "Updated", false);

        // Read the new rows
        const rows = store.current().rows;

        // Preserve the original records
        assert.deepEqual(before.rows, [{name:"A"}, {name:"B"}]);

        // Verify the updated record
        assert.deepEqual(rows[0], {name:"Updated"});

        // Keep the untouched record by reference
        assert.equal(rows[1], before.rows[1]);

        // Preserve the existing array slot flags
        assert.deepEqual(Object.getOwnPropertyDescriptor(rows, "0"), {
            value:rows[0], writable:true, enumerable:true, configurable:true
        });

    });

    // Check an existing branch during a batch
    it("rejects reserved ancestors without changing an existing draft", () => {

        // Keep a legacy field in the initial data
        const store = new stateStore({settings:{prototype:{label:"Default"}}});

        // Retain the committed version
        const before = store.current();

        // Apply valid and invalid edits in one batch
        store.batch(() => {

            // Stage a valid sibling change
            store.update(["settings", "theme"], "dark", false);

            // Attempt to change the legacy field
            store.update(["settings", "prototype", "label"], "Changed", false);

            // Keep the shared branch intact
            assert.equal(store.current().settings.prototype, before.settings.prototype);

        });

        // Publish only the valid edit
        assert.deepEqual(store.current().settings, {theme:"dark", prototype:{label:"Default"}});

    });

});

// Compare dates by instant across independent state snapshots
it("distinguishes timestamps from plain state objects", async() => {

    // Load the same equality operation used by the store
    const {equal} = await import("../../../src/Front/Library/stateValues");

    // Use a fixed UTC instant
    const instant = new Date("2026-03-01T10:00:00Z");

    // Recognize an equal instant with a different offset
    assert.ok(equal(instant, new Date("2026-03-01T11:00:00+01:00")));

    // Preserve a one millisecond difference
    assert.equal(equal(instant, new Date(instant.getTime() + 1)), false);

    // Do not consider an empty object a date
    assert.equal(equal({}, instant), false);

});
