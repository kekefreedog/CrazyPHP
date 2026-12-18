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
