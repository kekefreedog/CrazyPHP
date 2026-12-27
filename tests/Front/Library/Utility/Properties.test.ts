/**
 * Frontend Property Tests
 *
 * Check MessagePack round trips and array batching with generated values.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependencies
 */

// Exercise the framework's plain and compressed transport formats
import MessagePack from "../../../../src/Front/Library/Utility/MessagePack";
// Split generated lists with the public array helper
import Arrays from "../../../../src/Front/Library/Utility/Arrays";
// Compare values before and after each operation
import assert from "node:assert/strict";
// Register both properties with the existing frontend suite
import {test} from "node:test";
// Generate examples and shrink failures to reproducible cases
import fc from "fast-check";

/** Test configuration
 ******************************************************
 */

// Accept the seed printed by fast-check when replaying a failure
const seed = process.env.FC_SEED;

// Reject a mistyped seed instead of silently running different cases
if(seed !== undefined && (!/^-?\d+$/.test(seed) || !Number.isSafeInteger(Number(seed))))

    // Explain the expected replay format
    throw new Error("FC_SEED must be an integer.");

// Generate fresh examples unless a specific run was requested
const options = {
    numRuns: 200,
    ...(seed === undefined ? {} : {seed: Number(seed)})
};

/** MessagePack
 ******************************************************
 */

// Check both transport modes on the same generated record
test("MessagePack preserves page data with and without gzip", () => {

    // Include international text, optional values and ordered lists
    const page = fc.record({
        id: fc.integer(),
        title: fc.string({unit: "grapheme", maxLength: 40}),
        published: fc.boolean(),
        parentId: fc.option(fc.integer()),
        tags: fc.array(fc.string({maxLength: 20}), {maxLength: 8})
    }, {noNullPrototype: true});

    // Compare each decoded record with the original input
    fc.assert(fc.property(page, (input) => {

        // Preserve the expected data independently of the encoder
        const expected = structuredClone(input);

        // Run both transports for every example
        for(const compressed of [false, true]){

            // Encode the record using the selected transport
            const packed = MessagePack.stringify(input, compressed);

            // Require every field to survive the round trip
            assert.deepEqual(MessagePack.parse(packed, compressed), expected);

        }

        // Leave the original data available to the caller
        assert.deepEqual(input, expected);

    }), options);

});

/** Arrays
 ******************************************************
 */

// Check batch boundaries and item order across different input lengths
test("Arrays.chunk preserves order and fills every batch except the last", () => {

    // Include empty lists and lists spanning several default batches
    const items = fc.array(fc.integer(), {maxLength: 200, size: "max"});

    // Exercise positive batch sizes including the default size of 50
    const size = fc.integer({min: 1, max: 64});

    // Verify that batching preserves the original sequence
    fc.assert(fc.property(items, size, (input, limit) => {

        // Keep a copy to detect changes to the caller's array
        const expected = input.slice();

        // Split the generated list
        const batches = Arrays.chunk(input, limit);

        // Require an empty result for empty input and no trailing empty batches
        assert.equal(batches.length, Math.ceil(expected.length / limit));

        // Check full batches and any remainder against the original positions
        for(const [index, batch] of batches.entries()){

            // Locate the first item in the expected batch
            const start = index * limit;

            // Check order, length and duplicates together
            assert.deepEqual(batch, expected.slice(start, start + limit));

        }

        // Preserve the array supplied by the caller
        assert.deepEqual(input, expected);

    }), options);

});
