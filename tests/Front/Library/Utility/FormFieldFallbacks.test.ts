/**
 * Form Field Fallbacks
 *
 * Verify native defaults, filter conditions and optional widget synchronization.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependencies
 */
import {afterEach, beforeEach, it} from "node:test";
import {Kmaterialize} from "./fixtures/formBrowser";
import assert from "node:assert/strict";

/** Browser Fixtures
 ******************************************************
 */

// Share the mounted element within each test
let form:HTMLFormElement;

// Track the widget lifecycle for each form
let adapter:InstanceType<typeof Kmaterialize>;

// Prepare an isolated adapter for each form
beforeEach(() => {

    // Track the current widgets
    adapter = new Kmaterialize();

    // Create a fresh form
    form = document.createElement("form");

    // Mount it for document lookups
    document.body.append(form);

});

// Disconnect observers before removing each form
afterEach(() => {

    // Release all managed widgets
    adapter.destroy();

    // Remove the mounted controls
    form.remove();

    // Discard cached form values
    localStorage.clear();

});

// Verify that a missing mask value never leaves stale content after reset
it("clears a managed Maskito field without an authored default", async(context) => {

    // Resolve the optional widget
    const {MaskitoInput} = require("kmaterialize");

    // Record silent updates without loading the external mask engine
    const setValue = context.mock.fn();

    // Supply the widget lifecycle
    context.mock.method(MaskitoInput, "init", () => ({setValue, destroy: context.mock.fn()}));

    // Start with a saved value
    form.innerHTML = '<input data-maskito value="123">';

    // Locate the managed field
    const input = form.querySelector("input")!;

    // Activate the mask
    assert.equal(await adapter.initialize(input, form), true);

    // Remove the saved value
    input.removeAttribute("value");

    // Let the mutation observer synchronize the widget
    await Promise.resolve();

    // Clear silently
    assert.deepEqual(setValue.mock.calls[0].arguments, ["", false]);

    // Reset the native field
    form.reset();

    // Let the reset microtask finish
    await Promise.resolve();

    // Fall back to an empty mask again
    assert.deepEqual(setValue.mock.calls[1].arguments, ["", false]);

});

// Check native validity and encoded values with a locked bound
it("rejects out-of-range numbers and ignores edits while locked", async(context) => {

    // Load the number handler
    const NumberField = (await import("../../../../src/Front/Library/Utility/Form/Number")).default;

    // Provide the encoded field and its visible endpoints
    form.innerHTML = `
        <div data-number-bounds>
            <input name="age" data-filter-number-bounds>
            <input type="number" min="0" data-number-bound="min">
            <input type="number" data-number-bound="max">
            <span data-number-bounds-error></span>
        </div>
    `;

    // Access the submitted field and the lower endpoint
    const [input, minimum] = Array.from(form.querySelectorAll("input"));

    // Attach the paired bounds and release them at teardown
    context.after(NumberField.initializeBounds(input, form));

    // Initialize the filter
    const field = new NumberField();

    // Reject a negative minimum
    minimum.value = "-1";

    // Update native validation
    minimum.dispatchEvent(new Event("input"));

    // Surface the browser constraint
    assert.equal(form.querySelector("span")!.textContent, "Enter valid numbers within the allowed limits.");

    // Exclude the invalid interval
    assert.equal(field.filterGetMultiple(input, form), null);

    // Restore the inclusive condition
    field.filterSet(input, ">=0", null, form);

    // Preserve zero as the visible minimum
    assert.equal(minimum.value, "0");

    // Protect the saved value
    input.readOnly = true;

    // Simulate an edit arriving before the readonly observer runs
    minimum.value = "5";

    // Dispatch the pending change
    minimum.dispatchEvent(new Event("change"));

    // Preserve the saved value as a single condition
    assert.deepEqual(field.filterGetMultiple(input, form), [["age", ">=0"]]);

});

// Preserve the difference between empty and bounded date filters
it("round-trips saved calendar intervals and omits cleared ranges", async() => {

    // Load the date handler
    const DateField = (await import("../../../../src/Front/Library/Utility/Form/Date")).default;

    // Set up a filter with a repeated name
    form.innerHTML = '<input name="days[]" data-date-picker="airdatepicker" multiple>';

    // Resolve the date control
    const input = form.querySelector("input")!;

    // Enable empty filter suppression
    const field = new DateField({filter: true});

    // Restore the condition from a query
    field.filterSet(input, "[2026-03-01:2026-03-02]", null, form);

    // Display both dates
    assert.equal(input.value, "2026-03-01 - 2026-03-02");

    // Serialize the original interval
    assert.deepEqual(field.getMultiple(input), [["days", "[2026-03-01:2026-03-02]"]]);

    // Clear the range
    field.filterSet(input, "", null, form);

    // Leave the condition out of subsequent queries
    assert.equal(field.getMultiple(input), null);

});

// Keep remote defaults scoped to the current selection even with an absent parent
it("restores radio choices and remote selections with an optional dependency", async() => {

    // Load the browser persistence helper
    const Persistence = (await import("../../../../src/Front/Library/Utility/Form/Persistance")).default;

    // Supply a radio group and a remote field with an omitted optional parent
    form.innerHTML = `
        <input type="radio" name="category" value="book" data-persist="true" checked>
        <input type="radio" name="category" value="game" data-persist="true">
        <select name="items" data-select-remote="/items" data-depends="category,region" data-persist="true" multiple>
            <option selected value="12">First</option>
            <option selected value="25">Second</option>
        </select>
    `;

    // Use an isolated storage key
    const persistence = new Persistence(form, {enabled: true, key: "catalogue"});

    // Save with the first choice selected
    await persistence.save();

    // Switch to the other choice
    form.querySelectorAll("input")[1].checked = true;

    // Simulate a remote select waiting for its options
    const select = form.querySelector("select")!;

    // Remove the previous results
    select.replaceChildren();

    // Restore from the saved snapshot
    await persistence.restore(new AbortController().signal);

    // Keep unchecked siblings from overwriting the saved value
    assert.equal(form.querySelector<HTMLInputElement>(":checked")!.value, "book");

    // Retain the identifiers until the remote records arrive
    assert.equal(select.getAttribute("default"), '["12","25"]');

});

// Exercise the adapter when range handles clamp the authored endpoints
it("normalizes clamped ranges and ignores unrelated events on the host", async(context) => {

    // Load the interval widget
    const {RangeInterval} = require("kmaterialize");

    // Provide the hidden value and its visible handles
    form.innerHTML = `
        <input data-filter-range-interval value="[-1:105]">
        <div class="range-interval"><input type="range"><input type="range"></div>
    `;

    // Resolve the three controls
    const [input, start, end] = Array.from(form.querySelectorAll("input"));

    // Delegate clamping to the browser's native range controls
    context.mock.method(RangeInterval, "init", () => ({
        start,
        end,
        setValues:(low:number, high:number) => {

            // Apply the stored minimum
            start.value = String(low);

            // Apply the stored maximum
            end.value = String(high);

        },
        getValues:() => [Number(start.value), Number(end.value)],
        update:context.mock.fn(),
        destroy:context.mock.fn()
    }));

    // Synchronize the authored interval
    await adapter.initialize(input, form);

    // Keep the form value within the visible limits
    assert.equal(input.value, "[0:100]");

    // Move the upper endpoint before notifying the adapter
    end.value = "60";

    // Deliver an unrelated event from the host
    end.parentElement!.dispatchEvent(new Event("input"));

    // Preserve the last confirmed selection
    assert.equal(input.value, "[0:100]");

    // Commit the new upper endpoint
    end.dispatchEvent(new Event("change", {bubbles: true}));

    // Serialize the new interval
    assert.equal(input.value, "[0:60]");

});

// Verify both the comparison control and its existing dropdown
it("refreshes an initialized comparison widget when the filter becomes locked", async(context) => {

    // Use the public widget entrypoints
    const {FormSelect} = require("kmaterialize");

    // Record dropdown rebuilds
    const initialize = context.mock.method(FormSelect, "init", () => {});

    // Simulate an existing enhanced operator
    context.mock.method(FormSelect, "getInstance", () => ({destroy: context.mock.fn()}));

    // Enable operator management
    form.dataset.formFilter = "";

    // Pair a text condition with its operator
    form.innerHTML = '<div class="filter-field"><select class="filter-operator"></select><input name="name"></div>';

    // Find the operated control
    const input = form.querySelector("input")!;

    // Bind the filter
    await adapter.initialize(input, form);

    // Lock the condition
    input.readOnly = true;

    // Process the attribute change
    await Promise.resolve();

    // Disable the native control
    assert.equal(form.querySelector("select")!.disabled, true);

    // Rebuild its visible dropdown
    assert.deepEqual(initialize.mock.calls[0].arguments, [form.querySelector("select"), {}]);

});

// Ignore stale file references after the upload widget is released
it("returns empty selections when the upload container outlives its widget", async() => {

    // Load the legacy upload handler
    const FileField = (await import("../../../../src/Front/Library/Utility/Form/File")).default;

    // Simulate a detached FilePond instance while its browser control remains mounted
    form.innerHTML = '<div id="avatar"><input type="file" data-pond-id="avatar"></div>';

    // Find the unnamed replacement input
    const input = form.querySelector("input")!;

    // Read through the public handler
    const field = new FileField();

    // Preserve the empty single-file representation
    assert.deepEqual(field.get(input), ["", ""]);

    // Emit no repeated upload pairs
    assert.equal(field.getMultiple(input), null);

});

// Reset linked editors without authored defaults
it("clears linked text and tag editors when no default is specified", async() => {

    // Mount a note and a tag editor with hidden submission fields
    form.innerHTML = `
        <textarea id="note"></textarea>
        <input type="hidden" name="note" data-textarea-target="note" value="Draft">
        <select id="tags" multiple></select>
        <input type="hidden" name="tags" data-chips-target="tags" value="">
    `;

    // Access the hidden fields before the widget creates its own inputs
    const [note, tags] = Array.from(form.querySelectorAll("input"));

    // Mount the linked textarea
    await adapter.initialize(note, form);

    // Initialize the tag editor with an empty value
    await adapter.initialize(tags, form);

    // Resolve the visible editor
    const editor = form.querySelector<HTMLSelectElement>("select")!;

    // Apply a saved tag
    tags.value = '["draft"]';

    // Allow the selection to update
    await Promise.resolve();

    // Select the restored item
    assert.equal(editor.value, "draft");

    // Supply a legacy record with a non-list shape
    tags.value = "{}";

    // Wait for the editor to drop the incorrect shape
    await Promise.resolve();

    // Clear the visible selection
    assert.equal(editor.selectedOptions.length, 0);

    // Check the linked text before clearing
    assert.equal(form.querySelector("textarea")!.value, "Draft");

    // Reset both controls
    form.reset();

    // Let both reset handlers finish
    await Promise.resolve();

    // Clear the note
    assert.equal(form.querySelector("textarea")!.value, "");

    // Restore a serializable empty list
    assert.equal(tags.value, "[]");

});

// Reapply both calendar endpoints when resetting the native input
it("restores both dates silently after a range reset", async(context) => {

    // Access the external widget
    const {AirDatepickerField} = require("kmaterialize");

    // Capture updates passed to the calendar
    const picker = {clear: context.mock.fn(), selectDate: context.mock.fn()};

    // Supply just the adapter-facing picker methods
    context.mock.method(AirDatepickerField, "init", () => ({picker, destroy: context.mock.fn()}));

    // Enable range selection without a multiple attribute
    form.innerHTML = '<input data-date-picker="air-datepicker" data-date-range="true" value="2026-01-14 - 2026-01-17">';

    // Locate the date field
    const input = form.querySelector("input")!;

    // Install reset synchronization
    await adapter.initialize(input, form);

    // Simulate clearing the date
    input.value = "";

    // Return to the authored interval
    form.reset();

    // Wait for the calendar update
    await Promise.resolve();

    // Preserve each endpoint without notifying listeners again
    assert.deepEqual(picker.selectDate.mock.calls.at(-1)?.arguments, [["2026-01-14", "2026-01-17"], {silent: true}]);

});

// Preserve the configured decimal precision for legacy number fields
it("applies authored limits and scale to the numeric mask", async() => {

    // Load the legacy number handler
    const NumberField = (await import("../../../../src/Front/Library/Utility/Form/Number")).default;

    // Restrict input to one fractional digit
    form.innerHTML = '<input min="0" max="10" step="0.5">';

    // Get the visible number input
    const input = form.querySelector("input")!;

    // Initialize the actual number mask
    await new NumberField().init(input, form, {processQueryParams: query => query});

    // Start editing at the current cursor position
    input.dispatchEvent(new Event("keydown"));

    // Simulate pasting a value with excess precision
    input.value = "3.56";

    // Pass the edit through the mask
    input.dispatchEvent(new Event("input"));

    // Keep only one decimal digit
    assert.equal(input.value, "3.5");

});

// Format an existing ISO date with the requested calendar layout
it("applies an authored display format to a saved calendar date", async() => {

    // Load the browser calendar
    const DateField = (await import("../../../../src/Front/Library/Utility/Form/Date")).default;

    // Select an unambiguous date and a localized layout
    form.innerHTML = '<input data-date-picker="airdatepicker" data-date-format="dd/MM/yyyy" value="2026-04-18">';

    // Access the field
    const input = form.querySelector("input")!;

    // Hydrate the picker
    await new DateField().init(input, form, {processQueryParams: query => query});

    // Keep the correct day in the configured format
    assert.equal(input.value, "18/04/2026");

});

// Verify the default locale when the upload field has no language preference
it("leaves an unlocalized FilePond widget on its own language", async(context) => {

    // Resolve the managed uploader
    const {FileInput} = require("kmaterialize");

    // Observe locale changes
    const pond = {setOptions: context.mock.fn(), on: context.mock.fn(), off: context.mock.fn()};

    // Provide the external upload lifecycle
    context.mock.method(FileInput, "init", () => ({pond, destroy: context.mock.fn()}));

    // Mount a wrapped control without locale attributes
    form.innerHTML = '<div class="file-field"><input type="file" class="filepond"></div>';

    // Verify that the adapter accepted the widget
    assert.equal(await adapter.initialize(form.querySelector("input")!, form), true);

    // Keep the widget default
    assert.equal(pond.setOptions.mock.callCount(), 0);

});

// Register previews only when requested by the upload control
it("enables image previews and skips existing metadata-only uploads", {timeout: 15000}, async(context) => {

    // Preserve browser feature detection
    const {URL, CSS} = window;

    // Simulate the object URL support required by FilePond in jsdom
    Object.assign(window, {URL: class extends URL { static createObjectURL = () => "blob:test"; }, CSS: {...CSS, supports: () => true}});

    // Supply an avatar uploader with preview enabled
    form.innerHTML = '<input class="filepond" type="file" data-file-preview id="avatars" name="photos" multiple>';

    // Keep the original file input
    const input = form.querySelector("input")!;

    // Release the uploader and restore the browser environment
    context.after(() => {

        // Stop the upload widget
        input.pondInstance?.destroy();

        // Restore the original feature checks
        Object.assign(window, {URL, CSS});

    });

    // Load the upload integration
    const FileField = (await import("../../../../src/Front/Library/Utility/Form/File")).default;

    // Create the field handler
    const field = new FileField();

    // Wait for the browser control to be replaced
    const ready = new Promise<void>(resolve => form.addEventListener("FilePond:init", () => resolve(), {once: true}));

    // Create the actual widget
    await field.init(input, form, {processQueryParams: query => query});

    // Wait for widget initialization
    await ready;

    // Retrieve the mounted uploader
    const pond = input.pondInstance!;

    // Verify the preview plugin was installed
    assert.equal(Reflect.get(pond, "allowImagePreview"), true);

    // Restore a remote record using metadata only
    await pond.addFile("saved.png", {type: "local", file: {name: "saved.png", size: 23, type: "image/png"}});

    // Find the replacement browser field
    const browser = form.querySelector<HTMLInputElement>(".filepond--browser")!;

    // Do not upload existing metadata as a new browser file
    assert.equal(field.getMultiple(browser), null);

});

// Keep empty color options neutral and free of generated text
it("renders an unlabeled color without inventing a swatch", async(context) => {

    // Keep browser color support isolated
    const original = Object.getOwnPropertyDescriptor(globalThis, "CSS");

    // Reject empty CSS color values in jsdom
    Object.defineProperty(globalThis, "CSS", {configurable: true, value: {...globalThis.CSS, supports: () => false}});

    // Restore the original browser API
    context.after(() => {

        // Reinstate the existing definition when available
        if(original)

            // Restore CSS support
            Object.defineProperty(globalThis, "CSS", original);

        else

            // Remove the temporary feature check
            Reflect.deleteProperty(globalThis, "CSS");

    });

    // Supply an unlabeled placeholder with no associated color
    form.innerHTML = '<select data-filter-color><option value="unset" selected></option></select>';

    // Mount the real widget
    await adapter.initialize(form.querySelector("select")!, form);

    // Read the rendered option
    const choice = form.querySelector<HTMLElement>(".filter-color-choice")!;

    // Avoid displaying an undefined label
    assert.equal(choice.textContent, "");

    // Leave the swatch unstyled
    assert.equal(choice.querySelector<HTMLElement>(".filter-color-swatch")!.style.backgroundColor, "");

});
