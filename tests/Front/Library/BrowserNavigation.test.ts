/**
 * Browser Navigation Tests
 *
 * Exercise page registration, browser history, declarative redirects and mapped actions.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import PageRegistry from "../../../src/Front/Library/Register/Page";
import PageHistory from "../../../src/Front/Library/History/Page";
import CurrentPage from "../../../src/Front/Library/Current/Page";
import PageLoader from "../../../src/Front/Library/Loader/Page";
import Methods from "../../../src/Front/Library/Map/Module/Map";
import Redirect from "../../../src/Front/Library/Dom/Redirect";
import Events from "../../../src/Front/Library/Utility/Events";
import PageError from "../../../src/Front/Library/Error/Page";
import Crazypage from "../../../src/Front/Library/Crazypage";
import Api from "../../../src/Front/Library/Map/Api";
import {it, type TestContext} from "node:test";
import assert from "node:assert/strict";
import {JSDOM} from "jsdom";

/**
 * Browser Fixture
 *
 * Leave network and rendering to the page loader suite while recording its inputs.
 *
 * @param context Current test
 * @param entries Persistent global route arguments
 * @returns Browser services and observed navigations
 */
function browser(context:TestContext, entries:Record<string,string> = {}){

    // Give each test an isolated navigation history
    const dom = new JSDOM("<!doctype html><body></body>", {url: "https://app.test/reports"});

    // Keep native globals for restoration
    const descriptors = new Map<string, PropertyDescriptor|undefined>();

    // Use one realm for document events and redirect targets
    for(const key of ["window", "document", "HTMLElement", "HTMLAnchorElement", "Event"] as const){

        // Preserve the host descriptor
        descriptors.set(key, Object.getOwnPropertyDescriptor(globalThis, key));

        // Expose the corresponding browser API
        Object.defineProperty(globalThis, key, {configurable: true, value: dom.window[key]});

    }

    // Isolate static listeners and browser globals
    context.after(() => {

        // Release registered redirect handlers before closing the document
        Redirect.clearAll();

        // Close the window and remove document listeners
        dom.window.close();

        // Restore the host environment
        for(const [key, descriptor] of descriptors){

            // Restore an existing host property
            if(descriptor)

                // Restore its original descriptor
                Object.defineProperty(globalThis, key, descriptor);

            else

                // Remove globals introduced by the test
                Reflect.deleteProperty(globalThis, key);

        }

    });

    // Match localForage iteration, including early exit on a returned value
    const iterate = context.mock.fn(async(callback:(value:string, key:string) => unknown) => {

        // Prepare the iteration result
        let result:unknown;

        // Enumerate the persistent arguments in insertion order
        for(const [key, value] of Object.entries(entries)){

            // Forward each stored value
            result = callback(value, key);

            // Stop only for an explicit result
            if(result !== undefined)

                // Respect the iterator contract
                break;

        }

        // Return the result
        return result;

    });

    // Create the same registration event used by the browser bootstrap
    const events = new Events();

    // Register the first-page notification
    events.add("onFirstPageRegistered");

    // Keep the real registry available to current-page listeners
    const registerPage = new PageRegistry();

    // Supply the browser application services
    Object.assign(window, {Crazyobject: {
        events,
        registerPage,
        hash: {get: () => "rev"},
        state: {globalStore: {iterate}},
    }});

    // Capture the public entry point of each page load
    const load = context.mock.method(PageLoader, "loadPageDetail", async(options:LoaderPageOptions) => options);

    // Keep loader initialization independent of page-specific assets and requests
    for(const stage of [
        "loadPreAction", "loadUrl", "openNewTab", "loadPageCacheManager", "loadScript",
        "loadPageState", "updateUrl", "updateTitle", "cleanPotentialExisitingPartials",
        "loadStyle", "loadContent", "registerInHistory", "applyColorSchema", "scanPartials",
        "loadOnReadyScript", "loadPostAction", "setCurrentPage",
    ] as const)

        // Preserve options through the actual loader sequence
        context.mock.method(PageLoader, stage, async(options:LoaderPageOptions) => options);

    // Prepare the fixture
    const result = {registerPage, load, iterate};

    // Return the browser services
    return result;

}

// Ensure the page stays disconnected after removing its event handler
it("stops declarative navigation after clearing a redirect", async(context) => {

    // Track navigation and storage activity
    const {load, iterate} = browser(context, {team: "design"});

    // Prepare a named button
    document.body.innerHTML = '<button data-redirect-name="Reports">Reports</button>';

    // Find the link target
    const button = document.querySelector("button")!;

    // Register the listener
    Redirect.scan();

    // Clear the target
    Redirect.clear(button);

    // Remove the generated identifier
    assert.equal(button.hasAttribute(Redirect.ID), false);

    // Try the previous action
    button.click();

    // Wait for pending storage lookups
    await new Promise(resolve => setImmediate(resolve));

    // Leave the active route untouched
    assert.equal(load.mock.callCount(), 0);

    // Avoid reading storage after cleanup
    assert.equal(iterate.mock.callCount(), 0);

});

// Keep explicit rescans idempotent and respect per-control opt-outs
it("replaces redirect listeners on rescan and removes all registered controls", async(context) => {

    // Track the navigation requests
    const {load} = browser(context);

    // Simulate an application without a persistent argument store
    window.Crazyobject.state.globalStore = null;

    // Include a disabled redirect and an incomplete declaration
    document.body.innerHTML = [
        '<button data-redirect-name="Reports">Reports</button>',
        '<button data-redirect-name="Settings" data-redirect-omit>Settings</button>',
        '<button data-redirect-name="">Pending</button>',
    ].join("");

    // Select the enabled button
    const button = document.querySelector("button")!;

    // Begin with an empty registry
    assert.equal(Redirect.getAll(), null);

    // Register the available action
    Redirect.scan();

    // Capture its public identifier
    const id = button.dataset.redirectId!;

    // Scan only new actions
    Redirect.scan();

    // Retain the original identifier
    assert.equal(Redirect.getByID(id), button);

    // Restrict registration to active named buttons
    assert.deepEqual(Redirect.getAll(), [button]);

    // Force listener replacement
    Redirect.scan(document.body, false);

    // Supply a modified click
    const click = new window.MouseEvent("click", {ctrlKey: true, cancelable: true});

    // Prevent native navigation
    assert.equal(button.dispatchEvent(click), false);

    // Wait for the optional argument lookup
    await new Promise(resolve => setImmediate(resolve));

    // Keep exactly one capturing handler after the rescan
    assert.equal(load.mock.callCount(), 1);

    // Honor the keyboard modifier
    assert.equal(load.mock.calls[0].arguments[0].openInNewTab, true);

    // Remove all remaining listeners
    Redirect.clearAll();

    // Drop the public identifier
    assert.equal(button.hasAttribute(Redirect.ID), false);

    // Remove the registry entry
    assert.equal(Redirect.getByID(id), null);

    // Leave the button to the browser
    button.click();

    // Wait for a possible stale callback
    await new Promise(resolve => setImmediate(resolve));

    // Prevent a second navigation after cleanup
    assert.equal(load.mock.callCount(), 1);

});

// Exercise the localForage iterator when persistent arguments are absent or repeated
for(const entries of [{}, {team: "design"}, {team: "design", region: "north"}] as Record<string,string>[]){

    // Preserve the destination regardless of the number of global arguments
    it("opens a named redirect with " + Object.keys(entries).length + " stored arguments", async(context) => {

        // Supply the persisted route arguments
        const {load} = browser(context, entries);

        // Configure a named destination
        document.body.innerHTML = '<a data-redirect-name="Reports">Reports</a>';

        // Identify the link before binding
        const link = document.querySelector("a")!;

        // Exercise an explicit new tab with multiple route arguments
        if(entries.region)

            // Ask the loader to open another tab
            link.target = "_blank";

        // Register the declarative link
        Redirect.scan();

        // Follow the destination
        link.click();

        // Wait for global route arguments
        await new Promise(resolve => setImmediate(resolve));

        // Navigate only once
        assert.equal(load.mock.callCount(), 1);

        // Inspect the loader input
        const options = load.mock.calls[0].arguments[0];

        // Keep the requested page name
        assert.equal(options?.name, "Reports");

        // Respect the anchor's requested tab
        assert.equal(Boolean(options.openInNewTab), link.target === "_blank");

        // Forward all available arguments
        assert.deepEqual(options.arguments ?? {}, entries);

    });

}

/**
 * Reports Page
 *
 * Expose a stable route name independently of class mangling.
 */
class reportsPage extends Crazypage {

    /** @var className Name used for registration */
    public static readonly className = "Reports";

    /** @var onReady Empty fixture lifecycle */
    public onReady = ():void => {};

}

// Accept scripts registered before or after application bootstrap
for(const preloaded of [false, true]){

    // Load the first registered page once regardless of registration timing
    it("initializes the current page with a " + (preloaded ? "preloaded" : "deferred") + " script", async(context) => {

        // Prepare the browser registry
        const {registerPage, load} = browser(context);

        // Start without any matching route
        assert.equal(registerPage.getRegistered("Reports"), null);

        // Register a script emitted before the client application
        if(preloaded)

            // Simulate an existing page script
            registerPage.register(reportsPage);

        // Start tracking the active page
        const current = new CurrentPage();

        // Wait for explicit registration when the page loads later
        if(!preloaded){

            // Fail cleanly if no page is available yet
            assert.throws(() => current.execute(), PageError);

            // Register the first page after startup
            registerPage.register(reportsPage);

        }

        // Register the same page script again
        registerPage.register(reportsPage);

        // Resolve the original registration
        const registration = registerPage.getRegistered("Reports");

        // Require the registration
        assert.ok(registration);

        // Ignore repeated page registrations
        assert.deepEqual(registerPage.getAll(), [registration]);

        // Reject anonymous lookups
        assert.equal(registerPage.getRegistered(""), null);

        // Preserve the registered page class
        assert.equal(registration.classReference, reportsPage);

        // Construct the versioned URL on the active origin
        assert.equal(registration.scriptUrl.href, "https://app.test/dist/Reports.rev.js");

        // Mount the first script only once
        assert.equal(load.mock.callCount(), 1);

        // Read the initial page definition
        const initial = load.mock.calls[0].arguments[0];

        // Reuse the initial server-rendered markup
        assert.deepEqual(initial, {
            name: "Reports",
            scriptLoaded: reportsPage,
            status: {
                scriptRegistered: true,
                contentLoaded: true,
                styleLoaded: true,
                urlLoaded: true,
                urlUpdated: true,
            },
        });

        // Store the active page after mounting
        current.set(initial);

        // Retain the page by identity
        assert.equal(current.get(), initial);

        // Execute the current page again
        current.execute();

        // Reuse the active page definition
        assert.equal(load.mock.calls[1].arguments[0], initial);

        // Finish queued loader tasks
        await new Promise(resolve => setImmediate(resolve));

    });

}

// Replay only known destinations with fresh lifecycle flags
it("replays the original history entry after a browser navigation", async(context) => {

    // Track requests from the history listener
    const {load} = browser(context);

    // Install the popstate handler
    const history = new PageHistory();

    // Start without back or forward actions
    assert.equal(history.getBack(), null);

    // Start with an empty forward stack
    assert.equal(history.getForward(), null);

    // Skip anonymous locations
    history.register({href: "", loader: {name: "Anonymous"}});

    // Prepare the destination
    const href = window.location.href;

    // Retain the original loader across duplicate history registration
    const loader = {name: "Reports", status: {urlLoaded: true, styleLoaded: false, onReadyExecuted: true}};

    // Register the original route
    history.register({href, loader});

    // Attempt to replace the same route without a new state
    history.register({href, loader: {name: "Duplicate"}});

    // Add an alternate state for the same location
    history.register({href, loader: {name: "Filtered"}, state: {team: "design"}});

    // Visit an unregistered address
    window.history.pushState(null, "", "/other");

    // Notify the installed browser listener
    window.dispatchEvent(new window.PopStateEvent("popstate"));

    // Ignore unknown paths
    assert.equal(load.mock.callCount(), 0);

    // Restore the registered location
    window.history.replaceState(null, "", href);

    // Replay the route
    window.dispatchEvent(new window.PopStateEvent("popstate"));

    // Request a single replay
    assert.equal(load.mock.callCount(), 1);

    // Preserve the first loader and rerun completed stages
    assert.deepEqual(load.mock.calls[0].arguments[0], {
        name: "Reports",
        status: {urlLoaded: false, styleLoaded: false, onReadyExecuted: false},
    });

    // Finish the loader before closing the window
    await new Promise(resolve => setImmediate(resolve));

});

// Dispatch public actions through the API and module proxies
it("resolves direct, aliased, literal and default actions from a module map", () => {

    /**
     * Report Actions
     *
     * Share named operations without exposing non-callable metadata.
     */
    class reportActions extends Methods {

        /** @var title Static metadata */
        public static title = "Reports";

        /**
         * Join Path
         *
         * @param root Route root
         * @param id Report identifier
         * @returns {string} Relative report URL
         */
        public static join(root:string, id:number):string {

            // Prepare the relative path
            const result = root + "/" + id;

            // Return the result
            return result;

        }

    }

    // Extract the declared static operations
    const aliases = reportActions.getMethodsAlias();

    // Exclude metadata and inherited helpers
    assert.deepEqual(Object.keys(aliases), ["join"]);

    // Register a mix of method definitions
    const api = new Api({
        reports: {
            path: "join",
            total: (left:number, right:number) => left + right,
            title: "Reports",
            export: null,
        },
    }, aliases);

    // Resolve the property exposed by the API proxy
    const reports = Reflect.get(api, "reports");

    // Resolve an alias on the module proxy
    assert.equal(reports.path("/reports", 42), "/reports/42");

    // Pass every argument to a custom callback
    assert.equal(api.get("reports").call("total", 3, 5), 8);

    // Preserve unaliased text
    assert.equal(reports.title(), "Reports");

    // Format the standard response for a declared placeholder
    assert.equal(reports.export("csv", 3), 'reports.export called with ["csv",3]');

    // Keep symbol inspection independent of mapped actions
    assert.equal(reports[Symbol.iterator], undefined);

    // Allow feature detection for absent modules
    assert.equal(Reflect.get(api, "missing"), undefined);

    // Explain explicit missing-module requests
    assert.throws(() => api.get("missing"), /Module 'missing' not found/);

    // Identify unknown methods and their module
    assert.throws(() => reports.missing(), /Method "missing" does not exist in module "reports"/);

    // Reject invalid externally loaded maps
    assert.throws(() => new Api(JSON.parse('"invalid"')), /Invalid map array/);

});
