/**
 * Legacy Component Tests
 *
 * Exercise browser registration, rendering, partial lifecycles and alert dispatch.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import Componentregister from "../../../src/Front/Library/Componentregister";
import {declareAll} from "../../../src/Front/Library/Webcomponent";
import Crazypartial from "../../../src/Front/Library/Crazypartial";
import Register from "../../../src/Front/Library/Register/Partial";
import Crazyalert from "../../../src/Front/Library/Crazyalert";
import {after, afterEach, before, it, mock} from "node:test";
import assert from "node:assert/strict";
import Handlebars from "handlebars";
import {JSDOM} from "jsdom";

/** Browser with its own custom element registry */
const dom = new JSDOM("<!doctype html>", {url: "https://components.test/"});

/** Host descriptors restored after the browser is closed */
const descriptors = new Map<string, PropertyDescriptor|undefined>();

/** Component base loaded after installing the browser's HTMLElement */
let Component:typeof import("../../../src/Front/Library/Crazycomponent").default;

/** Element base loaded in the same realm as the document */
let ElementBase:typeof import("../../../src/Front/Library/Crazyelement").default;

// Install only the DOM APIs consumed by the component classes
before(async() => {

    // Keep constructors and node identity in one realm
    for(const key of ["window", "document", "HTMLElement", "Element", "DOMParser", "MutationObserver"]){

        // Remember the host property
        descriptors.set(key, Object.getOwnPropertyDescriptor(globalThis, key));

        // Expose the browser property
        Object.defineProperty(globalThis, key, {configurable: true, value: Reflect.get(dom.window, key)});

    }

    // Load the browser component implementation
    Component = (await import("../../../src/Front/Library/Crazycomponent")).default;

    // Load the lower-level element implementation
    ElementBase = (await import("../../../src/Front/Library/Crazyelement")).default;

});

// Isolate subsequent tests from mounted controls and global partials
afterEach(() => {

    // Unmount the current example
    document.body.replaceChildren();

    // Remove the page fixture
    Reflect.deleteProperty(window, "Crazyobject");

});

// Restore the native environment
after(() => {

    // Release browser resources
    dom.window.close();

    // Restore every replaced host property
    for(const [key, descriptor] of descriptors){

        // Restore a preexisting property
        if(descriptor)

            // Preserve its original accessors
            Object.defineProperty(globalThis, key, descriptor);

        else

            // Remove the temporary property
            Reflect.deleteProperty(globalThis, key);

    }

});

// Register independent module collections without redefining an existing tag
it("keeps the first custom element registered across module and application entry points", () => {

    // Prepare distinct constructors for the two registration paths
    class appToolbar extends HTMLElement {}

    // Supply an additional global component
    class appPanel extends HTMLElement {}

    // Start with an empty module collection
    declareAll({});

    // Install the initial module
    declareAll({"app-toolbar": appToolbar});

    // Register the application without replacing the module
    const registry = new Componentregister({globalComponentsCollection: {"app-toolbar": appPanel, "app-panel": appPanel}});

    // Accept an application with no additional modules
    registry.registerGlobal({});

    // Ignore a duplicate module registration
    declareAll({"app-panel": appToolbar});

    // Instantiate each tag through the browser registry
    assert.ok(document.createElement("app-toolbar") instanceof appToolbar);

    // Retain the application component
    assert.ok(document.createElement("app-panel") instanceof appPanel);

});

// Mount a reactive template and drive its observed attributes through DOM mutations
it("renders component defaults and updates connected attributes without replacing unrelated values", context => {

    // Observe the legacy component's declared and undeclared attributes
    class appCounter extends Component {

        /** Repaint on changes to registered attributes. */
        static observedAttributes = ["label", "count", "enabled", "unknown"];

        /** Read the visible caption from HTML. */
        public properties:Record<string, CrazycomponentProperty> = {
            label: {type: "string", value: "Initial"},
            rank: {type: "number", value: 3},
            active: {type: "bool", value: "1"},
            archived: {type: "boolean", value: "false"},
            note: {type: "string"}
        };

    }

    // Register the autonomous custom element
    declareAll({"app-counter": appCounter});

    // Prepare the component before connecting it
    const counter = new appCounter();

    // Track renders after native callbacks
    const postRender = context.mock.method(counter, "postRender");

    // Install defaults supplied by the application
    counter.setDefaultProperties({
        count: {type: "number", value: "5"},
        enabled: {type: "boolean", value: true},
        caption: "Draft",
        index: 4,
        disabled: false,
        visible: true
    });

    // Bind a template and module stylesheet
    counter.setHtmlAndCss(
        Handlebars.compile("<strong>{{name}} {{attributes.label}} {{attributes.count}}</strong>"),
        {default: "strong { color: blue; }"}
    );

    // Override the initial label before attachment
    counter.setAttribute("label", "Available");

    // Remain unrendered until connected
    assert.equal(postRender.mock.callCount(), 0);

    // Start the component lifecycle
    document.body.append(counter);

    // Render the component name alongside authored and default attributes
    assert.equal(counter.querySelector("strong")?.textContent, "app-counter Available 5");

    // Render the module stylesheet
    assert.equal(counter.querySelector("style")?.textContent, "strong { color: blue; }");

    // Preserve numeric defaults
    assert.equal(counter.getCurrentAttribute("rank"), 3);

    // Read a typed boolean default
    assert.equal(counter.getCurrentAttribute("enabled"), true);

    // Decode the short boolean type
    assert.equal(counter.getCurrentAttribute("active"), true);

    // Retain a false default
    assert.equal(counter.getCurrentAttribute("archived"), false);

    // Accept a property without an explicit value
    assert.equal(counter.getCurrentAttribute("note"), "");

    // Recognize a declared attribute
    assert.equal(counter.hasCurrentAttribute("label"), true);

    // Ignore unregistered properties
    assert.equal(counter.hasCurrentAttribute("unknown"), false);

    // Update an observed number
    counter.setAttribute("count", "7");

    // Update an observed string
    counter.setAttribute("label", "Published");

    // Repeat the same value without rerendering
    counter.setAttribute("label", "Published");

    // Render once per actual change
    assert.equal(postRender.mock.callCount(), 3);

    // Keep other fields in the updated markup
    assert.equal(counter.querySelector("strong")?.textContent, "app-counter Published 7");

    // Retain numeric typing
    assert.equal(counter.getCurrentAttribute("count"), 7);

    // Add an unregistered observed attribute
    counter.setAttribute("unknown", "x");

    // Keep the new attribute outside the component data
    assert.equal(counter.getCurrentAttribute("unknown"), null);

    // Move the component to another document
    document.implementation.createHTMLDocument().adoptNode(counter);

    // Ignore further mutations while disconnected
    counter.setAttribute("count", "8");

    // Keep the last mounted value
    assert.equal(counter.getCurrentAttribute("count"), 7);

});

// Replace a template before mounting and preserve declared property defaults
it("retains default values when markup is empty and discards a replaced stylesheet", () => {

    // Provide the schema used by the template
    class appSummary extends Component {

        /** Support string labels and numeric values from serialized configuration. */
        public properties:Record<string, CrazycomponentProperty> = {
            caption: {type: "string", value: "Untitled"},
            count: {type: "number", value: "17"}
        };

    }

    // Register the summary tag
    declareAll({"app-summary": appSummary});

    // Prepare the summary component
    const summary = new appSummary();

    // Ignore an empty property name from application configuration
    summary.setDefaultProperties({"": "ignored"});

    // Leave the caption empty in the page markup
    summary.setAttribute("caption", "");

    // Supply initial templates before the final component is selected
    summary.setHtmlAndCss("<p>Loading</p>", () => "p { color: grey; }");

    // Replace both with a template and empty stylesheet module
    summary.setHtmlAndCss(Handlebars.compile("<b>{{attributes.caption}} {{attributes.count}}</b>"), {default: ""});

    // Render the final content
    document.body.append(summary);

    // Keep the configured label for an empty attribute
    assert.equal(summary.innerHTML, "<b>Untitled 17</b>");

    // Normalize the numeric default
    assert.equal(summary.getCurrentAttribute("count"), 17);

    // Reject empty keys in the rendered property collection
    assert.equal(summary.hasCurrentAttribute(""), false);

});

// Observe projected content through the native MutationObserver queue
it("moves children into a component slot and removes extras when no slot exists", async() => {

    // Opt into projected child handling
    class appContainer extends Component {

        /** The static wrapper needs no custom attributes. */
        public properties = {};

    }

    // Expose the fixture to the custom element registry
    declareAll({"app-container": appContainer});

    // Keep authored children inside the wrapping section
    const panel = new appContainer({allowChildNodes: true});

    // Prepare a slot and a plain CSS stylesheet
    panel.setHtmlAndCss("<section>  <slot></slot>  </section>", "section { display: block; }");

    // Mount a second instance without a slot
    const empty = new appContainer({allowChildNodes: true});

    // Render a static heading
    empty.setHtmlAndCss("<h2>  No   slot </h2>", "h2 { display: block; }");

    // Mount both instances
    document.body.append(panel, empty);

    // Preserve the actual projected node
    const child = document.createElement("button");

    // Append it after connection
    panel.append(child);

    // Supply an unsupported child
    empty.append(document.createElement("aside"));

    // Flush the observer queue
    await Promise.resolve();

    // Move the original element into its slot's parent
    assert.equal(panel.querySelector("section button"), child);

    // Keep rendered nodes distinct from inserted children
    assert.ok(panel.querySelector("section")?.hasAttribute("component-id"));

    // Remove unsupported children while retaining the template
    assert.equal(empty.querySelector("aside"), null);

    // Normalize template whitespace
    assert.equal(empty.querySelector("h2")?.textContent, " No slot ");

});

// Exercise light and shadow rendering through the element helper API
it("renders light DOM templates, observed attributes and visible or closed shadow roots", context => {

    // Implement the host fields required by the legacy base
    class appBadge extends ElementBase {

        /** Start without a shadow root. */
        public shadowMode:ShadowRootMode|null = null;

        /** Hold the root for both shadow modes. */
        public shadow:ShadowRoot|null = null;

        /** Store markup until the element connects. */
        public innerHtmlContent:string|null = null;

        /** Provide default host attributes. */
        public attributesCollection = {name: "status", visible: true, archived: false};

    }

    // Register the element before construction
    declareAll({"app-badge": appBadge});

    // Track the observed name change
    const observed = context.mock.method(console, "log", () => undefined);

    // Keep a badge in the light DOM
    const light = new appBadge();

    // Apply the default shadow mode
    light.attachShadowMode();

    // Populate its default host attributes
    light.setAttributes(null);

    // Observe only the declared attribute
    assert.deepEqual(observed.mock.calls.map(call => call.arguments), [["name"]]);

    // Serialize the enabled option
    assert.equal(light.getAttribute("visible"), "true");

    // Serialize the disabled option
    assert.equal(light.getAttribute("archived"), "false");

    // Pass structured settings through native attributes
    light.setAttributes({settings: {active: true}, tags: ["red", "blue"]});

    // Read the original object from the rendered attribute
    assert.equal(light.getAttribute("settings"), '{"active":true}');

    // Keep ordered entries as JSON
    assert.equal(light.getAttribute("tags"), '["red","blue"]');

    // Prepare the native markup
    light.setHtmlContent("<b>Open</b>");

    // Ignore an empty replacement
    light.setHtmlContent("");

    // Apply a stylesheet alongside the markup
    light.setStyleContent({default: "b { color: green; }"});

    // Materialize the light DOM
    document.body.append(light);

    // Append a native node after connection
    light.appendHtmlNode(document.createTextNode(" latest"));

    // Keep the original label
    assert.equal(light.querySelector("b")?.textContent, "Open");

    // Retain the appended text
    assert.equal(light.lastChild?.textContent, " latest");

    // Preserve the supplied stylesheet
    assert.equal(light.querySelector("style")?.textContent, "b { color: green; }");

    // Override the configured mode with an explicit open root
    const open = new appBadge();

    // Start from a conflicting default
    open.shadowMode = "closed";

    // Request an open root through markup
    open.setAttribute("shadow", "open");

    // Attach the requested root
    open.attachShadowMode();

    // Render the content inside the shadow root
    open.setHtmlContent("<span>Private label</span>");

    // Keep its styles in the same scope
    open.setStyleContent({default: "span { color: red; }"});

    // Keep the label out of the host
    assert.equal(open.querySelector("span"), null);

    // Resolve the label through the open root
    assert.equal(open.shadowRoot?.querySelector("span")?.textContent, "Private label");

    // Check style isolation
    assert.equal(open.shadowRoot?.querySelector("style")?.textContent, "span { color: red; }");

    // Request a closed root
    const closed = new appBadge();

    // Override the light DOM default
    closed.setAttribute("shadow", "closed");

    // Attach the hidden root
    closed.attachShadowMode();

    // Append content using the internal shadow handle
    closed.appendHtmlNode(document.createTextNode("Hidden"));

    // Hide the handle from external consumers
    assert.equal(closed.shadowRoot, null);

    // Keep application content reachable by its owner
    assert.equal(closed.shadow?.textContent, "Hidden");

});

// Render the callable against current state on each connection
it("evaluates a callable element template when connected and reconnected", () => {

    // Define a light DOM host for the callable
    class appCaption extends ElementBase {

        /** Render into the host. */
        public shadowMode = null;

        /** Retain no shadow root. */
        public shadow = null;

        /** Use a callable instead of stored markup. */
        public innerHtmlContent = null;

        /** The caption requires no attributes. */
        public attributesCollection = null;

    }

    // Register the caption before construction
    declareAll({"app-caption": appCaption});

    // Keep the content dependent on the current label
    let label = "First";

    // Instantiate the host
    const caption = new appCaption();

    // Defer rendering until attachment
    caption.setHtmlContent(() => `<em>${label}</em>`);

    // Wait for the browser to connect the element
    assert.equal(caption.childElementCount, 0);

    // Trigger the first render
    document.body.append(caption);

    // Render the initial label
    assert.equal(caption.querySelector("em")?.textContent, "First");

    // Simulate removing a view
    caption.remove();

    // Change the state while detached
    label = "Second";

    // Reconnect the original host
    document.body.append(caption);

    // Refresh the label
    assert.equal(caption.querySelector("em")?.textContent, "Second");

});

// Discover partials by scope and preserve their identities during replacement
it("scans registered partials, prioritizes local overrides and remounts the rendered target", context => {

    // Declare one template shared across reloads
    class localReport extends Crazypartial {

        /** Render the report title from each new state. */
        public static html = Handlebars.compile('<section partial="report">{{title}}</section>');

    }

    // Provide application-level partials
    class sharedReport extends Crazypartial {}

    // Isolate local registrations
    const local = new Register();

    // Provide a fallback registry
    const shared = new Register();

    // Ignore empty registrations
    local.register();

    // Keep an empty registry readable
    assert.equal(local.get("report"), null);

    // Register only subclasses
    local.register({report: localReport, invalid: HTMLElement});

    // Provide an overridden name and a global-only name
    shared.register({report: sharedReport, legend: sharedReport});

    // Install both the fallback registry and current page
    Object.defineProperty(window, "Crazyobject", {
        configurable: true,
        value: {partials: shared, currentPage: {get: () => ({name: "Board"})}}
    });

    // Keep the nonpartial out of the local registry
    assert.deepEqual(local.getAll(), {report: localReport});

    // Mount a mixture of local, shared and unknown partials
    document.body.innerHTML = `
        <main><section partial="report">Initial</section><aside partial="missing"></aside></main>
        <footer><span partial="legend">Legend</span><span partial=""></span></footer>
    `;

    // Resolve local and shared partials through a CSS scope
    const selected = local.scan("main, footer");

    // Prefer the local constructor while retaining global fallback
    assert.deepEqual(selected.map(item => item.callable), [localReport, sharedReport]);

    // Resolve a single parent by element
    const main = document.querySelector("main")!;

    // Limit discovery to the requested parent
    assert.deepEqual(local.scan(main).map(item => item.name), ["report"]);

    // Preserve the order of explicitly supplied parents
    assert.deepEqual(local.scan([document.querySelector("footer")!, main]).map(item => item.name), ["legend", "report"]);

    // Skip an empty parent collection
    assert.deepEqual(local.scan([]), []);

    // Construct the live partial from the scanned record
    const partial = new localReport(selected[0]);

    // Retain its identity across reloads
    const id = String(partial.input.id);

    // Identify the mounted node
    assert.equal(partial.input.target.getAttribute("data-partial-id"), id);

    // Fall back to the currently mounted page
    assert.equal(partial.getCurrentPageName(), "Board");

    // Override the active page with the owning page
    Object.assign(partial.input, {page: {className: "Report"}});

    // Use the owning page during remount
    assert.equal(partial.getCurrentPageName(), "Report");

    // Track teardown and setup against the visible node
    const events:string[] = [];

    // Record the old target before replacement
    context.mock.method(partial, "onDestroy", () => events.push("destroy:" + partial.input.target.textContent));

    // Record the newly registered target
    context.mock.method(partial, "onReady", () => events.push("ready:" + partial.input.target.textContent));

    // Render escaped template values
    partial.reload({title: "A & B"});

    // Reuse the replacement target
    partial.reload({title: "Latest"});

    // Preserve lifecycle order across both reloads
    assert.deepEqual(events, ["destroy:Initial", "ready:A & B", "destroy:A & B", "ready:Latest"]);

    // Keep the currently mounted element as the target
    assert.equal(main.querySelector("section"), partial.input.target);

    // Keep the identifier stable
    assert.equal(partial.input.target.getAttribute("data-partial-id"), id);

    // Report completion
    assert.equal(partial.isReloaded, true);

    // Keep a template-free partial intact when no page is available
    const legend = new sharedReport(selected[1]);

    // Simulate page teardown
    Reflect.deleteProperty(window, "Crazyobject");

    // Do not infer a page from stale data
    assert.equal(legend.getCurrentPageName(), "");

    // Allow default lifecycle hooks on a partial without interactive handlers
    const changed = context.mock.fn();

    // Subscribe before revealing the panel
    legend.onChange(changed, {});

    // Show the panel
    legend.enable();

    // Recover without replacing an untemplated node
    legend.reload();

    // Hide the panel and end its lifecycle
    legend.disable();

    // Release the partial
    legend.onDestroy();

    // Keep passive controls from emitting application edits
    assert.equal(changed.mock.callCount(), 0);

    // Preserve the application's existing label
    assert.equal(legend.input.target.textContent, "Legend");

});

// Render static markup without treating it as a callable template
it("replaces a static partial on every reload and retains its identifier", () => {

    // Provide application-owned static markup
    class appNotice extends Crazypartial {

        /** Render the notice without state interpolation. */
        public static html = '<aside partial="notice">Published</aside>';

    }

    // Register the partial for discovery
    const registry = new Register();

    // Associate the markup with the application class
    registry.register({notice: appNotice});

    // Start with a server-rendered placeholder
    document.body.innerHTML = '<div partial="notice">Loading</div>';

    // Discover the mounted element
    const [record] = registry.scan(document.body);

    // Mount the partial
    const notice = new appNotice(record);

    // Render the static content without supplying application state
    notice.reload();

    // Resolve the rendered element
    const first = document.querySelector("aside");

    // Keep the content visible
    assert.equal(first?.textContent, "Published");

    // Bind subsequent operations to the new element
    assert.equal(notice.input.target, first);

    // Refresh the static markup with an unrelated state update
    notice.reload({title: "Ignored"});

    // Replace the previous node
    assert.notEqual(notice.input.target, first);

    // Retain the same application identity
    assert.equal(notice.input.target.getAttribute("data-partial-id"), String(record.id));

    // Keep exactly one mounted notice
    assert.equal(document.body.textContent, "Published");

});

/**
 * Alert Recorder
 *
 * Capture each public notification without displaying a widget.
 */
class alertRecorder implements CrazyAlertDriver {

    /** News notifications. */
    public news = mock.fn();

    /** Informational messages. */
    public info = mock.fn();

    /** Successful actions. */
    public success = mock.fn();

    /** Warnings. */
    public warning = mock.fn();

    /** Error messages. */
    public error = mock.fn();

}

// Route each supported message through the selected driver
it("dispatches notifications to default and named drivers and completes when missing", context => {

    // Start with two independently selectable drivers
    const alerts = new Crazyalert({browser: alertRecorder, panel: alertRecorder});

    // Resolve the default driver
    const fallback = alerts.getDriver("default") as alertRecorder;

    // Resolve the named driver
    const panel = alerts.getDriver("panel") as alertRecorder;

    // Retain the registered driver when a property assignment is attempted
    Reflect.set(alerts, "panel", null);

    // Protect the default binding as well
    Reflect.set(alerts, "default", null);

    // Keep the two instances independent
    assert.notEqual(fallback, panel);

    // Track the fallback completion callback
    const postAction = context.mock.fn();

    // Verify every severity through the driver interface
    for(const level of ["news", "info", "success", "warning", "error"] as const){

        // Invoke the public default alert
        alerts[level]();

        // Deliver exactly once
        assert.equal(fallback[level].mock.callCount(), 1);

        // Route the second message to the named driver
        alerts[level](undefined, {driver: "panel"});

        // Pass the driver selection through to the widget
        assert.deepEqual(panel[level].mock.calls[0].arguments, [undefined, {driver: "panel"}]);

        // Complete the action even if the driver cannot be resolved
        alerts[level](undefined, {driver: "missing", postAction});

    }

    // Run exactly one fallback action per severity
    assert.equal(postAction.mock.callCount(), 5);

});

// Parse ordinary server errors in response order
it("accepts a single error or a list and ignores empty driver names", () => {

    // Support deferred driver registration
    const alerts = new Crazyalert({});

    // Skip the empty name
    alerts.setDriver(alertRecorder, "");

    // Leave the default unassigned
    assert.equal(alerts.getDriver("default"), null);

    // Activate a default driver through a named registration
    alerts.setDriver(alertRecorder, "browser");

    // Resolve the active recorder
    const driver = alerts.getDriver("default") as alertRecorder;

    // Deliver a standalone error
    alerts.parseErrors({code: 404, detail: "Missing"});

    // Parse a list of subsequent errors
    alerts.parseErrors([{code: 400}, {code: 500, type: "error"}]);

    // Ignore an empty list
    alerts.parseErrors([]);

    // Keep all messages in application order
    assert.deepEqual(driver.error.mock.calls.map(call => call.arguments[0]), [
        {code: 404, detail: "Missing"},
        {code: 400},
        {code: 500, type: "error"}
    ]);

});

// Route server messages by the exact alert name
it("dispatches each recognized level once and falls back for unexpected server values", () => {

    // Create a recorder for the batch
    const alerts = new Crazyalert({browser: alertRecorder});

    // Observe the active driver
    const driver = alerts.getDriver("default") as alertRecorder;

    // Include each supported notification
    const levels = ["news", "info", "success", "warning", "error"] as const;

    // Preserve the supplied details when dispatching
    const messages = levels.map(type => ({type, code: 200, detail: type}));

    // Dispatch a mixed batch
    alerts.parseErrors(messages);

    // Check each destination individually
    for(const message of messages)

        // Match the exact driver payload
        assert.deepEqual(driver[message.type].mock.calls.map(call => call.arguments[0]), [message]);

    // Simulate malformed levels from an untyped JSON response
    const unknown = JSON.parse('[{"type":"unexpected","code":400},{"type":"0","code":401},{"type":"constructor","code":403}]');

    // Always use the default error channel for unknown names
    alerts.parseErrors(unknown);

    // Verify that only the expected fallback messages were added
    assert.deepEqual(driver.error.mock.calls.slice(1).map(call => call.arguments[0]), unknown);

});

// Exercise the CSS callback during native component updates
it("renders dynamic styles with current attributes and replaces them on change", () => {

    // Define a component with an observed theme
    class appTheme extends Component {

        /** Repaint on color changes. */
        static observedAttributes = ["color"];

        /** Default text color. */
        public properties:Record<string, CrazycomponentProperty> = {color: {type: "string", value: "red"}};

    }

    // Register the themed element
    declareAll({"app-theme": appTheme});

    // Create the element
    const theme = new appTheme();

    // Render CSS using the same data as the HTML template
    theme.setHtmlAndCss("<span>Text</span>", Handlebars.compile("{{name}} span { color: {{attributes.color}}; }"));

    // Render the initial color
    document.body.append(theme);

    // Check output without any function source text
    assert.equal(theme.querySelector("style")?.textContent, "app-theme span { color: red; }");

    // Trigger a rerender
    theme.setAttribute("color", "blue");

    // Avoid accumulating stylesheets
    assert.equal(theme.querySelectorAll("style").length, 1);

    // Read the updated color
    assert.equal(theme.querySelector("style")?.textContent, "app-theme span { color: blue; }");

});

// Check both documented spellings of boolean properties
for(const type of ["bool", "boolean"] as const)

    // Exercise defaults, markup and subsequent changes
    it(`keeps ${type} attributes consistent through connection and updates`, () => {

        // Observe native and string values
        class appToggle extends Component {

            /** Repaint the toggle when its state changes. */
            static observedAttributes = ["enabled"];

            /** Expose a native boolean default and a markup override. */
            public properties:Record<string, CrazycomponentProperty> = {
                enabled: {type, value: true},
                archived: {type, value: true}
            };

        }

        // Register each variant separately
        declareAll({[`app-toggle-${type}`]: appToggle});

        // Create the toggle
        const toggle = new appToggle();

        // Override the default before attachment
        toggle.setAttribute("enabled", "false");

        // Render the current state
        toggle.setHtmlAndCss(Handlebars.compile("<b>{{attributes.enabled}}</b>"), "");

        // Connect to the browser
        document.body.append(toggle);

        // Respect native true
        assert.equal(toggle.getCurrentAttribute("archived"), true);

        // Use the initial markup
        assert.equal(toggle.getCurrentAttribute("enabled"), false);

        // Preserve the last accepted boolean when a token is unknown
        toggle.setAttribute("enabled", "invalid");

        // Keep the prior false value
        assert.equal(toggle.getCurrentAttribute("enabled"), false);

        // Check all documented spellings in both directions
        for(const value of ["true", "false", "1", "0", "TRUE", "FALSE"]){

            // Update the observed value
            toggle.setAttribute("enabled", value);

            // Compute the expected state
            const expected = ["true", "1", "TRUE"].includes(value);

            // Expose the typed value to consumers
            assert.equal(toggle.getCurrentAttribute("enabled"), expected);

            // Update the rendered template too
            assert.equal(toggle.querySelector("b")?.textContent, String(expected));

        }

    });

// Exercise typed updates that the native DOM would first coerce to strings
it("applies typed attribute updates to the component's next render", () => {

    // Expose an element with properties supplied by application defaults
    class appTypedBadge extends Component {

        /** The application supplies the property schema at runtime. */
        public properties = {};

    }

    // Register the application element
    declareAll({"app-typed-badge": appTypedBadge});

    // Create the component
    const badge = new appTypedBadge();

    // Declare the supported attribute types
    badge.setDefaultProperties({
        title: {type: "string", value: "Before"},
        count: {type: "number", value: 3},
        enabled: {type: "boolean", value: false}
    });

    // Render typed data from the property collection
    badge.setHtmlAndCss(Handlebars.compile("<b>{{attributes.title.value}} {{attributes.count}} {{attributes.enabled}}</b>"), "");

    // Connect the badge
    document.body.append(badge);

    // Access the legacy attribute adapter for inputs that cannot pass through HTML
    const adapter = Reflect.get(badge, "crazy");

    // Accept a complete text descriptor
    assert.equal(adapter.updateAttribute("title", {type: "string", value: "Ready"}), true);

    // Reject a mismatched descriptor
    assert.equal(adapter.updateAttribute("title", {type: "number", value: 7}), false);

    // Accept a numeric primitive without a DOM conversion
    assert.equal(adapter.updateAttribute("count", 0), true);

    // Preserve the typed zero
    assert.equal(badge.getCurrentAttribute("count"), 0);

    // Apply a boolean descriptor with the long spelling
    assert.equal(adapter.updateAttribute("enabled", {type: "boolean", value: true}), true);

    // Preserve its value in the rendered output
    assert.equal(badge.render(), "<b>Ready 0 true</b>");

    // Accept a native boolean
    assert.equal(adapter.updateAttribute("enabled", false), true);

    // Read the new value through the public interface
    assert.equal(badge.getCurrentAttribute("enabled"), false);

    // Treat the short spelling as the same boolean type
    assert.equal(adapter.updateAttribute("enabled", {type: "bool", value: "1"}), true);

    // Reject a descriptor with an incompatible value type
    assert.equal(adapter.updateAttribute("enabled", {type: "string", value: "false"}), false);

    // Apply a subsequent change through the adapter callback
    adapter.attributeChangedCallback("count", "0", "12");

    // Read the new number alongside the last valid property values
    assert.equal(badge.render(), "<b>Ready 12 true</b>");

});
