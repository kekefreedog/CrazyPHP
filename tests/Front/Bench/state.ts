/**
 * Page State Benchmark
 *
 * Measure a search update with an unrelated scheduling dataset in memory.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import State from "../../../src/Front/Library/State";
import assert from "node:assert/strict";

/**
 * Measure Search
 *
 * @param rows Number of unrelated bookings
 * @returns {number} Median milliseconds per read and update
 */
function measureSearch(rows:number):number {

    // Prepare result
    let result = 0;

    // Prepare per-operation samples
    const samples:number[] = [];

    // Populate a second page with synthetic nested rows
    State.set().page("Schedule", {
        bookings: Array.from({length: rows}, (_, id) => ({
            id,
            artist: {id: id % 120, name: "Artist " + id % 120},
            project: {id: id % 10, name: "Project " + id % 10},
            hours: [8, 8, 8, 8, 4],
        })),
    });

    // Count reactive changes
    let calls = 0;

    // Initialize the search field
    State.set().page("Home", {search: ""});

    // Watch only the search field
    State.set().event("search", () => calls++, "_page.Home.search", {context: "page", target: "Home"});

    // Warm up the store before recording samples
    for(let index = 0; index < 35; index++){

        // Start timing
        const start = performance.now();

        // Read and change one field on the small page
        const value = State.get().page("Home", "search");

        // Alternate between two different queries
        State.set().page("Home.search", value === "a" ? "b" : "a");

        // Skip the first ten observations
        if(index >= 10)

            // Record the elapsed time
            samples.push(performance.now() - start);

    }

    // Verify that every update reached its subscriber
    assert.equal(calls, 35);

    // Remove the benchmark listener
    State.delete().event("search");

    // Select the median
    result = samples.sort((left, right) => left - right)[Math.floor(samples.length / 2)];

    // Return result
    return result;

}

// Compare fixed work as the unrelated page grows
for(const rows of [0, 2000, 10000])

    // Report one median for each dataset
    console.log({rows, medianMs: measureSearch(rows)});
