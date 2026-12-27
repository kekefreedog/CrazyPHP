/**
 * Form Choice Tests
 *
 * Exercise deferred selections and remote dependencies across choice handlers.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import {it, type TestContext} from "node:test";
import type TomSelect from "tom-select";
import assert from "node:assert/strict";
import {JSDOM} from "jsdom";
import "./fixtures/formBrowser";

/**
 * Mount Remote Choice
 *
 * @param context Current test
 * @returns Form, remote dropdown and matching progress indicator
 */
const mountChoice = (context:TestContext) => {

    // Create an independent form for each widget
    const form = document.createElement("form");

    // Associate the progress indicator with the remote lookup
    form.innerHTML = '<select name="team" id="team"></select><div class="progress" data-select-id="team"></div>';

    // Mount the widget before initialization
    document.body.append(form);

    // Locate the field enhanced by Tom Select
    const input = form.querySelector("select") as HTMLSelectElement & {tomselect:TomSelect};

    // Supply the lookup that will use the mocked fetch
    input.dataset.selectRemote = JSON.stringify({url: "/teams?active=true", value: "id", label: "name", search: ["name"]});

    // Clean up listeners and generated elements together
    context.after(() => {

        // Release the widget
        input.tomselect?.destroy();

        // Detach the owning form
        form.remove();

    });

    // Prepare the result
    const result = {form, input, progress: form.querySelector(".progress")!};

    // Return the mounted controls
    return result;

};

// Check both handlers with the same filter data
for(const kind of ["select", "radio"] as const){

    // Load the handler only after the browser globals are installed
    const createChoice = async() => kind === "select"
        ? new (await import("../../../../src/Front/Library/Utility/Form/Select")).default({filter: true})
        : new (await import("../../../../src/Front/Library/Utility/Form/Radio")).default({filter: true});

    // Wait for editable input before applying a saved value
    it("delays " + kind + " restoration until an input-backed widget is enabled", async(context) => {

        // Prepare the handler
        const field = await createChoice();

        // Reproduce a locked tag editor with an idle progress indicator
        const form = document.createElement("form");

        // Match the identifier used to locate the progress indicator
        form.innerHTML = '<input name="team" id="team" disabled><div class="progress" data-select-id="team" disabled></div>';

        // Locate the locked input
        const input = form.querySelector("input")!;

        // Record each attempt to change the widget
        const setValue = context.mock.fn();

        // Provide the value interface used by both handlers
        Object.assign(input, {tomselect: {setValue, getValue: () => ""}});

        // Advance the retry interval deterministically
        context.mock.timers.enable({apis: ["setTimeout"]});

        // Queue the selection while the field is locked
        field.set(input, "studio", "record", form);

        // Keep the lock through the first retry
        context.mock.timers.tick(200);

        // Avoid changing a locked field
        assert.equal(setValue.mock.callCount(), 0);

        // Release the editor
        input.disabled = false;

        // Allow the next check and any unnecessary retries to run
        context.mock.timers.tick(1000);

        // Restore the selection exactly once
        assert.deepEqual(setValue.mock.calls.map(call => call.arguments), [["studio"]]);

        // Restore its record identity
        assert.equal(form.getAttribute("value_id"), "record");

    });

    // Exercise stand-alone forms and embedded form partials
    for(const partial of [false, true]){

        // Preserve the user's selection when remote data carries a previous single choice
        it("retains multiple " + kind + " choices across dependent preloads and searches " + (partial ? "inside a partial" : "outside a partial"), async(context) => {

            // Prepare the handler
            const field = await createChoice();

            // Mount the remote control
            const {input, form} = mountChoice(context);

            // Allow more than one team
            input.multiple = true;

            // Keep two current selections in the native widget
            input.innerHTML = '<option selected value="a">A</option><option selected value="b">B</option>';

            // Link this lookup to a parent
            input.dataset.depends = "project";

            // Supply a saved value for a previous parent
            input.dataset.dependsValue = JSON.stringify({value: "c", valuesID: "previous"});

            // Return a third team for both the preload and the search
            const send = context.mock.method(globalThis, "fetch", async() => Response.json({results: [{id: "c", name: "C"}]}));

            // Only form partials participate in query interpolation
            if(partial)

                // Register the form as a partial
                form.setAttribute("partial", "form");

            // Track the form used for query interpolation
            const processQueryParams = context.mock.fn((query:Record<string,string>, _owner:HTMLFormElement|null) => query);

            // Start the remote lookup
            await field.init(input, form, {processQueryParams});

            // Finish the non-blocking select preload
            await new Promise(resolve => setImmediate(resolve));

            // Confirm the saved option was available for restoration
            assert.equal(input.tomselect.options.c.name, "C");

            // Preserve the active choices on preload
            assert.deepEqual(input.tomselect.getValue(), ["a", "b"]);

            // Exercise the configured search callback
            const rows = await new Promise(resolve => input.tomselect.settings.load!.call(input.tomselect, "C", resolve));

            // Wait for post-search restoration
            await new Promise(resolve => setImmediate(resolve));

            // Provide the remote result to the widget
            assert.deepEqual(rows, [{id: "c", name: "C"}]);

            // Keep both selected teams
            assert.deepEqual(field.getMultiple(input), [["team", ["a", "b"]]]);

            // Use one request per lookup
            assert.equal(send.mock.callCount(), 2);

            // Supply the partial only when one is present
            assert.deepEqual(processQueryParams.mock.calls.map(call => call.arguments[1]), partial ? [form, form] : [null, null]);

        });

    }

    // Keep an embedded document in control of its own widgets
    it("skips " + kind + " widgets owned by another browser window", async(context) => {

        // Load the handler for the current document
        const field = await createChoice();

        // Provide an independent window with its own element constructors
        const embedded = new JSDOM("<form><select name='team'></select></form>");

        // Close the embedded window after the check
        context.after(() => embedded.window.close());

        // Obtain the embedded form
        const form = embedded.window.document.querySelector("form")!;

        // Resolve the native field in that document
        const input = form.querySelector("select")!;

        // Settle without attaching a widget to a foreign element
        await field.init(input, form, {processQueryParams: query => query});

        // Leave the native field untouched
        assert.equal("tomselect" in input, false);

    });

}

// Ignore a stale search response if the dependency becomes unavailable
it("skips a blocked select preload and ignores results after the parent is cleared", async(context) => {

    // Load the select handler
    const Select = (await import("../../../../src/Front/Library/Utility/Form/Select")).default;

    // Mount the project-specific lookup
    const {input, form, progress} = mountChoice(context);

    // Begin with no parent
    input.dataset.dependsDisabled = "true";

    // Capture requests without contacting the server
    const send = context.mock.method(globalThis, "fetch", async() => Response.json({results: [{id: "c", name: "C"}]}));

    // Initialize with an unresolved parent
    await new Select().init(input, form, {processQueryParams: query => query});

    // Avoid a request for the blocked field
    assert.equal(send.mock.callCount(), 0);

    // Stop the preloader immediately
    assert.ok(progress.hasAttribute("disabled"));

    // Allow a new search
    delete input.dataset.dependsDisabled;

    // Queue a value for the next valid lookup
    input.dataset.selectValueToSet = JSON.stringify({value: "c", valuesID: "saved"});

    // Record rows offered to the widget
    const receive = context.mock.fn();

    // Control the search debounce timer
    context.mock.timers.enable({apis: ["setTimeout"]});

    // Start the search before clearing the parent
    input.tomselect.settings.load!.call(input.tomselect, "C", receive);

    // Trigger the remote call before its response is delivered
    context.mock.timers.tick(input.tomselect.settings.loadThrottle || 0);

    // Confirm the search started
    assert.equal(send.mock.callCount(), 1);

    // Remove the parent before the response is processed
    input.dataset.dependsDisabled = "true";

    // Finish the asynchronous loader
    await new Promise(resolve => setImmediate(resolve));

    // Suppress stale choices
    assert.equal(receive.mock.callCount(), 0);

    // Retain the pending selection for a valid lookup
    assert.equal(JSON.parse(input.dataset.selectValueToSet!).value, "c");

    // End the loading state
    assert.ok(progress.hasAttribute("disabled"));

});

// Ignore non-input containers when reading a radio filter
it("returns no radio filter for a group without an input value", async() => {

    // Load the radio filter
    const Radio = (await import("../../../../src/Front/Library/Utility/Form/Radio")).default;

    // Initialize a filter for a grouped set of teams
    const field = new Radio({filter: true});

    // Supply both a group wrapper and a native choice
    const group = document.createElement("div");

    // Select the first team
    group.innerHTML = '<select name="team"><option selected value="a">A</option></select>';

    // Keep containers out of the filter payload
    assert.equal(field.get(group), null);

    // Read the nested choice independently
    assert.deepEqual(field.get(group.querySelector("select")!), ["team", ["a"]]);

});

// Apply a pending selection to a widget being moved between forms
it("sets the value of a detached select without looking up a progress indicator", async(context) => {

    // Load the select handler
    const Select = (await import("../../../../src/Front/Library/Utility/Form/Select")).default;

    // Create a detached control
    const input = document.createElement("select");

    // Use an identifier while the parent is unavailable
    input.id = "team";

    // Capture the assigned value
    const setValue = context.mock.fn();

    // Provide the value interface of a mounted widget
    Object.assign(input, {tomselect: {setValue, getValue: () => "a"}});

    // Restore the selection during the move
    new Select().set(input, "a", "record", document.createElement("form"));

    // Apply the requested value exactly once
    assert.deepEqual(setValue.mock.calls.map(call => call.arguments), [["a"]]);

    // Keep the record identity on the detached control
    assert.equal(input.getAttribute("value_id"), "record");

    // Clear the old form's identifier
    input.removeAttribute("id");

    // Restore another record while the field is unnamed
    new Select().set(input, "a", "updated", document.createElement("form"));

    // Update the identity without a progress indicator
    assert.equal(input.getAttribute("value_id"), "updated");

});

// Retain usable options when a later radio filter search fails
it("returns an empty radio search result without clearing the preloaded team", async(context) => {

    // Load the filter handler
    const Radio = (await import("../../../../src/Front/Library/Utility/Form/Radio")).default;

    // Mount a remote radio filter
    const {form, input} = mountChoice(context);

    // Supply the initial team
    const send = context.mock.method(globalThis, "fetch", async() => Response.json({results: [{id: "a", name: "A"}]}));

    // Wait until the initial choices are available
    await new Radio({filter: true}).init(input, form, {processQueryParams: query => query});

    // Select the available team
    input.tomselect.setValue("a");

    // Simulate a network outage on the next search
    send.mock.mockImplementationOnce(async() => Promise.reject(new Error("Offline")));

    // Search for a different team
    const rows = await new Promise(resolve => input.tomselect.settings.load!.call(input.tomselect, "B", resolve));

    // Release the widget loader with an empty result
    assert.deepEqual(rows, []);

    // Preserve the active team
    assert.equal(input.value, "a");

});
