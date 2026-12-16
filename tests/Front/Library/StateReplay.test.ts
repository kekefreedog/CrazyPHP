/**
 * Deterministic Public API Replay
 *
 * @package    kzarshenas/crazyphp
 */

/**
 * Dependances
 */
import State from "../../../src/Front/Library/State";
import {createHash} from "node:crypto";
import assert from "node:assert/strict";
import {it} from "node:test";

// Compare values, subscriber identity, notification order and previous snapshots
it("replays 900 mixed operations against the pre-migration trace", () => {

    // Hash all snapshots without saving state contents
    const hash = createHash("sha256");

    // Keep every update in the same order across versions
    let seed = 98412;

    // Generate a deterministic pseudo-random index
    function index(bound:number):number {

        // Advance the unsigned seed
        seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;

        // Select an index within bounds
        const result = Math.floor(seed / 4294967296 * bound);

        // Return result
        return result;

    }

    // Count observable changes
    let notifications = 0;

    // Normalize only page registry key order before hashing snapshots
    const record = (value:unknown) => hash.update(JSON.stringify(value, (key, item) => key === "_page" ? Object.fromEntries(Object.entries(item).sort(([a],[b]) => a.localeCompare(b))) : item) + "\n");

    // Observe independent pages
    for(const name of ["Home", "Planning"]){

        // Exercise both ancestors and leaf selectors
        for(const field of ["rows", "rows.0", "rows.1.status", "filters", "filters.active"]){

            // Preserve the framework's named subscriptions
            State.set().event(name + "." + field, (state, previous) => {

                // Record the subscriber and both page snapshots
                record([name, field, state, previous]);

                // Count all deliveries
                notifications++;

                // Simulate an editor changing the received copy
                if(state?.rows?.length)
                    // Clear only the private snapshot
                    state.rows.length = 0;

            }, "_page." + name + "." + field, {context: "page", target: name, lifetime: "page"});

        }

    }

    // Exercise page writes, deletes, shared partials and resets
    for(let iteration = 0; iteration < 900; iteration++){

        // Alternate target pages
        const name = index(2) ? "Home" : "Planning";

        // Capture the current list for an edit
        const rows = State.get().page(name, "rows") ?? [];

        // Generate a replay operation
        const op = index(14);

        // Cover both updates and whole-page replacement
        if(op === 0){

            // Replace the page root
            State.set().page(name, {rows: [], filters: {active: false}});

        }else if(op <= 3){

            // Append a row locally
            rows.push({id: iteration, status: 0});

            // Publish the edited snapshot
            State.set().page(name + ".rows", rows);

            // Verify that later source mutations cannot leak into storage
            rows.length = 0;

        }else if(op === 4 && rows.length){

            // Remove one item and shift subsequent rows
            State.delete().page(name + ".rows." + index(rows.length));

        }else if(op === 5 && rows.length){

            // Update one existing nested status
            State.set().page(name + ".rows." + index(rows.length) + ".status", index(5));

        }else if(op === 6){

            // Retain zero and empty values
            State.set().globalPartial("toolbar", {count: index(5), text: ""});

        }else if(op === 7){

            // Remove the parent selection
            State.delete().page(name + ".filters");

        }else if(op === 8){

            // Remove the page
            State.delete().page(name);

        }else if(op === 9){

            // Replace an equal list with another detached snapshot
            State.set().page(name + ".rows", rows);

        }else if(op === 10){

            // Attempt a missing deletion
            State.delete().page(name + ".other.absent");

        }else{

            // Exercise supported falsy values and ordinary booleans
            State.set().page(name + ".filters.active", [true, false, 0, "", null][index(5)]);

        }

        // Exercise resets while subscriptions remain active
        if(iteration % 137 === 136)
            // Keep dynamic methods
            State.get().reset(false);

        // Exercise raw store access for the final 100 steps
        if(iteration === 799)
            // Request the live store
            State.get().store();

        // Record the resulting page and whole-application snapshots
        record([iteration, State.get().page(name), State.get().all()]);

        // Check an absent path
        assert.equal(State.get().page(name + ".other.absent"), null);

    }

    // Check delivery count independently
    assert.equal(notifications, 1327);

    // Check every observed snapshot against the preserved trace
    assert.equal(hash.digest("hex"), "123a2888b398cfef6394658ba0cf96bdb2eb9d404fecb76d0f130b6ca8c341e0");

    // Release all named events
    State.delete().event();

    // Reset the singleton
    State.get().reset();

});
