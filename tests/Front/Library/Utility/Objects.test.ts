/**
 * Objects Test
 *
 * Tests for Front TS Objects utility methods
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */

/**
 * Dependances
 */
import Objects from "../../../../src/Front/Library/Utility/Objects";
import { describe, it } from "node:test";
import assert from "node:assert/strict";

/**
 * Objects
 *
 * Verify objects behavior.
 */
describe("Front/Library/Utility/Objects", () => {

    // Protect earlier entries when a third value shares a key
    it("appends repeated legacy values in input order", () => {

        // Collect three independent submissions
        const merged = Objects.deepMergeOld(true, {id: 4}, {id: 7}, {id: 8});

        // Preserve a flat ordered list
        assert.deepEqual(merged, {id: [4, 7, 8]});

    });

    // Merge arrays index by index
    it("retains untouched rows during partial array updates", () => {

        // Supply a replacement for the first row
        const merged = Objects.deepMerge(true, {rows: [1, 2]}, {rows: [3]});

        // Keep the remaining row
        assert.deepEqual(merged, {rows: [3, 2]});

    });

    // Compare records that change their shape
    it("reports all fields when a scalar becomes an object", () => {

        // Replace a numeric identifier with a full record
        const change = Objects.difference(false, {user: 7}, {user: {id: 7, name: "Ada"}});

        // Retain every newly introduced field
        assert.deepEqual(change, {user: {id: 7, name: "Ada"}});

    });

    // Enforce nested property descriptors
    it("rejects updates to frozen fields without mutating their owner", () => {

        // Freeze the nested object only
        const record = {user: Object.freeze({id: 7})};

        // Reject the nested write
        assert.throws(() => Objects.setValue(record, "user.id", 8), TypeError);

        // Keep the existing identifier
        assert.equal(record.user.id, 7);

    });

    /** convertToNestedObject
     ******************************************************
     */
    describe("convertToNestedObject", () => {

        it("converts dotted keys into a nested structure", () => {

            // Check result
            assert.deepEqual(
                Objects.convertToNestedObject({ "a.b": 1, "a.c": 2, d: 3 }),
                { a: { b: 1, c: 2 }, d: 3 }
            );

        });

        it("recurses into existing nested objects", () => {

            // Check result
            assert.deepEqual(
                Objects.convertToNestedObject({ a: { b: 1 }, "c.d": 2 }),
                { a: { b: 1 }, c: { d: 2 } }
            );

        });

        it("returns an empty object for an empty input", () => {

            // Check result
            assert.deepEqual(Objects.convertToNestedObject({}), {});

        });

        // NOTE: convertToNestedObject() checks `typeof obj[key] === 'object'`
        // to decide whether to recurse, but that check is also true for
        // arrays, so an array value gets walked with a `for...in` loop and
        // rebuilt as a plain object keyed by its numeric indexes instead of
        // staying an array. This assertion intentionally pins the current
        // (buggy) behavior - see conversation with the maintainer. Update it
        // to expect an actual array once convertToNestedObject is fixed.
        it("currently turns array values into index-keyed objects, see note above", () => {

            // Set result
            const result = Objects.convertToNestedObject({ a: [1, 2, 3] });

            // Check array-ness is lost
            assert.equal(Array.isArray((result as any).a), false);

            // Check result
            assert.deepEqual(result, { a: { "0": 1, "1": 2, "2": 3 } });

        });

    });

    /** flatten
     ******************************************************
     */
    describe("flatten", () => {

        it("flattens a nested object using the default separator", () => {

            // Check result
            assert.deepEqual(
                Objects.flatten({ a: { b: 1, c: { d: 2 } }, e: 3 }),
                { "a.b": 1, "a.c.d": 2, e: 3 }
            );

        });

        it("keeps arrays as leaf values instead of flattening them", () => {

            // Check result
            assert.deepEqual(
                Objects.flatten({ a: [1, 2], b: 1 }),
                { a: [1, 2], b: 1 }
            );

        });

        it("uses a custom separator when given", () => {

            // Check result
            assert.deepEqual(
                Objects.flatten({ a: { b: 1 } }, "", "_"),
                { "a_b": 1 }
            );

        });

        it("returns an empty object for an empty input", () => {

            // Check result
            assert.deepEqual(Objects.flatten({}), {});

        });

    });

    /** unflatten
     ******************************************************
     */
    describe("unflatten", () => {

        // Keep special names as data without modifying shared objects.
        it("preserves prototype-looking names as own data without changing shared prototypes", () => {

            // Capture the complete shared descriptors before expanding hostile keys.
            const before = [Object, Array, Function].map(type => Object.getOwnPropertyDescriptors(type.prototype));

            // Exercise dot and slash paths in a null-prototype filename dictionary.
            for(const separator of [".", "/"]){

                // Keep attacker-controlled keys literal even before conversion.
                const flat:Record<string, any> = Object.create(null);

                // Cover root, nested, constructor and inherited-array traversal vectors.
                for(const key of ["__proto__.polluted", "package.__proto__.nested", "constructor.prototype.polluted", "toString.folder", "hasOwnProperty.folder"]){

                    // Supply a representative delivery file list.
                    flat[key.replaceAll(".", separator)] = ["shot.exr"];

                }

                // Expand the actual production utility.
                const result = Objects.unflatten(flat, separator);

                // Preserve the public plain-object contract.
                assert.equal(Object.getPrototypeOf(result), Object.prototype);

                // Require the dangerous-looking root to be an ordinary own data property.
                assert.equal(Object.prototype.hasOwnProperty.call(result, "__proto__"), true);

                // Preserve every literal filename after JSON serialization.
                assert.deepEqual(JSON.parse(JSON.stringify(result)), JSON.parse(
                    '{"__proto__":{"polluted":["shot.exr"]},"package":{"__proto__":{"nested":["shot.exr"]}},"constructor":{"prototype":{"polluted":["shot.exr"]}},"toString":{"folder":["shot.exr"]},"hasOwnProperty":{"folder":["shot.exr"]}}'
                ));

            }

            // Detect any addition, deletion or mutation of built-in prototype properties.
            assert.deepEqual([Object, Array, Function].map(type => Object.getOwnPropertyDescriptors(type.prototype)), before);

        });

        // Cover inherited array branches after a preceding leaf assignment.
        it("does not follow prototypes when a path overlaps an existing array leaf", () => {

            // Record the shared array prototype independently of result assertions.
            const before = Object.getOwnPropertyDescriptors(Array.prototype);

            // Retain the established overlapping-path behavior without following inherited nodes.
            const result = Objects.unflatten({
                package: ["shot.exr"],
                "package/__proto__/polluted": ["other.exr"],
                "package/constructor/prototype/polluted": ["third.exr"],
            }, "/");

            // Preserve the existing array leaf.
            assert.equal(Array.isArray(result.package), true);

            // Store nested prototype-looking entries on the local leaf only.
            assert.equal(Object.prototype.hasOwnProperty.call(result.package, "__proto__"), true);

            // Leave shared arrays unchanged.
            assert.deepEqual(Object.getOwnPropertyDescriptors(Array.prototype), before);

            // Preserve the local array's normal prototype as well.
            assert.equal(Object.getPrototypeOf(result.package), Array.prototype);

        });

        // Keep reserved-looking leaf names serializable.
        it("preserves an own __proto__ leaf through JSON serialization", () => {

            // Create a literal own key rather than object-literal prototype syntax.
            const input = JSON.parse('{"__proto__":["shot.exr"],"constructor":["notes.txt"],"toString":["preview.mov"]}');

            // Expand actual literal leaf names.
            const result = Objects.unflatten(input);

            // Keep all filenames visible to downstream serializers and renderers.
            assert.equal(JSON.stringify(result), JSON.stringify(input));

            // Never replace the result object's prototype with a supplied leaf.
            assert.equal(Object.getPrototypeOf(result), Object.prototype);

        });

        it("expands dotted keys back into a nested object", () => {

            // Check result
            assert.deepEqual(
                Objects.unflatten({ "a.b": 1, "a.c.d": 2, e: 3 }),
                { a: { b: 1, c: { d: 2 } }, e: 3 }
            );

        });

        it("supports a custom separator", () => {

            // Check result
            assert.deepEqual(
                Objects.unflatten({ "a_b": 1 }, "_"),
                { a: { b: 1 } }
            );

        });

        it("returns an empty object for an empty input", () => {

            // Check result
            assert.deepEqual(Objects.unflatten({}), {});

        });

    });

    /** deepMergeOld
     ******************************************************
     */
    describe("deepMergeOld", () => {

        it("deeply merges plain objects, the later value winning", () => {

            // Check result
            assert.deepEqual(
                Objects.deepMergeOld(false, { a: 1, b: { c: 1 } }, { b: { d: 2 }, a: 3 }),
                { a: 3, b: { c: 1, d: 2 } }
            );

        });

        it("accumulates values into an array when createIfNotExists is true", () => {

            // Check result
            assert.deepEqual(
                Objects.deepMergeOld(true, { a: 1 }, { a: 2 }),
                { a: [1, 2] }
            );

        });

    });

    /** deepMerge
     ******************************************************
     */
    describe("deepMerge", () => {

        // Check the destination branch
        it("keeps inherited defaults separate when merging nested fields", () => {

            // Share a default profile
            const defaults = {profile:{name:"Default"}};

            // Prepare a destination with inherited data
            const settings = Object.create(defaults);

            // Merge an explicit profile
            const result = Objects.deepMerge(false, {settings}, {settings:{profile:{name:"Local"}}});

            // Keep the defaults unchanged
            assert.equal(defaults.profile.name, "Default");

            // Check the local data
            assert.equal(result.settings.profile.name, "Local");

        });

        // Check literal fields in both initialization modes
        it("merges reserved field names as data", () => {

            // Exercise both initialization modes
            for(const create of [false, true]){

                // Merge a literal field
                const result = Objects.deepMerge(create, {["__proto__"]:"label"});

                // Check the stored value
                assert.equal(Object.getOwnPropertyDescriptor(result, "__proto__")?.value, "label");

                // Keep the original prototype
                assert.equal(Object.getPrototypeOf(result), Object.prototype);

            }

        });

        it("deeply merges plain objects, the later value winning", () => {

            // Check result
            assert.deepEqual(
                Objects.deepMerge(false, { a: 1, b: { c: 1 } }, { b: { d: 2 }, a: 3 }),
                { a: 3, b: { c: 1, d: 2 } }
            );

        });

        it("overwrites an existing key even when createIfNotExists is false", () => {

            // Check result
            assert.deepEqual(
                Objects.deepMerge(false, { a: 1 }, { a: 2 }),
                { a: 2 }
            );

        });

        it("merges arrays index by index", () => {

            // Check result
            assert.deepEqual(
                Objects.deepMerge(false, { a: [1, 2] }, { a: [9] }),
                { a: [9, 2] }
            );

        });

        it("ignores null/undefined sources and keeps the current target", () => {

            // Check result
            assert.deepEqual(
                Objects.deepMerge(false, { a: 1 }, null),
                { a: 1 }
            );

        });

        it("returns an empty object when no input is given", () => {

            // Check result
            assert.deepEqual(Objects.deepMerge(false), {});

        });

    });

    /** deepMergeWithSeparator
     ******************************************************
     */
    describe("deepMergeWithSeparator", () => {

        // Check inherited string handling
        it("joins only local values and preserves literal keys", () => {

            // Inherit a label that must stay out of the result
            const settings = Object.create({label:"Default"});

            // Merge two local labels and a literal field
            const result = Objects.deepMergeWithSeparator(false, "/", {settings},
                {settings:{label:"A"}}, {settings:{label:"B", ["__proto__"]:"literal"}}
            );

            // Join local labels only
            assert.equal(result.settings.label, "A/B");

            // Check the literal field
            assert.equal(Object.getOwnPropertyDescriptor(result.settings, "__proto__")?.value, "literal");

        });

        it("concatenates string leaves with the given separator", () => {

            // Check result
            assert.deepEqual(
                Objects.deepMergeWithSeparator(true, ",", { a: "x" }, { a: "y" }),
                { a: "x,y" }
            );

        });

        it("deeply merges nested string leaves", () => {

            // Check result
            assert.deepEqual(
                Objects.deepMergeWithSeparator(true, "-", { a: { b: "x" } }, { a: { b: "y" } }),
                { a: { b: "x-y" } }
            );

        });

    });

    /** sortByKey
     ******************************************************
     */
    describe("sortByKey", () => {

        it("sorts entries by their numeric orderKey property", () => {

            // Check result
            assert.deepEqual(
                Objects.sortByKey({
                    x: { order: 2 },
                    y: { order: 1 },
                }),
                {
                    y: { order: 1 },
                    x: { order: 2 },
                }
            );

        });

        it("excludes entries whose orderKey is missing or not a positive number", () => {

            // Set result
            const result = Objects.sortByKey({
                x: { order: 2 },
                z: { order: 0 },
                w: {},
            });

            // Check result
            assert.deepEqual(result, { x: { order: 2 } });

        });

        it("supports a custom orderKey name", () => {

            // Check result
            assert.deepEqual(
                Objects.sortByKey({ x: { rank: 2 }, y: { rank: 1 } }, "rank"),
                { y: { rank: 1 }, x: { rank: 2 } }
            );

        });

    });

    /** setValue
     ******************************************************
     */
    describe("setValue", () => {

        // Check ownership during path traversal
        it("creates a local branch when the path starts with an inherited object", () => {

            // Share a default profile through the prototype
            const defaults = {profile:{name:"Default"}};

            // Create a separate destination
            const target = Object.create(defaults);

            // Set the local name
            Objects.setValue(target, "profile.name", "Local");

            // Check the inherited profile
            assert.deepEqual(defaults.profile, {name:"Default"});

            // Require a local profile
            assert.equal(Object.hasOwn(target, "profile"), true);

            // Check the local value
            assert.deepEqual(target.profile, {name:"Local"});

        });

        // Check accessor isolation
        it("creates a branch without reading a getter", () => {

            // Provide an accessor that must stay idle
            const target = Object.defineProperty({}, "profile", {
                configurable:true, get:() => assert.fail("Unexpected getter")
            });

            // Write through an array path
            Objects.setValue(target, ["profile", "name"], "Local");

            // Check the new data property
            assert.deepEqual(target, {profile:{name:"Local"}});

        });

        it("sets a nested value using a dotted string path", () => {

            // Set input
            const obj:any = { a: { b: 1 } };

            // Set value
            Objects.setValue(obj, "a.c", 5);

            // Check result
            assert.deepEqual(obj, { a: { b: 1, c: 5 } });

        });

        it("creates the intermediate objects when they don't exist", () => {

            // Set input
            const obj:any = {};

            // Set value
            Objects.setValue(obj, "x.y", 10);

            // Check result
            assert.deepEqual(obj, { x: { y: 10 } });

        });

        it("accepts an already-split array path and ignores the separator", () => {

            // Set input
            const obj:any = {};

            // Set value
            Objects.setValue(obj, ["x", "y"], 10, null);

            // Check result
            assert.deepEqual(obj, { x: { y: 10 } });

        });

        // Check literal leaf names
        it("keeps a reserved leaf as an own field without changing the prototype", () => {

            // Prepare a plain target
            const target = {};

            // Store a literal field
            Objects.setValue(target, ["__proto__"], "label");

            // Check the field independently of the prototype
            assert.equal(Object.getOwnPropertyDescriptor(target, "__proto__")?.value, "label");

            // Keep the original prototype
            assert.equal(Object.getPrototypeOf(target), Object.prototype);

        });

        // Check existing array descriptors
        it("preserves array length semantics", () => {

            // Prepare a nested array
            const target = {items:[1, 2]};

            // Shorten the array
            Objects.setValue(target, "items.length", 1);

            // Check the remaining item
            assert.deepEqual(target.items, [1]);

        });

        it("sets a top-level key when the path has no separator", () => {

            // Set input
            const obj:any = {};

            // Set value
            Objects.setValue(obj, "single", 1);

            // Check result
            assert.deepEqual(obj, { single: 1 });

        });

    });

    /** equal
     ******************************************************
     */
    describe("equal", () => {

        it("returns true for equal primitives", () => {

            // Check result
            assert.equal(Objects.equal(1, 1), true);

        });

        it("returns true for deeply equal objects", () => {

            // Check result
            assert.equal(Objects.equal({ a: 1, b: { c: 2 } }, { a: 1, b: { c: 2 } }), true);

        });

        it("returns false for objects that differ", () => {

            // Check result
            assert.equal(Objects.equal({ a: 1 }, { a: 2 }), false);

        });

        it("returns true for deeply equal arrays", () => {

            // Check result
            assert.equal(Objects.equal([1, 2, 3], [1, 2, 3]), true);

        });

        it("returns false when comparing an object to null", () => {

            // Check result
            assert.equal(Objects.equal({ a: 1 }, null), false);

        });

    });

    /** difference
     ******************************************************
     */
    describe("difference", () => {

        it("returns only the changed properties between two objects", () => {

            // Check result
            assert.deepEqual(
                Objects.difference(false, { a: 1, b: 2 }, { a: 1, b: 3 }),
                { b: 3 }
            );

        });

        it("returns an empty object when the objects are identical", () => {

            // Check result
            assert.deepEqual(Objects.difference(false, { a: 1 }, { a: 1 }), {});

        });

        it("returns an empty object when fewer than two objects are given", () => {

            // Check result
            assert.deepEqual(Objects.difference(false, { a: 1 }), {});

        });

        it("excludes newly-added properties when onlyUpdated is true", () => {

            // Check result
            assert.deepEqual(Objects.difference(true, { a: 1 }, { a: 1, b: 2 }), {});

        });

        it("includes newly-added properties when onlyUpdated is false", () => {

            // Check result
            assert.deepEqual(Objects.difference(false, { a: 1 }, { a: 1, b: 2 }), { b: 2 });

        });

        it("keeps a deleted property in the result set to undefined", () => {

            // Set result
            const result = Objects.difference(false, { a: 1, b: 2 }, { a: 1 });

            // Check the key is present (JSON.stringify would hide an undefined value)
            assert.equal("b" in result, true);

            // Check its value
            assert.equal(result.b, undefined);

        });

    });

    /** mapHeaders
     ******************************************************
     */
    describe("mapHeaders", () => {

        it("maps numeric-index rows to named columns", () => {

            // Check result
            assert.deepEqual(
                Objects.mapHeaders(["name", "age"] as const, { 0: "John", 1: 30 }),
                { name: "John", age: 30 }
            );

        });

        it("returns an empty object for an empty row", () => {

            // Check result
            assert.deepEqual(Objects.mapHeaders(["name", "age"] as const, {}), {});

        });

    });

    /** sortKey
     ******************************************************
     */
    describe("sortKey", () => {

        it("sorts keys ascending by default", () => {

            // Check result
            assert.deepEqual(
                Objects.sortKey({ b: 1, a: 2, c: 3 }),
                { a: 2, b: 1, c: 3 }
            );

        });

        it("sorts keys descending when asc is false", () => {

            // Check result
            assert.deepEqual(
                Objects.sortKey({ b: 1, a: 2, c: 3 }, false),
                { c: 3, b: 1, a: 2 }
            );

        });

        it("returns an empty object for an empty input", () => {

            // Check result
            assert.deepEqual(Objects.sortKey({}), {});

        });

    });

    /** keysPrefix
     ******************************************************
     */
    describe("keysPrefix", () => {

        it("prefixes the top level keys by default (level 1)", () => {

            // Check result
            assert.deepEqual(
                Objects.keysPrefix({ a: 1, b: { c: 2 } }, "pre_"),
                { pre_a: 1, pre_b: { c: 2 } }
            );

        });

        it("prefixes keys at the requested nesting level", () => {

            // Check result
            assert.deepEqual(
                Objects.keysPrefix({ a: 1, b: { c: 2, d: 3 } }, "pre_", 2),
                { a: 1, b: { pre_c: 2, pre_d: 3 } }
            );

        });

        it("returns an empty object for an empty input", () => {

            // Check result
            assert.deepEqual(Objects.keysPrefix({}, "pre_"), {});

        });

    });

});

// Preserve literal names and replace modified arrays
it("writes dotted names literally without a separator", () => {

    // Prepare the destination
    const record = {};

    // Use a literal key with a dot
    Objects.setValue(record, "tasks.open", [1, 2], null);

    // Keep the key intact
    assert.deepEqual(record, {"tasks.open": [1, 2]});

    // Select the latest array without merging the previous indices
    assert.deepEqual(Objects.difference(false, [1, 2], [3]), [3]);

});
