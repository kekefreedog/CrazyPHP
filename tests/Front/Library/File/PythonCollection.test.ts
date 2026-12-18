/**
 * Python Collection Test
 *
 * Verify the TypeScript decoder for Python collections.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import PythonCollection from "../../../../src/Front/Library/File/PythonCollection";
import { describe, it } from "node:test";
import assert from "node:assert/strict";

/** Decode
 ******************************************************
 */
describe("Front/Library/File/PythonCollection", () => {

    // Check literal backslashes
    it("preserves adjacent backslashes within a path", () => {

        // Prepare a path with escaped separators
        const input = {path:"\\\\local\\folder"};

        // Decode the encoded collection
        const result = PythonCollection.decode(PythonCollection.encode(input));

        // Check the original path
        assert.deepEqual(result, input);

    });

    // Check literal boundaries
    it("translates bare literals while preserving quoted text and keys", () => {

        // Mix Python and JSON string delimiters
        const input = "{'True story': [True, False, None, 'None', \"False\", '@@@@@@@@']}";

        // Check the nested values
        assert.deepEqual(PythonCollection.decode(input), {
            "True story":[true, false, null, "None", "False", "@@@@@@@@"]
        });

    });

    // Check paired escapes
    it("preserves quotes and trailing backslashes", () => {

        // Prepare escaped text
        const input = {title:"O'Reilly said \"Hello!\"", path:"folder\\", nested:["a\\'b", false]};

        // Round-trip the collection
        assert.deepEqual(PythonCollection.decode(PythonCollection.encode(input)), input);

    });

    // Check JSON input
    it("preserves apostrophes and escaped quotes inside JSON strings", () => {

        // Prepare a JSON-compatible collection
        const input = {title:"It's \"True\"", items:[null, true]};

        // Preserve the original JSON data
        assert.deepEqual(PythonCollection.decode(JSON.stringify(input)), input);

    });

    // Check malformed input
    it("rejects incomplete strings and keeps the existing non-collection result", () => {

        // Require a syntax error for an unclosed value
        assert.throws(() => PythonCollection.decode("{'name': 'abc}"), SyntaxError);

        // Preserve the existing collection gate
        assert.equal(PythonCollection.decode("text"), "");

    });

});
