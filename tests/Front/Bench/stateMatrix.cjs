/**
 * CrazyPHP State benchmark
 *
 * Run one fresh process per size with --expose-gc --import tsx.
 * Pass the checkout directory and row count as positional arguments.
 */

/**
 * Dependances
 */
const {performance, PerformanceObserver, constants} = require("node:perf_hooks");
const {setImmediate: flush} = require("node:timers/promises");
const {gzipSync} = require("node:zlib");
const assert = require("node:assert/strict");
const {resolve} = require("node:path");
const esbuild = require("esbuild");

// Resolve the public implementation from the requested checkout
const entry = resolve(process.argv[2] || ".", "src/Front/Library/State.ts");

// Use the actual framework singleton
const State = require(entry).default;

// Select a fixture size
const size = Number(process.argv[3] || 1000);

// Detect optional APIs only in the benchmark
const modern = typeof State.batch === "function";

// Measure the isolated production entry with identical bundler options
const bundle = esbuild.buildSync({
    entryPoints: [entry], write: false, bundle: true, minify: true,
    platform: "browser", format: "esm", define: {"process.env.NODE_ENV": '"production"'}
}).outputFiles[0].contents;

// Keep a single partial state for all observers
const options = {context: "page", target: "Bench"};

// Sample short-lived garbage collections between forced collections
let collections = [];

// Count deliveries without retaining snapshots
let calls = 0;

// Record the time until first delivery
let first = 0;

// Record the time until last delivery
let last = 0;

// Observe automatic collection pauses
const observer = new PerformanceObserver(list => {

    // Exclude explicit garbage collections
    for(const entry of list.getEntries())

        // Track the duration of each automatic collection
        if(!(entry.detail.flags & constants.NODE_PERFORMANCE_GC_FLAGS_FORCED))

            // Save the pause time
            collections.push(entry.duration);

});

// Start recording
observer.observe({entryTypes: ["gc"]});

// Write machine-readable results with shared metadata
const emit = row => process.stdout.write(JSON.stringify({size, ...row}) + "\n");

// Include runtime details in each process header
emit({operation: "bundle", bytes: bundle.length, gzip: gzipSync(bundle).length, node: process.version, os: process.platform, arch: process.arch});

// Track synchronous delivery
function observe(){

    // Record the latest call
    last = performance.now();

    // Record the first call only
    if(!calls++)

        // Keep the first timestamp
        first = last;

}

// Compute a median across three trials
function median(values){

    // Sort only the local sample buffer
    const result = values.sort((a, b) => a - b)[1];

    // Return result
    return result;

}

// Drain observer callbacks outside the measured operation
async function drain(){

    // Yield to the GC observer
    await flush();

    // Deliver any pending entries
    await flush();

}

// Measure one warm-up and three independent trials
async function measure(operation, run, {count = 1, setup, cleanup, subscribers, expected = 0, skip} = {}){

    // Report capped measurements alongside successful samples
    if(skip){

        // Preserve the reason for the missing cell
        emit({operation, subscribers, skip});

    }else{

        // Collect the three measured runs
        const trials = [];

        // Warm the same code and data paths
        for(let trial = 0; trial <= 3; trial++){

            // Restore preconditions before timing
            setup?.();

            // Collect leftovers from earlier cases
            global.gc();

            // Drain the observer queue
            await drain();

            // Record the initial live heap
            const before = process.memoryUsage().heapUsed;

            // Clear prior pauses
            collections = [];

            // Clear the callback counter
            calls = 0;

            // Time the entire operation
            const start = performance.now();

            // Amortize timer cost for short operations
            for(let index = 0; index < count; index++)

                // Execute through the public API
                run(index, trial);

            // Stop the clock before diagnostics
            const ms = (performance.now() - start) / count;

            // Check the notification contract
            assert.equal(calls, expected * count, operation);

            // Drain automatic collection notifications
            await drain();

            // Record GC work before the explicit collection
            const gcMs = collections.reduce((sum, value) => sum + value, 0) / count;

            // Measure live heap after the operation
            global.gc();

            // Save memory usage in MiB
            const heap = process.memoryUsage().heapUsed / 1048576;

            // Ignore the warm-up
            if(trial)

                // Keep raw measurements available for independent analysis
                trials.push({
                    ms, calls: calls / count, heap, delta: heap - before / 1048576,
                    peak: process.resourceUsage().maxRSS / 1024, gcMs, gc: collections.length / count,
                    first: calls ? first - start : null, last: calls ? last - start : null
                });

            // Clear case-specific registrations
            cleanup?.();

        }

        // Calculate each metric independently
        const metrics = Object.fromEntries(Object.keys(trials[0]).map(key => [key, median(trials.map(row => row[key]))]));

        // Send one result per case
        emit({operation, subscribers, count, ...metrics, trials});

    }

}

// Register independent subscriptions to the same scalar
function register(count, payload){

    // Use stable names across trials
    for(let i = 0; i < count; i++)

        // Exercise the named event API
        State.set().event("watch" + i, observe, "_page.Bench.tick", {...options, payload});

}

// Exercise the public state API
async function main(){

    // Create the source outside timed sections
    const page = {tick: 0, nested: {filter: "all"}, rows: Array.from({length: size}, (_, id) => ({id, value: id, label: "Row " + id}))};

    // Select a record halfway through the collection
    const middle = "Bench.rows." + Math.floor(size / 2);

    // Advance a unique primitive for every update
    let serial = size;

    // Release all named events
    const clear = () => State.delete().event();

    // Set an explicit copy budget for the previous checkout
    const limit = "Over 2M estimated record copies per trial";

    // Initialize from the same empty schema on each trial
    await measure("initialize", () => State.set().page("Bench", page), {setup: () => State.get().reset()});

    // Amortize short calls without multiplying expensive copies indefinitely
    const count = modern ? 10000 : Math.max(1, Math.floor(100000 / size));

    // Read a scalar
    await measure("primitive", () => State.get().page("Bench.tick"), {count});

    // Resolve several nested properties
    await measure("nested read", () => State.get().page(middle + ".label"), {count});

    // Materialize a detached page
    await measure("full page", () => State.get().page("Bench"));

    // Update one complete record
    await measure("record", () => State.set().page(middle, {id: 42, value: ++serial, label: "Edited"}));

    // Suppress an unchanged primitive
    await measure("unchanged", () => State.set().page("Bench.tick", 0), {count});

    // Replace a nested object
    await measure("nested update", () => State.set().page("Bench.nested", {filter: ++serial}));

    // Append at the current end
    await measure("append", () => State.set().page("Bench.rows." + size, {id: size}), {
        cleanup: () => State.delete().page("Bench.rows." + size)
    });

    // Remove an item in the middle and shift the remainder
    await measure("splice", () => State.delete().page(middle), {setup: () => State.set().page("Bench", page)});

    // Compare identical writes with and without batching
    for(const edits of [100, 1000, 10000]){

        // Wrap indices for workloads larger than the fixture
        const write = () => {

            // Change the requested number of records
            for(let index = 0; index < edits; index++)

                // Update one field at a time
                State.set().page("Bench.rows." + (index % size) + ".value", ++serial);

        };

        // Cap expensive repeated immutable array copies on both versions
        await measure("sequential " + edits, write, {
            skip: modern ? size * edits > 200000000 && "Over 200M copied array slots" : size * edits * 4 > 2000000 && limit
        });

        // Exercise one atomic publication
        await measure("batch " + edits, () => State.batch(write), {skip: !modern && "API unavailable"});

    }

    // Exercise all subscription fan-outs
    for(const subscribers of [0, 1, 10, 100, 1000]){

        // Install named handlers without notifying them
        const setup = () => register(subscribers, "page");

        // Time registration and disposal separately
        await measure("register", setup, {subscribers, cleanup: clear});

        // Include removal of every registered event
        await measure("dispose", clear, {subscribers, setup});

        // Evaluate selectors that will all skip their callbacks
        await measure("unmatched", () => State.set().page("Bench.nested.filter", ++serial), {
            subscribers, setup, cleanup: clear, skip: !modern && subscribers * 2 * size > 2000000 && limit
        });

        // Compare payload choices with the same matching selectors
        for(const payload of ["page", "selection"]){

            // Include callback execution in the operation time
            await measure(payload, () => State.set().page("Bench.tick", ++serial), {
                subscribers, expected: subscribers, setup: () => register(subscribers, payload), cleanup: clear,
                skip: payload === "selection" ? !modern && "API unavailable" : subscribers * 2 * size > 2000000 && limit
            });

        }

    }

    // Check synchronous nesting on a small independent page
    const order = [];

    // Trigger a second publication during the first callback
    State.set().event("outer", () => {

        // Mark entry
        order.push("start");

        // Count the outer call
        observe();

        // Publish immediately
        State.set().page("Other.b", ++serial);

        // Mark exit
        order.push("end");

    }, "_page.Other.a", {...options, target: "Other"});

    // Observe the inner publication
    State.set().event("inner", () => {

        // Mark nested delivery
        order.push("inner");

        // Count the inner call
        observe();

    }, "_page.Other.b", {...options, target: "Other"});

    // Validate ordering for every trial
    await measure("nested notifications", () => State.set().page("Other.a", ++serial), {
        expected: 2, cleanup: () => assert.deepEqual(order.splice(0), ["start", "inner", "end"])
    });

    // Release remaining resources
    clear();

    // Stop observing
    observer.disconnect();

}

// Fail the process on assertion errors
main().catch(error => {

    // Preserve the failure
    console.error(error);

    // Signal failure to the runner
    process.exitCode = 1;

});
