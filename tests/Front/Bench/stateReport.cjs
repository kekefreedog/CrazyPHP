/**
 * State Benchmark Report
 *
 * Refresh the offline dashboard from the eight JSONL files in a results directory.
 *
 * @package    kzarshenas/crazyphp
 */

/**
 * Dependances
 */
const {readFileSync, writeFileSync} = require("node:fs");
const {resolve} = require("node:path");
const assert = require("node:assert/strict");

// Read measurements from a separate working directory
const directory = resolve(process.argv[2] || ".");

// Reuse the standalone dashboard layout
const template = resolve(__dirname, "../../../docs/Src/StatePerformance.html");

// Collect all medians and skip reasons
const rows = [];

// Check both checkouts
for(const build of ["before","after"]){

    // Require one file per fixture size
    for(const size of [1000,10000,100000,1000000]){

        // Parse the individual process output
        const lines = readFileSync(resolve(directory, build + "-" + size + ".jsonl"), "utf8").trim().split("\n");

        // Reject interrupted benchmarks
        assert.equal(lines.length, 42);

        // Verify each record before embedding it
        for(const line of lines){

            // Keep individual trial data in the original file
            const {trials, ...row} = JSON.parse(line);

            // Validate fixture size
            assert.equal(row.size, size);

            // Check sample count for every measured operation
            if(!row.skip && row.operation !== "bundle")

                // Require the three trials
                assert.equal(trials.length, 3);

            // Store only median precision useful for display
            rows.push({build, ...row});

        }

    }

}

// Select the runtime metadata
const {node, os, arch} = rows[0];

// Label the two runs with their public package versions
const data = {
    before: process.argv[4] || "Previous 1.10.0",
    after: "Zustand Vanilla 5.1.0",
    runtime: ["Node " + node, os, arch, "esbuild " + require("esbuild").version].join(" · "),
    rows
};

// Protect the script boundary and replace only the embedded dataset
const encoded = JSON.stringify(data).replaceAll("<", "\\u003c");

// Match the existing results script
const pattern = /(<script type="application\/json" id="measurements">)[\s\S]*?(<\/script>)/;

// Load the local report
const html = readFileSync(template, "utf8");

// Verify the expected markup
assert.match(html, pattern);

// Save a standalone copy
writeFileSync(resolve(process.argv[3] || "StatePerformance.html"), html.replace(pattern, (_, open, close) => open + encoded + close));
