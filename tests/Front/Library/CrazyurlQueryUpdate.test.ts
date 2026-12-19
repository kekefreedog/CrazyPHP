/**
 * Crazyurl Query Update Test
 *
 * Regression tests for adding and updating browser query parameters and
 * for serializing bracketed query keys.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import {afterEach, beforeEach, describe, it} from "node:test";
import Crazyurl from "../../../src/Front/Library/Crazyurl";
import assert from "node:assert/strict";
import {JSDOM} from "jsdom";

/** Original browser global descriptor */
const originalWindow = Object.getOwnPropertyDescriptor(globalThis, "window");

/** Isolated browser document */
let dom:JSDOM;

/**
 * Read Query
 *
 * @returns {Array<[string, string]>} Decoded query pairs of the current URL
 */
const readQuery = ():Array<[string, string]> => Array.from(new URLSearchParams(window.location.search));

// Install a browser with history support
beforeEach(() => {

    // Start with existing filters
    dom = new JSDOM("", {url: "https://toolkit.test/reports?view=list&flag=false&note=old&tags[]=a"});

    // Install the browser window
    Object.defineProperty(globalThis, "window", {value: dom.window, configurable: true, writable: true});

});

// Restore the previous global
afterEach(() => {

    // Release the document
    dom.window.close();

    // Restore an existing descriptor
    if(originalWindow)

        // Reinstate the original window
        Object.defineProperty(globalThis, "window", originalWindow);

    else

        // Remove the test window
        Reflect.deleteProperty(globalThis, "window");

});

// Verify appending query parameters
describe("Crazyurl.addQueryParameters", () => {

    // Replace scalars and append new keys
    it("sets existing scalar keys and appends new and array keys", () => {

        // Apply mixed values
        const url = Crazyurl.addQueryParameters({
            view: "cards",
            flag: true,
            note: "",
            page: 2,
            archived: false,
            owner: null,
            "tags[]": "b",
        });

        // Return the absolute URL
        assert.equal(url, window.location.href);

        // Replace existing keys and append the rest
        assert.deepEqual(readQuery(), [
            ["view", "cards"],
            ["flag", "true"],
            ["note", ""],
            ["tags[]", "a"],
            ["page", "2"],
            ["archived", "false"],
            ["owner", ""],
            ["tags[]", "b"],
        ]);

    });

    // Never overwrite list keys
    it("appends repeated array keys even for booleans and empty values", () => {

        // Start with repeated list values
        window.history.replaceState(null, "", "/reports?ids[]=1&on[]=true&blank[]=");

        // Add one more of each type
        Crazyurl.addQueryParameters({"ids[]": 2, "on[]": false, "blank[]": null});

        // Keep previous list entries
        assert.deepEqual(readQuery(), [
            ["ids[]", "1"],
            ["on[]", "true"],
            ["blank[]", ""],
            ["ids[]", "2"],
            ["on[]", "false"],
            ["blank[]", ""],
        ]);

    });

    // Accept browser parameter objects
    it("accepts URLSearchParams input", () => {

        // Apply browser parameters
        Crazyurl.addQueryParameters(new URLSearchParams("view=grid&sort=name"));

        // Replace and append values
        assert.equal(new URLSearchParams(window.location.search).get("view"), "grid");

        // Append the new key
        assert.equal(new URLSearchParams(window.location.search).get("sort"), "name");

    });

    // Build nested keys when an explicit parent path is supplied
    it("scopes filters to the requested parent", () => {

        // Supply multiple sibling filters
        Crazyurl.addQueryParameters({status: "open", page: 2}, "filters");

        // Inspect the final address
        const params = new URLSearchParams(window.location.search);

        // Keep the text filter
        assert.equal(params.get("filters[status]"), "open");

        // Preserve the second field
        assert.equal(params.get("filters[page]"), "2");

    });

});

// Verify updating query parameters
describe("Crazyurl.updateQueryParameters", () => {

    // Accept browser parameter objects
    it("accepts URLSearchParams input", () => {

        // Apply browser parameters
        const url = Crazyurl.updateQueryParameters(new URLSearchParams("view=grid&page=3"));

        // Return the absolute URL
        assert.equal(url, window.location.href);

        // Update and add the values
        assert.deepEqual(readQuery(), [["view", "grid"], ["flag", "false"], ["note", "old"], ["tags[]", "a"], ["page", "3"]]);

    });

    // Build nested keys when an explicit parent path is supplied
    it("scopes filters to the requested parent", () => {

        // Supply multiple sibling filters
        Crazyurl.updateQueryParameters({status: "open", page: 2}, "filters");

        // Inspect the final address
        const params = new URLSearchParams(window.location.search);

        // Keep the text filter
        assert.equal(params.get("filters[status]"), "open");

        // Preserve the second field
        assert.equal(params.get("filters[page]"), "2");

    });

});

// Verify bracket key serialization
describe("Crazyurl.toQueryString", () => {

    // Nest bracket keys under the prefix
    it("moves bracketed keys under the prefix", () => {

        // Serialize a prefixed bracket key
        assert.equal(decodeURI(Crazyurl.toQueryString({"ids[]": 1, "ids[x]": 2}, "where")), "where[ids][]=1&where[ids][x]=2");

        // Serialize a bracket key without prefix
        assert.equal(decodeURI(Crazyurl.toQueryString({"ids[]": 1})), "ids[]=1");

    });

    // Serialize own fields only
    it("skips inherited fields", () => {

        // Prepare an object with an inherited field
        const values = Object.assign(Object.create({inherited: 1}), {own: 2});

        // Serialize only own fields
        assert.equal(Crazyurl.toQueryString(values), "own=2");

    });

});
