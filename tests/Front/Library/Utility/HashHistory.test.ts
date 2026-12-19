/**
 * Hash History Test
 *
 * Regression tests for reading previous build hashes from the hash history.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import Hash from "../../../../src/Front/Library/Utility/Hash";
import {describe, it} from "node:test";
import assert from "node:assert/strict";

/** Private history reader exposed for regression tests */
type historyReader = {_getFromHistory:(key?:number) => null|string|undefined, _history:unknown};

/**
 * Read History
 *
 * @param hash Hash instance
 * @returns {historyReader} Private history accessors
 */
const readHistory = (hash:Hash):historyReader => hash as unknown as historyReader;

// Verify reading previous build hashes
describe("Hash history lookup", () => {

    // Map non-positive positions to the current hash
    it("returns the current hash for zero and negative positions", () => {

        // Prepare a hash with history
        const hash = new Hash();

        // Set the first build
        hash.set("first");

        // Set the second build
        hash.set("second");

        // Read the current value
        assert.equal(readHistory(hash)._getFromHistory(0), "second");

        // Treat negative positions as current
        assert.equal(readHistory(hash)._getFromHistory(-3), "second");

    });

    // Walk history from newest to oldest
    it("returns previous hashes from newest to oldest", () => {

        // Prepare the hash
        const hash = new Hash();

        // Record three builds
        for(const value of ["one", "two", "three"])

            // Set build
            hash.set(value);

        // Read the default previous position
        assert.equal(readHistory(hash)._getFromHistory(), "two");

        // Read the oldest build
        assert.equal(readHistory(hash)._getFromHistory(2), "one");

        // Report missing positions as undefined
        assert.equal(readHistory(hash)._getFromHistory(3), undefined);

        // Expose the same order publicly
        assert.deepEqual(hash.getAllFromHistory(), ["two", "one"]);

    });

    // Filter unexpected history values
    it("returns null for an empty current hash and ignores non-string history entries", () => {

        // Prepare an empty hash
        const hash = new Hash();

        // Keep the current value empty
        assert.equal(readHistory(hash)._getFromHistory(0), null);

        // Prepare a history containing a non-string and a null entry
        readHistory(hash)._history = {get: (key:number) => key === 1 ? 42 : null, getAllPrevious: () => []};

        // Ignore the numeric entry
        assert.equal(readHistory(hash)._getFromHistory(1), undefined);

        // Keep explicit null entries
        assert.equal(readHistory(hash)._getFromHistory(2), null);

    });

    // Recover from a cleared history
    it("skips lookups and recreates history when it was cleared", () => {

        // Prepare the hash
        const hash = new Hash("initial");

        // Clear the history
        readHistory(hash)._history = null;

        // Skip history lookups
        assert.equal(readHistory(hash)._getFromHistory(1), undefined);

        // Return an empty public history
        assert.deepEqual(hash.getAllFromHistory(), []);

        // Record a new build
        assert.equal(hash.set("next"), true);

        // Recreate the history with the previous build
        assert.deepEqual(hash.getAllFromHistory(), ["initial"]);

        // Ignore empty hashes
        assert.equal(hash.set(""), false);

    });

});
