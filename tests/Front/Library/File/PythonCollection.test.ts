/**
 * Python Collection Test
 *
 * Verify the TypeScript encoder and decoder for Python collections.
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

/** Collection round trips
 ******************************************************
 */
describe("Front/Library/File/PythonCollection", () => {

    // Preserve numeric values alongside strings and Python literals
    it("round-trips integers, decimals and zero inside nested collections", () => {

        // Distinguish numbers from quoted digits and missing values
        const input = {count:42, items:[0, -2.5, {id:"42", active:true, note:null}]};

        // Serialize the nested collection
        const encoded = PythonCollection.encode(input);

        // Verify the exact values sent to Python
        assert.equal(encoded, "{'count': 42, 'items': [0, -2.5, {'id': '42', 'active': True, 'note': None}]}");

        // Recover the original values and types
        assert.deepEqual(PythonCollection.decode(encoded), input);

    });

    // Recognize a list without a dictionary wrapper
    it("recognizes complete numeric lists and rejects malformed delimiters", () => {

        // Accept surrounding whitespace
        assert.equal(PythonCollection.check(" [0, -12] "), true);

        // Reject a missing closing bracket
        assert.equal(PythonCollection.check("[0, -12"), false);

        // Reject an empty dictionary
        assert.equal(PythonCollection.check("{}"), false);

    });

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
