/**
 * Form Control Tests
 *
 * Exercise native filters, validation and dependent controls through browser events.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependencies
 */
import {create, Form} from "./fixtures/formBrowser";
import {it, type TestContext} from "node:test";
import type TomSelect from "tom-select";
import assert from "node:assert/strict";

/**
 * Mount Native Form
 *
 * @param context Current test
 * @param markup Native form controls
 * @param options Form behavior
 * @returns Form element and initialized utility
 */
async function mount(context:TestContext, markup:string, options:Partial<FormOptions> = {}){

    // Use native inputs with the production data handlers
    const result = create(markup, {initializeInput: async() => true, ...options});

    // Identify query parameters before asynchronous filter initialization
    result.element.id = "reports";

    // Release listeners and clear filter parameters between cases
    context.after(() => {

        // Stop listening before detaching the form
        result.instance.destroy();

        // Remove the mounted controls
        result.element.remove();

        // Remove all query parameters created by this form
        window.history.replaceState({}, "", "/");

    });

    // Wait until the form can receive events
    await result.instance.ready;

    // Return the initialized fixture
    return result;

}

// Prevent stale child selections when the parent is cleared
it("clears a dependent checkbox and toggles its dependency indicator", async(context) => {

    // Mount a dependent control with its template indicator
    const {element} = await mount(context, `
        <input type="checkbox" name="enabled">
        <div class="input-field">
            <input type="checkbox" name="notify" checked data-depends="enabled">
            <span id="dependency" class="hide"></span>
        </div>
    `);

    // Read the two checkbox controls
    const [parent, child] = element.querySelectorAll("input");

    // Locate the dependency indicator
    const indicator = element.querySelector("#dependency")!;

    // Drop the authored selection while the parent is inactive
    assert.equal(child.checked, false);

    // Explain the disabled state
    assert.equal(indicator.classList.contains("hide"), false);

    // Allow notifications
    parent.click();

    // Hide the indicator for an active child
    assert.equal(indicator.classList.contains("hide"), true);

    // Select the child while enabled
    child.click();

    // Confirm that the user could select it
    assert.equal(child.checked, true);

    // Withdraw the prerequisite
    parent.click();

    // Block future edits
    assert.equal(child.disabled, true);

    // Drop the previous selection
    assert.equal(child.checked, false);

    // Reveal the reason for the disabled state
    assert.equal(indicator.classList.contains("hide"), false);

});

// Restore native values even when the operator list has not loaded
it("resets file and date filters with an empty operator selector", async(context) => {

    // Supply a default date and an operator list without options
    const {element, instance} = await mount(context, `
        <input name="start" type="date" default="2026-03-04" value="2026-02-01">
        <input name="attachment" type="file">
        <select class="browser-default filter-operator" data-operator-name="start"></select>
    `, {filter: true});

    // Locate both native inputs
    const [date, file] = element.querySelectorAll("input");

    // Track explicit clearing of the file input
    const resetFile = context.mock.setter(file, "value");

    // Restore authored values
    instance.resetValue();

    // Format the parsed date for a native date control
    assert.equal(date.value, "2026-03-04");

    // Clear the file without attempting to restore a local path
    assert.equal(resetFile.mock.calls[0].arguments[0], "");

    // Leave the operator unresolved
    assert.equal(element.querySelector("select")!.selectedIndex, -1);

    // Wait for query serialization
    await Promise.resolve();

    // Keep the restored date in the URL
    assert.equal(new URLSearchParams(location.search).get("filters[reports][start]"), "2026-03-04");

});

// Publish multiple file filters as indexed names
it("serializes selected filenames in order without their content", async(context) => {

    // Mount a native multiple file filter
    const {element} = await mount(context, '<input type="file" name="documents[]" multiple>', {filter: true});

    // Resolve the native file chooser
    const input = element.querySelector("input")!;

    // Simulate the file selection supplied by the browser
    Object.defineProperty(input, "files", {value: [new File(["first"], "notes.txt"), new File(["second"], "summary.csv")]});

    // Trigger filter serialization
    input.dispatchEvent(new Event("change", {bubbles: true}));

    // Preserve only the selected names in the query
    assert.deepEqual([...new URLSearchParams(location.search)], [
        ["filters[reports][documents][0]", "notes.txt"],
        ["filters[reports][documents][1]", "summary.csv"]
    ]);

});

// Use native validation messages when the application provides none
it("supplies the default message for an invalid control with an empty error", async(context) => {

    // Leave the field-specific message empty
    const {element} = await mount(context, '<div class="input-field"><input class="validate" name="title" required data-error=""></div>');

    // Trigger constraint validation
    assert.equal(element.checkValidity(), false);

    // Keep an actionable message for the user
    assert.equal(element.querySelector<HTMLElement>(".supporting-text")!.innerText, "Invalid entry");

});

// Exercise forms parsed outside a browsing context
it("receives select changes in a detached document until destruction", async(context) => {

    // Build a document without a corresponding window
    const detached = document.implementation.createHTMLDocument();

    // Create a form in the detached document
    const element = detached.createElement("form");

    // Include a native selector without external widgets
    element.innerHTML = '<select name="team"><option>Red</option><option>Blue</option></select>';

    // Keep the select native
    const instance = new Form(element, {initializeInput: async() => true});

    // Release listeners even after a failed assertion
    context.after(() => instance.destroy());

    // Wait for the handlers
    await instance.ready;

    // Collect changes delivered to the application
    const changed = context.mock.fn();

    // Observe the form
    instance.setOnChange(changed, {eventType: "change"});

    // Resolve the detached select
    const select = element.querySelector("select")!;

    // Change the selected team
    select.value = "Blue";

    // Deliver a bubbling select event
    select.dispatchEvent(new Event("change", {bubbles: true}));

    // Identify the specific control in the callback
    assert.equal(changed.mock.calls[0].arguments[0].itemEl, select);

    // Release the form
    instance.destroy();

    // Attempt another delivery
    select.dispatchEvent(new Event("change", {bubbles: true}));

    // Stop delivering once destroyed
    assert.equal(changed.mock.callCount(), 1);

});

// Reject a direct argument that is not a form
it("rejects a non-form element passed directly by a JavaScript caller", async() => {

    // Bypass the compile-time constructor constraint as a browser script can
    const instance = Reflect.construct(Form, [document.createElement("section")]);

    // Explain the invalid element to the caller
    await assert.rejects(instance.ready, /not a form node/);

});

// Native operators can have options without an explicit selected attribute
it("falls back to the first operator when no option is selected by default", async(context) => {

    // Offer two operators with no authored selection
    const {element, instance} = await mount(context, `
        <select class="browser-default filter-operator" data-operator-name="label">
            <option value="=">Exact</option>
            <option value="!=">Exclude</option>
        </select>
        <input name="label" default="green">
    `, {filter: true});

    // Locate the operator selector
    const operator = element.querySelector("select")!;

    // Change the current selection
    operator.value = "!=";

    // Restore the filter defaults
    instance.resetValue();

    // Wait for serialization
    await Promise.resolve();

    // Use the first available option
    assert.equal(operator.value, "=");

    // Serialize the restored condition using that operator
    assert.deepEqual([...new URLSearchParams(location.search)], [
        ["filters[reports][label]", "=green"]
    ]);

});

// An incomplete remote path must not issue a request
it("waits for a nonempty filter selection before loading a remote path", async(context) => {

    // Track requests without contacting a server
    const fetch = context.mock.method(globalThis, "fetch", async() => Response.json({results: []}));

    // Keep the parent native and initialize the remote selector
    const {element} = await mount(context, `
        <select name="kind" data-type="select"><option value="">All</option></select>
        <select name="record" data-type="select" data-select-remote='{"url":"/api/v2/{{kind}}/filter","value":"id","label":"name","search":["name"]}'></select>
    `, {filter: true, initializeInput: async(input) => input.name === "kind"});

    // Resolve the remote selector after its initial lookup
    const record = element.querySelector<HTMLSelectElement & {tomselect:TomSelect}>("[name=record]")!;

    // Release the initialized widget
    context.after(() => record.tomselect.destroy());

    // Do not fetch a path with a missing segment
    assert.equal(fetch.mock.callCount(), 0);

    // Leave only the empty placeholder available
    assert.ok(Array.from(record.options).every(option => !option.value));

});

// Check cumulative batch results
it("retains object results from both requests when creating a batch", async(context) => {

    // Resolve relative URLs against the document
    const RequestClass = globalThis.Request;

    // Restore the original constructor
    context.after(() => {

        // Restore the native request class
        globalThis.Request = RequestClass;

    });

    // Match the browser API for relative requests
    globalThis.Request = class extends RequestClass {

        // Accept native request inputs
        constructor(input:RequestInfo|URL, init?:RequestInit){

            // Resolve relative addresses
            super(typeof input === "string" ? new URL(input, document.baseURI) : input, init);

        }

    };

    // Use real response objects without contacting an endpoint
    const responses = [{results: {a: 1}, request: "first"}, {results: {b: 2}, request: "second"}];

    // Serve responses in order
    context.mock.method(globalThis, "fetch", async() => Response.json(responses.shift()));

    // Record the combined result
    const done = context.mock.fn();

    // Submit two distinct payloads
    const {element} = await mount(context, '<input name="name">', {
        onBeforeSubmit: () => [new FormData(), new FormData()],
        onSubmitDone: done
    });

    // Select the entity submission path
    element.setAttribute("entity", "report");

    // Submit the batch
    element.dispatchEvent(new Event("submit", {cancelable: true}));

    // Await both responses
    await new Promise(resolve => setImmediate(resolve));

    // Confirm dispatch
    assert.equal(responses.length, 0);

    // Verify one combined response
    assert.equal(done.mock.callCount(), 1);

    // Preserve the first response metadata and merge only the results
    assert.deepEqual(done.mock.calls[0].arguments[0], {results: {a: 1, b: 2}, request: "first"});

});

// Release the original Materialize operator when the form unmounts
it("destroys the legacy operator widget with its form", async(context) => {

    // Resolve the legacy widget in the initialized browser
    const {FormSelect} = require("@materializecss/materialize");

    // Mount a widget-managed comparison operator without an adapter
    const {element, instance} = await mount(context, `
        <select class="filter-operator" data-operator-name="label">
            <option value="=">Exact</option>
            <option value="!=">Exclude</option>
        </select>
        <input name="label">
    `, {filter: true});

    // Identify the mounted operator
    const operator = element.querySelector("select")!;

    // Confirm the legacy widget is active
    assert.ok(FormSelect.getInstance(operator));

    // Unmount the form
    instance.destroy();

    // Check widget cleanup
    assert.equal(FormSelect.getInstance(operator), undefined);

});

// Preserve PHP array keys for repeated scalar controls
it("indexes each text filter and removes its query entries when cleared", async(context) => {

    // Keep an unrelated filter in the URL
    window.history.replaceState({}, "", "/?filters[other][reference]=5");

    // Mount a repeated field alongside a regular scalar
    const {element, instance} = await mount(context, `
        <input name="label[]" value="red">
        <input name="label[]" disabled value="ignored">
        <input name="label[]" value="blue">
        <input name="category" value="project">
    `, {filter: true});

    // Keep the bracket suffix outside the PHP key
    assert.deepEqual([...new URLSearchParams(location.search)], [
        ["filters[other][reference]", "5"],
        ["filters[reports][label][0]", "red"],
        ["filters[reports][label][1]", "blue"],
        ["filters[reports][category]", "project"]
    ]);

    // Preserve native submission names
    assert.deepEqual(instance.getFormData(element).getAll("label[]"), ["red", "blue"]);

    // Restore a shorter list without writing into the disabled control
    instance.setValue({label: ["yellow"]});

    // Clear the remaining enabled position
    assert.deepEqual(Array.from(element.querySelectorAll<HTMLInputElement>('[name="label[]"]'), input => input.value), [
        "yellow",
        "ignored",
        ""
    ]);

    // Remove all conditions
    instance.resetValue(true);

    // Wait for serialization
    await Promise.resolve();

    // Remove stale indexes without clearing another form
    assert.deepEqual([...new URLSearchParams(location.search)], [["filters[other][reference]", "5"]]);

});

// Keep array syntax when there is a single control
it("preserves the first index for a single text filter named with brackets", async(context) => {

    // Mount a single native control
    await mount(context, '<input name="label[]" value="one">', {filter: true});

    // Send one index instead of a scalar or a nested bracket suffix
    assert.deepEqual([...new URLSearchParams(location.search)], [["filters[reports][label][0]", "one"]]);

});

// Restore each text control independently on page navigation
it("round-trips the shared operator and repeated text filters through the URL and page state", async(context) => {

    // Get the production state facade
    const State = (await import("../../../../src/Front/Library/State")).default;

    // Restore the state after this navigation
    context.after(() => State.get().reset());

    // Identify the mounted page
    context.mock.method(window.Crazyobject.currentPage, "get", () => ({name: "Board"}));

    // Register the form's persisted state
    State.set().page("Board._ui.partials.forms.reports.values", {label: ["=previous"]});

    // Prefer URL values over stored state
    window.history.replaceState({}, "", "/?filters[reports][label][0]=*red*&filters[reports][label][1]=*green*");

    // Prepare the repeated controls and their shared operator
    const markup = `
        <select class="browser-default filter-operator" data-operator-name="label">
            <option value="=">Exact</option>
            <option value="*">Contains</option>
        </select>
        <input name="label[]">
        <input name="label[]">
    `;

    // Open the saved filter
    const {element, instance} = await mount(context, markup, {filter: true});

    // Locate the text controls
    const inputs = Array.from(element.querySelectorAll("input"));

    // Restore a distinct value to each control
    assert.deepEqual(inputs.map(input => input.value), ["red", "green"]);

    // Restore the operator
    assert.equal(element.querySelector("select")!.value, "*");

    // Edit only the second term
    inputs[1].value = "blue";

    // Update the query and page state
    inputs[1].dispatchEvent(new Event("change", {bubbles: true}));

    // Serialize the shared comparison for each term
    assert.deepEqual([...new URLSearchParams(location.search)], [
        ["filters[reports][label][0]", "*red*"],
        ["filters[reports][label][1]", "*blue*"]
    ]);

    // Keep the same encoded values for SPA restoration
    assert.deepEqual(State.get().page("Board._ui.partials.forms.reports.values"), {label: ["*red*", "*blue*"]});

    // Unmount the first form
    instance.destroy();

    // Detach its controls
    element.remove();

    // Simulate navigation without a URL filter
    window.history.replaceState({}, "", "/");

    // Reopen the form using the previous page state
    const restored = await mount(context, markup, {filter: true});

    // Retain order and the latest edit
    assert.deepEqual(Array.from(restored.element.querySelectorAll("input"), input => input.value), ["red", "blue"]);

    // Retain the comparison after navigation
    assert.equal(restored.element.querySelector("select")!.value, "*");

});
