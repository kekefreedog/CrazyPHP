/**
 * Form Adapter Test
 *
 * Verify opt-in widget initialization, legacy fallback and lifecycle cleanup.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependencies
 */
import type KmaterializeType from "../../../../src/Front/Library/Utility/Form/Adapter/Kmaterialize";
import type FormType from "../../../../src/Front/Library/Utility/Form";
import {after, before, beforeEach, describe, it, type TestContext} from "node:test";
import type TomSelect from "tom-select";
import assert from "node:assert/strict";
import {JSDOM} from "jsdom";

/** Test Fixtures
 ******************************************************
 */

let Kmaterialize:typeof KmaterializeType;
let Form:typeof FormType;
let dom:JSDOM;
// Keep the FormData implementation recognized by the native Request constructor
const NativeFormData = globalThis.FormData;

const forms:FormType[] = [];
const descriptors = new Map<string, PropertyDescriptor|undefined>();
const TIMER_KEYS = new Set(["performance", "setTimeout", "clearTimeout", "setInterval", "clearInterval", "setImmediate", "clearImmediate", "queueMicrotask"]);

/** Lifecycle
 ******************************************************
 */

// Install the DOM environment before loading browser-dependent modules
before(async() => {

    dom = new JSDOM("<!doctype html><html><body></body></html>", {url: "http://localhost/", pretendToBeVisual: true});

    // Install DOM globals while preserving Node timers
    for(const key of Object.getOwnPropertyNames(dom.window)){

        if(TIMER_KEYS.has(key))
            continue;

        // Save the original global descriptor
        const previous = Object.getOwnPropertyDescriptor(globalThis, key);
        if(previous && !previous.configurable)
            continue;

        // Expose the DOM property for widget initialization
        descriptors.set(key, previous);
        Object.defineProperty(globalThis, key, {value: (dom.window as any)[key], configurable: true, writable: true});

    }

    // jsdom has no layout engine; these tests exercise values and widget lifecycle.
    descriptors.set("ResizeObserver", Object.getOwnPropertyDescriptor(globalThis, "ResizeObserver"));
    Object.defineProperty(globalThis, "ResizeObserver", {
        configurable: true,
        value: class {
            observe():void {}
            unobserve():void {}
            disconnect():void {}
        },
    });

    // Provide the text and layout APIs used by widgets
    Object.defineProperty(HTMLElement.prototype, "innerText", {
        configurable: true,
        get(){ return this.textContent; },
        set(value:string){ this.textContent = value; },
    });
    Element.prototype.getAnimations = () => [];
    window.matchMedia = (media:string):MediaQueryList => ({
        matches: true,
        media,
        onchange: null,
        addListener() {},
        removeListener() {},
        addEventListener() {},
        removeEventListener() {},
        dispatchEvent: () => true,
    });
    Object.defineProperty(document, "fonts", {value: {ready: Promise.resolve()}});
    (window as any).Crazyobject = {currentPage: {get: () => undefined, set: () => {}}};

    // Load utilities after installing their browser dependencies
    Form = (await import("../../../../src/Front/Library/Utility/Form")).default;
    Kmaterialize = (await import("../../../../src/Front/Library/Utility/Form/Adapter/Kmaterialize")).default;

});

// Destroy forms and restore the original global environment
after(async() => {

    forms.forEach(form => form.destroy());
    dom.window.close();
    await new Promise(resolve => setTimeout(resolve, 0));

    // Restore global descriptors after widget cleanup
    for(const [key, descriptor] of descriptors){

        if(descriptor)
            Object.defineProperty(globalThis, key, descriptor);
        else
            Reflect.deleteProperty(globalThis, key);

    }

});

/**
 * Create Form
 *
 * Keep each form attached while its widgets are initialized.
 *
 * @param markup
 * @param options
 * @returns Form element and initialized utility
 */
const create = (markup:string, options:Partial<FormOptions> = {}) => {

    // Attach the form before initializing widgets
    const element = document.createElement("form");
    element.innerHTML = markup;
    document.body.append(element);

    // Track the utility for lifecycle cleanup
    const instance = new Form(element, options);
    forms.push(instance);

    // Return the attached fixture
    return {element, instance};

};

const PASSWORD = '<div><input name="password" type="password" data-password-toggle><button data-password-toggle-icon>Toggle</button></div>';

/** Tests | Form adapter
 ******************************************************
 */

describe("Form adapter", () => {

    it("keeps the existing handler when no adapter is selected", async() => {

        // Prepare the test fixture
        const {element, instance} = create(PASSWORD);
        await instance.ready;
        element.querySelector("button")!.click();

        // Assert the legacy password handler remains selected
        assert.equal(element.querySelector("input")!.type, "password");
        assert.equal((instance as any)._adapter, null);

    });

    it("selects kmaterialize and destroys its widgets and form listeners", async() => {

        // Prepare the test fixture
        let submitted = 0;
        const {element, instance} = create(PASSWORD, {adapter: "kmaterialize", onSubmitDone: () => submitted++});
        await instance.ready;
        const input = element.querySelector("input")!;
        const button = element.querySelector("button")!;
        button.click();

        // Assert the password widget state and lifecycle
        assert.equal(input.type, "text");
        assert.ok((instance as any)._adapter instanceof Kmaterialize);
        assert.equal(instance.getFormData(element).get("password"), "");

        instance.destroy();
        instance.destroy();
        button.type = "button";
        const previous = input.type;
        button.click();
        element.dispatchEvent(new Event("submit", {cancelable: true}));

        // Assert the password widget state and lifecycle
        assert.equal(input.type, previous);
        assert.equal(submitted, 0);

    });

    it("runs application overrides before the adapter and falls back for unhandled inputs", async() => {

        // Prepare the test fixture
        const visited:string[] = [];
        const {element, instance} = create(PASSWORD + '<input name="plain" value="hello">', {
            adapter: "kmaterialize",
            initializeInput: async(input) => {

                visited.push(input.name);
                return input.name === "password";

            },
        });
        await instance.ready;

        // Assert application overrides run before adapter fallback
        assert.deepEqual(visited, ["password", "plain"]);
        assert.equal((element.querySelector("input") as any).M_PasswordInput, undefined);
        assert.equal(instance.getFormData(element).get("plain"), "hello");

    });

    it("delegates remote and dependent selects to existing handlers", async() => {

        // Prepare the test fixture
        const adapter = new Kmaterialize();
        const form = document.createElement("form");
        for(const attribute of ["data-select-remote", "data-depends"]){

            const select = document.createElement("select");
            select.setAttribute(attribute, "source");
            form.append(select);

            // Assert remote and dependent selects use the existing handler
            assert.equal(await adapter.initialize(select, form), false);
            assert.equal((select as any).tomselect, undefined);

        }

        adapter.destroy();

    });

    it("stops initialization when destroyed while an application override is pending", async() => {

        // Prepare the test fixture
        let release!:() => void;
        let started!:() => void;
        const pending = new Promise<void>(resolve => {

            release = resolve;

        });
        const entered = new Promise<void>(resolve => {

            started = resolve;

        });
        let calls = 0;
        const {element, instance} = create(PASSWORD+PASSWORD, {
            adapter: "kmaterialize",
            initializeInput: async() => {

                calls++;
                started();
                await pending;
                return false;

            },
        });
        await entered;
        instance.destroy();
        release();
        await instance.ready;

        // Assert destruction stops further initialization
        assert.equal(calls, 1);

        for(const input of element.querySelectorAll("input"))

            // Assert the destroyed form retains no password widget
            assert.equal((input as any).M_PasswordInput, undefined);

    });

    it("destroys widgets that finish loading after adapter destruction", async() => {

        // Prepare the test fixture
        const adapter = new Kmaterialize();
        let release!:() => void;
        let destroyed = 0;
        const ready = new Promise<void>(resolve => {

            release = resolve;

        });
        const pending = (adapter as any)._track({ready, destroy: () => destroyed++});
        adapter.destroy();
        release();
        await pending;

        // Assert a late widget is destroyed once
        assert.equal(destroyed, 1);

    });

    it("synchronizes interval values, readonly state and reset defaults", async() => {

        // Prepare the test fixture
        const {element, instance} = create('<div><input type="hidden" name="interval" data-type="text" data-filter-range-interval value="[20:80]" default="[20:80]"><div class="range-interval"><input type="range" min="0" max="100" value="20"><input type="range" min="0" max="100" value="80"></div></div>', {adapter: "kmaterialize"});
        await instance.ready;
        const value = element.querySelector<HTMLInputElement>("[name=interval]")!;
        const handles = element.querySelectorAll<HTMLInputElement>("input[type=range]");
        handles[0].value = "30";
        handles[0].dispatchEvent(new Event("input", {bubbles: true}));

        // Assert the serialized form value
        assert.equal(instance.getFormData(element).get("interval"), "[30:80]");

        value.readOnly = true;
        await Promise.resolve();

        // Assert state and defaults reach the range handles
        assert.equal(handles[0].disabled, true);
        assert.equal(handles[1].disabled, true);

        value.readOnly = false;
        element.reset();
        await Promise.resolve();

        // Assert the stored value survives reset or listener cleanup
        assert.equal(value.value, "[20:80]");
        assert.equal(handles[0].value, "20");
        assert.equal(handles[1].value, "80");
        assert.equal(handles[0].disabled, false);

    });

    it("uses kmaterialize for filter operators without a Materialize webpack alias", async() => {

        // Prepare the test fixture
        const {element, instance} = create('<div class="filter-field"><select class="filter-operator" data-operator-name="value"><option value="=">=</option><option value="!=">!=</option></select><input name="value" value="hello"></div>', {adapter: "kmaterialize", filter: true});
        await instance.ready;
        const operator = element.querySelector("select")!;

        // Assert the operator widget lifecycle
        assert.ok((operator as any).M_FormSelect);

        operator.value = "!=";
        operator.dispatchEvent(new Event("change", {bubbles: true}));

        // Assert the serialized form value
        assert.equal(instance.getFormData(element).get("value"), "!=hello");

        instance.destroy();

        // Assert the operator widget lifecycle
        assert.equal((operator as any).M_FormSelect, undefined);

    });

    it("rejects unknown adapters through the ready promise", async() => {

        // Prepare the test fixture
        const {instance} = create("", {adapter: "unknown" as any});
        await assert.rejects(instance.ready, /Unknown form adapter/);

    });

});

/** Tests | Number filter bounds
 ******************************************************
 */

describe("Number filter bounds", () => {

    const markup = '<fieldset data-number-bounds><input type="hidden" name="amount" data-type="number" data-filter-number-bounds value="&gt;=0" default="&gt;=0"><input type="number" step="any" data-number-bound="min"><input type="number" step="any" data-number-bound="max"><span data-number-bounds-error hidden></span></fieldset>';
    /**
     * Set Up Number Bounds
     *
     * @returns Form fixture, endpoint controls and edit helper
     */
    const setup = async() => {

        const result = create(markup, {filter: true, adapter: "kmaterialize"});
        await result.instance.ready;
        const min = result.element.querySelector<HTMLInputElement>("[data-number-bound=min]")!;
        const max = result.element.querySelector<HTMLInputElement>("[data-number-bound=max]")!;
        const value = result.element.querySelector<HTMLInputElement>("[name=amount]")!;
        /**
         * Edit Endpoint
         *
         * @param field
         * @param value
         * @returns {void}
         */
        const edit = (field:HTMLInputElement, value:string):void => {

            field.value = value;
            field.dispatchEvent(new Event("input", {bubbles: true}));

        };
        return {...result, min, max, value, edit};

    };

    it("serializes zero, one-sided values, decimals and empty bounds", async() => {

        // Prepare the test fixture
        const {element, instance, min, max, edit} = await setup();
        const get = () => instance.getFormData(element).get("amount");

        // Assert the encoded numeric condition
        assert.equal(get(), ">=0");

        edit(max, "50.5");

        // Assert the encoded numeric condition
        assert.equal(get(), "=[0:50.5]");

        edit(min, "");

        // Assert the encoded numeric condition
        assert.equal(get(), "<=50.5");

        edit(max, "");

        // Assert the encoded numeric condition
        assert.equal(get(), null);

        edit(min, "-2.5");

        // Assert the encoded numeric condition
        assert.equal(get(), ">=-2.5");

        edit(max, "-2.5");

        // Assert the encoded numeric condition
        assert.equal(get(), "=[-2.5:-2.5]");

    });

    it("keeps invalid endpoints visible and omits their condition", async() => {

        // Prepare the test fixture
        const {element, instance, min, max, edit} = await setup();
        edit(max, "10");
        edit(min, "20");
        await Promise.resolve();

        // Assert endpoint values and the resulting filter state
        assert.equal(min.value, "20");
        assert.equal(max.value, "10");
        assert.equal(min.validity.valid, false);
        assert.equal(element.querySelector<HTMLElement>("[data-number-bounds-error]")!.hidden, false);
        assert.equal(instance.getFormData(element).get("amount"), null);

        edit(min, "5");

        // Assert corrected bounds become valid
        assert.equal(min.validity.valid, true);
        assert.equal(instance.getFormData(element).get("amount"), "=[5:10]");

    });

    it("restores encoded values and authored defaults after reset and clear", async() => {

        // Prepare the test fixture
        const {element, instance, min, max} = await setup();
        instance.setValue({amount: "<=8.25"});

        // Assert endpoint values and the resulting filter state
        assert.equal(min.value, "");
        assert.equal(max.value, "8.25");

        instance.setValue({amount: "=[-3:9]"});

        // Assert endpoint values and the resulting filter state
        assert.equal(min.value, "-3");
        assert.equal(max.value, "9");

        element.reset();
        await new Promise(resolve => setTimeout(resolve, 0));

        // Assert the serialized form value
        assert.equal(instance.getFormData(element).get("amount"), ">=0");
        assert.equal(min.value, "0");
        assert.equal(max.value, "");

        instance.resetValue(true);
        await new Promise(resolve => setTimeout(resolve, 0));

        // Assert endpoint values and the resulting filter state
        assert.equal(min.value, "");
        assert.equal(max.value, "");
        assert.equal(instance.getFormData(element).get("amount"), null);

    });

    it("restores URL conditions and removes stale keys when emptied", async() => {

        window.history.replaceState({}, "", "/?filters[bounds_url][amount]=%3C%3D50&keep=yes");
        const element = document.createElement("form");
        element.id = "bounds_url";
        element.innerHTML = markup;
        document.body.append(element);
        const instance = new Form(element, {filter: true});
        forms.push(instance);
        await instance.ready;
        const min = element.querySelector<HTMLInputElement>("[data-number-bound=min]")!;
        const max = element.querySelector<HTMLInputElement>("[data-number-bound=max]")!;

        // Assert endpoint values and the resulting filter state
        assert.equal(min.value, "");
        assert.equal(max.value, "50");

        max.value = "";
        max.dispatchEvent(new Event("change", {bubbles: true}));

        // Assert clearing bounds preserves unrelated URL parameters
        assert.equal(new URLSearchParams(window.location.search).has("filters[bounds_url][amount]"), false);
        assert.equal(new URLSearchParams(window.location.search).get("keep"), "yes");

        window.history.replaceState({}, "", "/");

    });

    it("honors disabled and readonly state and releases listeners", async() => {

        // Prepare the test fixture
        const {element, instance, min, max, value, edit} = await setup();
        value.disabled = true;
        await Promise.resolve();

        // Assert disabled bounds are excluded from submission
        assert.equal(min.disabled, true);
        assert.equal(max.disabled, true);
        assert.equal(instance.getFormData(element).get("amount"), null);

        value.disabled = false;
        value.readOnly = true;
        await Promise.resolve();

        // Assert readonly state reaches both endpoints
        assert.equal(min.readOnly, true);
        assert.equal(max.readOnly, true);
        assert.equal(instance.getFormData(element).get("amount"), ">=0");

        value.readOnly = false;
        await Promise.resolve();
        instance.destroy();
        edit(min, "17");

        // Assert the stored value survives reset or listener cleanup
        assert.equal(value.value, ">=0");

    });

});

/** Tests | Dependent remote select URLs
 ******************************************************
 */

describe("Dependent remote select URLs", () => {

    it("resolves path values, encodes segments and preserves query placeholders", async() => {

        // Prepare the test fixture
        const {default:SelectType} = await import("../../../../src/Front/Library/Utility/Form/Select");
        const select = new SelectType();
        const {element, instance} = create('<select name="type" data-type="select"><option>Shot</option><option>Asset</option><option>Sequence</option><option value="A/B ?#">Encoded</option><option value="">Empty</option></select><input name="project" value="42">');
        await instance.ready;
        const parent = element.querySelector<HTMLSelectElement>("select")!;
        const helpers = {processQueryParams: (instance as any)._processQueryParams};
        for(const value of ["Shot", "Asset", "Sequence", "A/B ?#"]){

            parent.value = value;

            // Assert path interpolation and query placeholder handling
            assert.equal((select as any)._resolveRemoteUrl("/api/v2/{{type}}/filter?project={{project}}", element, helpers), `/api/v2/${encodeURIComponent(value)}/filter?project={{project}}`);

        }

        parent.value = "";

        // Assert path interpolation and query placeholder handling
        assert.equal((select as any)._resolveRemoteUrl("/api/v2/{{type}}/filter", element, helpers), null);
        assert.equal((select as any)._resolveRemoteUrl("/api/v2/{{missing}}/filter", element, helpers), null);
        assert.equal((select as any)._resolveRemoteUrl("/api/v2/Task/filter?project={{project}}", element, helpers), "/api/v2/Task/filter?project={{project}}");
        assert.deepEqual(helpers.processQueryParams({"filters[project_id]": "{{project}}"}, element), {"filters[project_id]": "42"});

    });

    it("reloads remote choices after parent changes and skips empty dependencies", async() => {

        // Prepare the test fixture
        const originalFetch = globalThis.fetch;
        const requests:string[] = [];
        globalThis.fetch = async(request:any) => {

            requests.push(request.url);
            const type = new URL(request.url).pathname.split("/")[3];
            return new Response(JSON.stringify({results: [{id: type + "1", name: type + " choice"}]}), {headers: {"Content-Type": "application/json"}});

        };

        try{

            const {element, instance} = create('<select name="type" data-type="select"><option value="">Choose</option><option>Shot</option><option>Asset</option><option>Sequence</option></select><select name="entity" data-type="select" data-depends="type" data-select-remote=\'{"url":"/api/v2/{{type}}/filter?project={{project}}","value":"id","label":"name","search":["name"]}\'></select>', {adapter: "kmaterialize"});
            await instance.ready;
            element.setAttribute("partial", "form");
            element.insertAdjacentHTML("beforeend", '<input name="project" value="42">');
            const parent = element.querySelector<HTMLSelectElement>("[name=type]")!;
            const child = element.querySelector<HTMLSelectElement>("[name=entity]")!;
            const tick = () => new Promise(resolve => setTimeout(resolve, 25));

            // Assert an empty dependency disables the child without another request
            assert.equal(child.disabled, true);
            assert.equal(requests.length, 0);

            for(const value of ["Shot", "Asset", "Sequence"]){

                (parent as any).tomselect.setValue(value);
                await tick();

                // Assert the child reloads from the resolved URL
                assert.equal(child.disabled, false);
                assert.equal(new URL(requests.at(-1)!).pathname, `/api/v2/${value}/filter`);
                assert.equal(new URL(requests.at(-1)!).searchParams.get("project"), "42");

                const widget = (child as any).tomselect;

                // Assert the reloaded choices replace the previous selection
                assert.ok(widget.options[value + "1"]);
                assert.equal(Object.keys(widget.options).filter(key => key !== "").length, 1);
                assert.equal(widget.getValue(), "");

                widget.setValue(value + "1");

            }

            const count = requests.length;
            (parent as any).tomselect.clear();
            await tick();

            // Assert an empty dependency disables the child without another request
            assert.equal(child.disabled, true);
            assert.equal((child as any).tomselect.getValue(), "");
            assert.equal(requests.length, count);

        }finally{

            // Restore the original request implementation
            globalThis.fetch = originalFetch;

        }

    });

    it("settles the preloader after successful, empty and failed requests", async() => {

        // Prepare the test fixture
        const originalFetch = globalThis.fetch;
        try{

            for(const outcome of ["success", "empty", "error"]){

                let complete!:(value:Response) => void;
                let fail!:(reason:Error) => void;
                globalThis.fetch = () => new Promise<Response>((resolve, reject) => {

                    complete = resolve;
                    fail = reject;

                });
                const {element, instance} = create(`<div class="input-field"><select id="progress_entity" name="entity" data-type="select" data-select-remote='{"url":"/api/v2/Shot/filter","value":"id","label":"name"}'></select><label for="progress_entity">Entity</label><div class="progress" data-select-id="progress_entity"></div></div>`, {adapter: "kmaterialize"});
                await instance.ready;
                const progress = element.querySelector(".progress")!;

                // Assert the preloader is visible while the request is pending
                assert.equal(progress.hasAttribute("disabled"), false);

                if(outcome === "error")
                    fail(new Error("Test request failure"));
                else
                    complete(new Response(JSON.stringify({results: outcome === "empty" ? [] : [{id: "1", name: "Shot"}]}), {headers: {"Content-Type": "application/json"}}));
                await new Promise(resolve => setTimeout(resolve, 25));

                // Assert the completed request disables its preloader
                assert.equal(progress.hasAttribute("disabled"), true, outcome);
                assert.ok(progress.matches(".ts-wrapper ~ .progress[data-select-id][disabled]"));

            }

        }finally{

            // Restore the original request implementation
            globalThis.fetch = originalFetch;

        }

    });

    it("ignores late results from the previous parent selection", async() => {

        // Prepare the test fixture
        const originalFetch = globalThis.fetch;
        const pending = new Map<string, (value:Response) => void>();
        globalThis.fetch = (request:any) => new Promise<Response>(resolve => {

            pending.set(new URL(request.url).pathname.split("/")[3], resolve);

        });
        try{

            const {element, instance} = create('<select name="type" data-type="select"><option>Shot</option><option>Asset</option></select><select name="entity" data-type="select" data-depends="type" data-select-remote=\'{"url":"/api/v2/{{type}}/filter","value":"id","label":"name"}\'></select>', {adapter: "kmaterialize"});
            await instance.ready;
            const parent = element.querySelector<HTMLSelectElement>("[name=type]")!;
            const child = element.querySelector<HTMLSelectElement>("[name=entity]")!;

            // Assert the initial request remains pending
            assert.ok(pending.has("Shot"));

            (parent as any).tomselect.setValue("Asset");
            const response = (id:string) => new Response(JSON.stringify({results: [{id, name: id}]}), {headers: {"Content-Type": "application/json"}});
            pending.get("Asset")!(response("Asset1"));
            await new Promise(resolve => setTimeout(resolve, 10));
            pending.get("Shot")!(response("Shot1"));
            await new Promise(resolve => setTimeout(resolve, 10));

            // Assert late results cannot replace the current choices
            assert.ok((child as any).tomselect.options.Asset1);
            assert.equal((child as any).tomselect.options.Shot1, undefined);

        }finally{

            // Restore the original request implementation
            globalThis.fetch = originalFetch;

        }

    });

});

/** Tests | Locked remote choices
 ******************************************************
 */

// Exercise backend labels for locked and temporarily loading controls
describe("Locked remote choices", () => {

    // Verify a locked default still loads its backend label
    it("loads disabled person and project defaults without unlocking them", async() => {

        // Save the backend transport
        const originalFetch = globalThis.fetch;

        // Track lookup requests
        const requests:string[] = [];

        // Supply synthetic backend choices
        globalThis.fetch = async(request:any) => {

            // Prepare the lookup result
            let results = [{id: "1", name: "Test Person"}];

            // Record the lookup URL
            requests.push(request.url);

            // Select project choices
            if(request.url.includes("/Project/"))

                // Set project results
                results = [{id: "7", name: "Test Project"}];

            // Return the backend response
            return new Response(JSON.stringify({results}), {headers: {"Content-Type": "application/json"}});

        };

        // Restore transport after checking the form
        try{

            // Render the same locked defaults used by timelog creation
            const {element, instance} = create(`<select name="user_id" data-type="select" disabled default="1" data-select-remote='{"url":"/api/v2/User/all","value":"id","label":"name"}'></select><select name="project_id" data-type="select" disabled default="7" data-depends="user_id" data-select-remote='{"url":"/api/v2/Project/filter?filters[user_id]={{user_id}}","value":"id","label":"name"}'></select>`);

            // Match the application form marker used by query interpolation
            element.setAttribute("partial", "form");

            // Wait for widget initialization
            await instance.ready;

            // Settle remote loading callbacks
            await new Promise(resolve => setTimeout(resolve, 50));

            // Read the person field
            const person = element.querySelector<HTMLSelectElement>("[name=user_id]")!;

            // Read the project field
            const project = element.querySelector<HTMLSelectElement>("[name=project_id]")!;

            // Verify the locked person has a selected backend value
            assert.equal((person as any).tomselect.getValue(), "1");

            // Verify the person label is visible
            assert.match((person as any).tomselect.control.textContent, /Test Person/);

            // Verify the selected project is populated
            assert.equal((project as any).tomselect.getValue(), "7");

            // Verify the project label is visible
            assert.match((project as any).tomselect.control.textContent, /Test Project/);

            // Verify the person remains locked
            assert.equal(person.disabled, true);

            // Verify the project remains locked
            assert.equal(project.disabled, true);

            // Verify dependent lookups use the populated parent value
            assert.ok(requests.some(url => new URL(url).searchParams.get("filters[user_id]") === "1"), JSON.stringify(requests));

        }finally{

            // Restore the backend transport
            globalThis.fetch = originalFetch;

        }

    });

    // Verify loading locks do not prevent edit-record hydration
    it("hydrates edit fields from the backend while initially disabled", async() => {

        // Save the backend transport
        const originalFetch = globalThis.fetch;

        // Preserve the Node request constructor
        const OriginalRequest = globalThis.Request;

        // Resolve relative requests as a browser does
        globalThis.Request = class extends OriginalRequest {

            /** Resolve app-relative API URLs. */
            constructor(input:RequestInfo|URL, options?:RequestInit){

                // Construct an absolute request
                super(typeof input === "string" ? new URL(input, window.location.href).href : input, options);

            }

        };

        // Supply choices and an existing timelog
        globalThis.fetch = async(request:any) => {

            // Prepare person choices
            let results:Record<string,unknown>[] = [{id: "1", name: "Test Person"}];

            // Select project choices
            if(request.url.includes("/Project/"))

                // Set project results
                results = [{id: "7", name: "Test Project"}];

            // Select the saved timelog
            if(request.url.includes("/Timelog/"))

                // Set saved form values
                results = [{id: 42, user_id: "1", project_id: "7"}];

            // Return the backend response
            return new Response(JSON.stringify({results}), {headers: {"Content-Type": "application/json"}});

        };

        // Restore transport after checking the form
        try{

            // Create the edit form
            const element = document.createElement("form");

            // Match the application form marker used by query interpolation
            element.setAttribute("partial", "form");

            // Select the model
            element.setAttribute("entity", "Timelog");

            // Select the saved record
            element.setAttribute("onready", "id/42");

            // Render locked and loading fields as the edit template does
            element.innerHTML = `<select name="user_id" data-type="select" disabled data-select-remote='{"url":"/api/v2/User/all","value":"id","label":"name"}'></select><select name="project_id" data-type="select" disabled="loading" data-depends="user_id" data-select-remote='{"url":"/api/v2/Project/filter?filters[user_id]={{user_id}}","value":"id","label":"name"}'></select>`;

            // Attach the form before initialization
            document.body.append(element);

            // Initialize the real form utility
            const instance = new Form(element);

            // Track lifecycle cleanup
            forms.push(instance);

            // Wait for initialization
            await instance.ready;

            // Settle record hydration and dependent lookups
            await new Promise(resolve => setTimeout(resolve, 100));

            // Read the person field
            const person = element.querySelector<HTMLSelectElement>("[name=user_id]")!;

            // Read the project field
            const project = element.querySelector<HTMLSelectElement>("[name=project_id]")!;

            // Verify the person value and label
            assert.equal((person as any).tomselect.getValue(), "1");

            // Verify the person label is visible
            assert.match((person as any).tomselect.control.textContent, /Test Person/);

            // Verify the project value and label
            assert.equal((project as any).tomselect.getValue(), "7");

            // Verify the project label is visible
            assert.match((project as any).tomselect.control.textContent, /Test Project/);

            // Verify the authored person lock survives hydration
            assert.equal(person.disabled, true);

        }finally{

            // Restore the backend transport
            globalThis.fetch = originalFetch;

            // Restore the Node request constructor
            globalThis.Request = OriginalRequest;

        }

    });

});

/** Tests | Timelog default response ordering
 ******************************************************
 */

// Keep task defaults when the three backend lookups finish in any order
describe("Timelog default response ordering", () => {

    // Exercise all response orders without relying on random network timing
    for(const order of [["User", "Project", "Task"], ["User", "Task", "Project"], ["Project", "User", "Task"], ["Project", "Task", "User"], ["Task", "User", "Project"], ["Task", "Project", "User"]]){

        // Verify one controlled response order
        it(`preserves locked defaults for ${order.join(" then ")}`, async() => {

            // Preserve the backend transport
            const originalFetch = globalThis.fetch;

            // Hold the three responses until the requested order is released
            const pending = new Map<string, (response:Response) => void>();

            // Intercept only synthetic lookup requests
            globalThis.fetch = (request:any) => new Promise<Response>(resolve => {

                // Identify the lookup entity
                const entity = new URL(request.url).pathname.split("/")[3];

                // Save its response callback
                pending.set(entity, resolve);

            });

            // Track the fixture for cleanup on assertion failures
            let form:FormType|undefined;

            // Restore transport and remove the form after every response order
            try{

                // Reproduce the locked values supplied by a task's add-timelog button
                const {element, instance} = create(`<select name="user_id" data-type="select" disabled default="1" data-select-remote='{"url":"/api/v2/User/all","value":"id","label":"name"}'></select><select name="project_id" data-type="select" disabled default="7" data-depends="user_id" data-select-remote='{"url":"/api/v2/Project/filter?user={{user_id}}","value":"id","label":"name"}'></select><select name="task_id" data-type="select" disabled default="9" data-depends="project_id,user_id" data-select-remote='{"url":"/api/v2/Task/filter?user={{user_id}}&project={{project_id}}","value":"id","label":"name"}'></select>`);

                // Match the application's query interpolation marker
                element.setAttribute("partial", "form");

                // Keep the initialized form available for cleanup
                form = instance;

                // Wait until widgets have started their lookups
                await instance.ready;

                // Define synthetic backend records
                const records:Record<string, {id:string, name:string}> = {User: {id: "1", name: "Test Person"}, Project: {id: "7", name: "Test Project"}, Task: {id: "9", name: "Test Task"}};

                // Resolve each response in the chosen order
                for(const entity of order){

                    // Verify the initial lookup was issued
                    assert.ok(pending.has(entity), `Missing ${entity} request`);

                    // Deliver its backend record
                    pending.get(entity)!(new Response(JSON.stringify({results: [records[entity]]}), {headers: {"Content-Type": "application/json"}}));

                    // Let the dependent change handlers finish
                    await new Promise(resolve => setTimeout(resolve, 10));

                }

                // Check every locked value survived the dependency notifications
                for(const [name, value] of [["user_id", "1"], ["project_id", "7"], ["task_id", "9"]]){

                    // Find the current select widget
                    const field = element.querySelector<HTMLSelectElement>(`[name=${name}]`)!;

                    // Verify the selected backend value
                    assert.equal((field as any).tomselect.getValue(), value, name);

                    // Verify the button-supplied value remains locked
                    assert.equal(field.disabled, true, name);

                }

                // Verify the task label is visible rather than only its identifier
                assert.match((element.querySelector("[name=task_id]") as any).tomselect.control.textContent, /Test Task/);

            }finally{

                // Destroy listeners and widgets before the next case
                form?.destroy();

                // Restore the backend transport
                globalThis.fetch = originalFetch;

            }

        });

    }

});


// Preserve the saved date when an edit form changes only the duration
describe("Timelog date restoration", () => {

    // Exercise both native inputs and initialized legacy date pickers
    for(const attributes of ['type="date"', 'type="text" data-type="date" data-date-picker="airdatepicker"']){

        // Verify serialization uses the loaded record after a widget changes the live value
        it(`keeps the saved date during a duration-only edit (${attributes})`, async() => {

            // Start with the date default rendered by the timelog form
            const {element, instance} = create(`<input name="date_target" ${attributes} value="2026-10-28"><input name="duration" type="number" value="8">`);

            // Initialize the real form handlers and date picker
            await instance.ready;

            // Find the date input populated by the edit request
            const date = element.querySelector<HTMLInputElement>("[name=date_target]")!;

            // Reproduce a live value already written by a widget or user
            date.value = "2026-10-28";

            // Load a timelog belonging to a different day
            instance.setValue({date_target: "2026-10-15T00:00:00", duration: 8});

            // Change only the logged time
            element.querySelector<HTMLInputElement>("[name=duration]")!.value = "3";

            // Serialize through the same form path used for saving
            const data = instance.getFormData(element);

            // Keep the entry on its original day
            assert.equal(data.get("date_target"), "2026-10-15");

            // Apply the requested duration change
            assert.equal(data.get("duration"), "3");

            // Keep the reset value aligned with the loaded record
            assert.equal(date.defaultValue, "2026-10-15");

        });

    }

});

/** Tests | Number increments
 ******************************************************
 */

// Verify authored steps without changing existing integer and decimal defaults
describe("Form adapter number increments", () => {

    // Cover explicit steps, missing attributes and invalid authored values
    for(const [attributes, initial, expected] of [
        ['step="50" min="50"', "600", "650"],
        ['', "600", "601"],
        ['data-number-scale="2"', "0.2", "0.21"],
        ['step="-50"', "600", "601"],
    ]){

        // Exercise the initialized number widget instead of comparing its configuration
        it(`increments ${initial} to ${expected} with ${attributes || "default settings"}`, async() => {

            // Mount the native field through the public form adapter
            const {element, instance} = create(`<input name="size" type="text" data-type="number" data-number-controls ${attributes} value="${initial}">`, {adapter: "kmaterialize"});

            // Wait for the mask and number controls to initialize
            await instance.ready;

            // Locate the enhanced field
            const input = element.querySelector<HTMLInputElement>("input")!;

            // Increase the value through the actual widget
            (input as any).M_NumberInput.increment();

            // Require the intended increment to reach the field's value
            assert.equal(input.value, expected);

            // Restore the original value through the matching decrement
            (input as any).M_NumberInput.decrement();

            // Require symmetric steps without floating-point display errors
            assert.equal(input.value, initial);

        });

    }

});

// Exercise individual handlers after installing the browser environment
describe("Field values and filters", () => {

    // Keep literal query parameters intact for local controls
    const helpers = {processQueryParams: (query:Record<string, string>) => query};

    // Exercise date range restoration, filtering and ordinary form submission
    it("round-trips bounded date ranges and rejects incomplete filters", async() => {

        // Import the date widget after installing the browser environment
        const DateType = (await import("../../../../src/Front/Library/Utility/Form/Date")).default;

        // Isolate this calendar from other editors
        const form = document.createElement("form");

        // Use the range syntax produced by the server
        form.innerHTML = '<input name="period[]" multiple data-date-picker="airdatepicker" data-date-lang="fr-FR" min="2026-01-01" max="2026-12-31" value="2026-05-01 - 2026-05-08">';

        // Locate the date input
        const input = form.querySelector("input")!;

        // Create the handler
        const field = new DateType();

        // Initialize both dates silently
        await field.init(input, form, helpers);

        // Submit a complete range as a single interval
        assert.deepEqual(field.getMultiple(input), [["period", "[2026-05-01:2026-05-08]"]]);

        // Read a complete filter
        assert.deepEqual(field.filterGetMultiple(input, form), [["period", "[2026-05-01:2026-05-08]"]]);

        // Simulate selecting just the start of the range
        input.value = "2026-06-02";

        // Keep the single value available for ordinary submission
        assert.deepEqual(field.getMultiple(input), [["period[]", "2026-06-02"]]);

        // Wait for the second date before applying a filter
        assert.equal(field.filterGetMultiple(input, form), null);

        // Restore a saved range
        field.filterSet(input, "[2026-06-02:2026-06-10]", "19", form);

        // Format the display value
        assert.equal(input.value, "2026-06-02 - 2026-06-10");

        // Carry the shared record identifier onto the form
        assert.equal(form.getAttribute("value_id"), "19");

        // Switch to a single native control
        form.innerHTML = '<input name="start" type="date" value="2026-06-02">';

        // Check that the ordinary field keeps its original name and value
        assert.deepEqual(field.filterGetMultiple(form.querySelector("input")!, form), [["start", "2026-06-02"]]);

    });

    // Round-trips both checkbox states as explicit boolean strings
    it("round-trips both checkbox states as explicit boolean strings", async() => {

        // Import the browser field implementation
        const Checkbox = (await import("../../../../src/Front/Library/Utility/Form/Checkbox")).default;

        // Create the controller
        const field = new Checkbox();

        // Provide a comparison operator
        const form = document.createElement("form");

        // Match a boolean filter rendered by the server
        form.innerHTML = '<select data-operator-name="active"><option value="!=">Different</option></select><input name="active" type="checkbox">';

        // Locate the checkbox
        const input = form.querySelector("input")!;

        // Initialize the native control
        await field.init(input, form, helpers);

        // Check both states
        for(const active of [true, false]){

            // Apply the persisted string
            field.filterSet(input, String(active), null, form);

            // Restore the checked state
            assert.equal(input.checked, active);

            // Submit the exact state even when unchecked
            assert.deepEqual(field.getMultiple(input), [["active", String(active)]]);

            // Apply the operator on single selection
            assert.deepEqual(field.filterGet(input, form), ["active", "!=" + active]);

            // Apply the same operator on multiple selection
            assert.deepEqual(field.filterGetMultiple(input, form), [["active", "!=" + active]]);

        }

    });

    // Test the same submission and filter methods used by dynamic forms
    it("preserves values, identifiers and comparison operators on scalar controls", async() => {

        // Import browser modules after DOM setup
        const Email = (await import("../../../../src/Front/Library/Utility/Form/Email")).default;

        // Include hidden IDs alongside visible fields
        const Hidden = (await import("../../../../src/Front/Library/Utility/Form/Hidden")).default;

        // Check the plain password field independently of its toggle
        const Password = (await import("../../../../src/Front/Library/Utility/Form/Password")).default;

        // Preserve the serialized hexadecimal color
        const Color = (await import("../../../../src/Front/Library/Utility/Form/Color")).default;

        // Cover ordinary numbers without range widgets
        const Numeric = (await import("../../../../src/Front/Library/Utility/Form/Number")).default;

        // Exercise the scalar implementations with the same operator
        for(const [type, field, value] of [
            ["email", new Email(), "demo@example.test"],
            ["hidden", new Hidden(), "42"],
            ["password", new Password(), "example"],
            ["color", new Color(), "#112233"],
            ["number", new Numeric(), "12"],
        ] as const){

            // Keep each control in its own form
            const form = document.createElement("form");

            // Supply a comparison selector for the field
            form.innerHTML = '<select data-operator-name="field"><option value="!=">Different</option></select><input name="field">';

            // Locate the target control
            const input = form.querySelector("input")!;

            // Match the declared type
            input.type = type;

            // Initialize the control without a widget adapter
            await field.init(input, form, helpers);

            // Bind a literal identifier
            field.set(input, value, "first", form);

            // Read the identifier independently of the submitted value
            assert.equal(input.getAttribute("value_id"), "first");

            // Accept IDs keyed by field name
            field.filterSet(input, value, {field: "second"}, form);

            // Confirm the keyed value replaced the old ID
            assert.equal(input.getAttribute("value_id"), "second");

            // Support identifiers from serialized database records
            field.set(input, value, {$oid: "third"}, form);

            // Resolve the serialized identifier
            assert.equal(input.getAttribute("value_id"), "third");

            // Read a single form entry
            assert.deepEqual(field.get(input), ["field", value]);

            // Preserve the entry when submitting multiple fields
            assert.deepEqual(field.getMultiple(input), [["field", value]]);

            // Apply the selected operator only during filter serialization
            assert.deepEqual(field.filterGet(input, form), ["field", "!=" + value]);

            // Preserve the same condition for repeated controls
            assert.deepEqual(field.filterGetMultiple(input, form), [["field", "!=" + value]]);

        }

    });

    // A visibility toggle must keep the original input value
    it("toggles the legacy password control without changing the submitted text", async() => {

        // Load the handler on demand
        const Password = (await import("../../../../src/Front/Library/Utility/Form/Password")).default;

        // Recreate the legacy input suffix
        const form = document.createElement("form");

        // Start in hidden mode
        form.innerHTML = '<input name="pass" type="password" data-password-visible="0"><div class="suffix"><i></i></div>';

        // Locate the field
        const input = form.querySelector("input")!;

        // Locate the reveal control
        const toggle = form.querySelector("div")!;

        // Initialize its event handler
        const field = new Password();

        // Attach the click listener
        await field.init(input, form, helpers);

        // Set the value through the field interface
        field.set(input, "demo", null, form);

        // Reveal the input
        toggle.click();

        // Verify the visible type
        assert.equal(input.type, "text");

        // Verify the action offered by the icon
        assert.equal(toggle.textContent, "visibility_off");

        // Hide the value again
        toggle.click();

        // Restore the original mode
        assert.equal(input.type, "password");

        // Keep the submitted value intact
        assert.deepEqual(field.getMultiple(input), [["pass", "demo"]]);

    });

    // Read a radio group from either member and keep form scopes independent
    it("tracks the selected radio and an empty group", async() => {

        // Load the production handler
        const Radio = (await import("../../../../src/Front/Library/Utility/Form/Radio")).default;

        // Create two alternatives with the same field name
        const form = document.createElement("form");

        // Leave the initial selection empty
        form.innerHTML = '<input type="radio" name="mode" value="cards"><input type="radio" name="mode" value="list">';

        // Read both controls
        const [cards, list] = Array.from(form.querySelectorAll("input"));

        // Initialize a regular radio group
        const radio = new Radio();

        // Leave filter widgets disabled for native radios
        await radio.init(cards, form, helpers);

        // An empty group still retains its name
        assert.deepEqual(radio.get(cards), ["mode", ""]);

        // Choose the second option
        list.checked = true;

        // Read the current value through the first member
        assert.deepEqual(radio.getMultiple(cards), [["mode", "list"]]);

        // Switch back to the first option
        cards.checked = true;

        // Confirm that both read methods observe the new selection
        assert.deepEqual(radio.get(list), ["mode", "cards"]);

    });

    /**
     * Mount Radio
     *
     * Share the widget lifecycle while keeping requests and saved values isolated.
     *
     * @param context Current test
     * @param name Submitted field name
     * @returns Form, select element and radio handler
     */
    const mountRadio = async(context:TestContext, name:string) => {

        // Import browser code after JSDOM setup
        const Radio = (await import("../../../../src/Front/Library/Utility/Form/Radio")).default;

        // Create the owner form
        const form = document.createElement("form");

        // Link the dropdown with its activity indicator
        form.innerHTML = '<select id="choice"></select><div class="progress" data-select-id="choice"></div>';

        // Mount the control for the widget lifecycle
        document.body.append(form);

        // Access the field and the widget installed by init
        const input = form.querySelector("select") as HTMLSelectElement & {tomselect:TomSelect};

        // Set the submitted key
        input.name = name;

        // Configure a simple lookup by default
        input.dataset.selectRemote = JSON.stringify({url: "/projects", label: "name", value: "id", search: ["name"]});

        // Release the widget and its owner together
        context.after(() => {

            // Remove document listeners
            input.tomselect?.destroy();

            // Remove the test form
            form.remove();

        });

        // Prepare the result
        const result = {form, input, radio: new Radio({filter: true})};

        // Return the result
        return result;

    };

    // Keep remote values, rendered text and stored identifiers in sync
    it("resolves remote radio filters and restores disabled selections", async(context) => {

        // Mount the filter and set a default before loading choices
        const {radio, input, form} = await mountRadio(context, "team");

        // Select the first team on load
        input.setAttribute("default", "1");

        // Use a nested API collection and nested display field
        input.dataset.selectRemote = JSON.stringify({
            url: "/teams?active=true",
            dataKey: "teams",
            label: "{{profile.name}}",
            value: "id",
            search: ["profile.name"],
        });

        // Return a literal angle bracket in one label to check text rendering
        const send = context.mock.method(globalThis, "fetch", async() => Response.json({
            results: {teams: [{id: "1", profile: {name: "A < B"}}, {id: "2", profile: {name: "Reports"}}]},
        }));

        // Wait for the initial API lookup and default restoration
        await radio.init(input, form, helpers);

        // Preserve the existing query parameters on the request
        assert.equal(new URL((send.mock.calls[0].arguments[0] as Request).url).searchParams.get("active"), "true");

        // Initialize from the default once choices are available
        assert.deepEqual(radio.get(input), ["team", ["1"]]);

        // Escape the label while keeping its visible content
        assert.equal(form.querySelector(".ts-control .item")?.textContent, "A < B");

        // Mark this as a dependent, non-editable selection
        input.dataset.depends = "project";

        // Keep the user from editing during the programmatic update
        input.disabled = true;

        // Restore a saved selection
        radio.set(input, "2", "record", form);

        // Check the serialized filter value
        assert.deepEqual(radio.filterGetMultiple(input, form), [["team", ["2"]]]);

        // Restore the caller's disabled state
        assert.equal(input.disabled, true);

        // Persist the choice for later dependency reloads
        assert.deepEqual(JSON.parse(input.dataset.dependsValue!), {value: "2", valuesID: "record"});

        // Mark the initial load as complete
        assert.ok(form.querySelector(".progress")?.hasAttribute("disabled"));

    });

    // Keep search available after an unavailable endpoint
    it("retries a failed radio preload through the search handler", async(context) => {

        // Prepare a remote project lookup
        const {radio, input, form} = await mountRadio(context, "project");

        // Supply a successful response for the retry
        const send = context.mock.method(globalThis, "fetch", async() => Response.json({results: [{id: "3", name: "Studio"}]}));

        // Reject the preload without contacting a server
        send.mock.mockImplementationOnce(async() => Promise.reject(new TypeError("Offline")));

        // Wait for the failed attempt to finish
        await radio.init(input, form, helpers);

        // Stop the activity indicator on failure
        assert.ok(form.querySelector(".progress")?.hasAttribute("disabled"));

        // Leave the dropdown empty until the next search
        assert.equal(input.value, "");

        // Exercise the configured search callback without the widget's debounce timer
        const results = await new Promise(resolve => input.tomselect.settings.load!.call(input.tomselect, "Studio", resolve));

        // Return the newly available option
        assert.deepEqual(results, [{id: "3", name: "Studio"}]);

        // Avoid automatic retry loops
        assert.equal(send.mock.callCount(), 2);

    });

    // Distinguish invalid stored data from a temporary network outage
    it("rejects malformed saved radio values after a successful preload", async(context) => {

        // Prepare a remote project lookup
        const {radio, input, form} = await mountRadio(context, "project");

        // Simulate a truncated saved selection
        input.dataset.selectValueToSet = "{";

        // Resolve the request normally
        context.mock.method(globalThis, "fetch", async() => Response.json({results: []}));

        // Require the caller to receive the parsing error
        await assert.rejects(radio.init(input, form, helpers), SyntaxError);

    });

    // Mount the enhanced input in an attached form
    it("preserves file limits, multiple uploads and restored items in FilePond", {timeout: 15000}, async(context) => {

        // Supply browser feature checks unavailable in jsdom
        const url = window.URL;

        // Preserve the native CSS object
        const css = window.CSS;

        // Provide the required capability flags without resolving any URLs
        Object.assign(window, {URL: class extends url { static createObjectURL = () => "blob:test"; }, CSS: {...css, supports: () => true}});

        // Create the attachment form
        const form = document.createElement("form");

        // Install the upload control
        form.innerHTML = '<input type="file" id="report_photos" name="photos" class="filepond" data-file-locale="fr-fr" multiple data-max-files="3" accept="image/png,application/json">';

        // Attach the fixture before mounting
        document.body.append(form);

        // Locate the original input
        const input = form.querySelector("input")!;

        // Release the widget and restore browser APIs even on failure
        context.after(() => {

            // Disconnect browser listeners
            input.pondInstance?.destroy();

            // Remove the test form
            form.remove();

            // Restore the feature checks
            Object.assign(window, {URL: url, CSS: css});

        });

        // Load the field within the browser environment
        const FileType = (await import("../../../../src/Front/Library/Utility/Form/File")).default;

        // Build the field
        const field = new FileType();

        // Wait for the upload widget to render its replacement control
        const ready = new Promise<void>(resolve => form.addEventListener("FilePond:init", () => resolve(), {once: true}));

        // Attach the enhanced upload control
        await field.init(input, form, helpers);

        // Wait for the widget's asynchronous initialization
        await ready;

        // Use the configured limit
        assert.equal(input.pondInstance?.maxFiles, 3);

        // Support reordering multiple attachments
        assert.equal(input.pondInstance?.allowReorder, true);

        // Locate the replacement browser control
        const browser = form.querySelector<HTMLInputElement>(".filepond--browser")!;

        // Preserve the submitted field name
        assert.deepEqual(field.get(browser), ["photos", ""]);

        // Avoid adding an empty file to the multiple selection
        assert.equal(field.getMultiple(browser), null);

        // Use the real widget API with two local uploads
        const first = new File(["first"], "first.png", {type: "image/png"});

        // Include another file with a different name
        const second = new File(["second"], "second.png", {type: "image/png"});

        // Wait until FilePond has wrapped both files
        await input.pondInstance!.addFiles([first, second]);

        // Reproduce FilePond removing the browser name after a selection
        browser.removeAttribute("name");

        // Return a file instead of the widget wrapper
        assert.deepEqual(field.filterGet(browser, form), ["photos", first]);

        // Read both selected files in order
        const files = field.filterGetMultiple(browser, form);

        // Submit each file under the same form field
        assert.deepEqual(files?.map(([name]) => name), ["photos", "photos"]);

        // Verify identity and order since files have no enumerable contents
        assert.equal(files?.[0][1], first);

        // Preserve the second selection
        assert.equal(files?.[1][1], second);

        // Clear the uploaded files before restoring saved data
        input.pondInstance!.removeFiles();

        // Restore a saved JSON document
        const saved = {
            source: "metadata.json",
            options: {type: "local" as const, file: {name: "metadata.json", type: "application/json"}},
        };

        // Observe the real widget completing the restore
        const restored = new Promise<void>(resolve => input.pondInstance!.on("addfile", (error, item) => {

            // Ignore notifications from the previous selection
            if(!error && item.filename === saved.source)

                // Continue once the document is ready
                resolve();

        }));

        // Restore through the filter entry point
        field.filterSet(browser, saved, null, form);

        // Wait for the widget to accept the document
        await restored;

        // Verify the name and MIME type of the restored placeholder
        const documentFile = field.getMultiple(browser)?.[0][1] as File;

        // Preserve the saved name
        assert.equal(documentFile.name, saved.source);

        // Preserve the supplied document type
        assert.equal(documentFile.type, "application/json");

        // Use an empty JSON object as the placeholder
        assert.equal(documentFile.size, 2);

        // Clear all selections before restoring a collection
        input.pondInstance!.removeFiles();

        // Count completed additions
        let count = 0;

        // Observe both restored items
        const loaded = new Promise<void>(resolve => input.pondInstance!.on("addfile", () => {

            // Wait for both files to become available
            if(++count === 2)

                // Continue once the list is complete
                resolve();

        }));

        // Restore a mixed list from saved metadata
        field.set(browser, [saved, {
            source: "restored.png",
            options: {type: "local", file: {name: "restored.png", type: "image/png"}},
        }], null, form);

        // Wait for the restored selection
        await loaded;

        // Retain order and distinct placeholder contents
        assert.deepEqual(field.getMultiple(browser)?.map(([, file]) => [file.name, file.size]), [
            ["metadata.json", 2],
            ["restored.png", 0],
        ]);

    });

    // Verify native file uploads without sending a request
    it("preserves file identity and order for single and multiple reads", async() => {

        // Load the file control inside the browser environment
        const FileType = (await import("../../../../src/Front/Library/Utility/Form/File")).default;

        // Create the owner form
        const form = document.createElement("form");

        // Use the browser file control without plugins
        form.innerHTML = '<input name="documents" type="file" multiple>';

        // Locate the input
        const input = form.querySelector("input")!;

        // Start a native file field
        const field = new FileType();

        // Initialize without a selection
        await field.init(input, form, helpers);

        // Skip empty fields in either mode
        assert.equal(field.get(input), null);

        // Skip empty repeated values as well
        assert.equal(field.filterGetMultiple(input, form), null);

        // Choose two distinct files with the same name
        const files = [new File(["first"], "notes.txt"), new File(["second"], "notes.txt")];

        // Simulate the read-only selection exposed by the browser
        Object.defineProperty(input, "files", {value: files});

        // Preserve the first file in single mode
        assert.equal(field.filterGet(input, form)?.[1], files[0]);

        // Read the repeated form entries
        const entries = field.filterGetMultiple(input, form)!;

        // Use the same name for each file
        assert.deepEqual(entries.map(entry => entry[0]), ["documents", "documents"]);

        // Preserve the original objects and selection order
        files.forEach((file, index) => assert.equal(entries[index][1], file));

    });

});

// Verify form behavior through the public API
describe("Form controls and lifecycle", () => {

    // Support IDs that would otherwise be interpreted as CSS selectors
    it("reads form data and validates required values by literal form ID", async() => {

        // Create the form with an empty required field
        const {element, instance} = create('<input name="user" required><div id="other-node"></div>');

        // Assign an ID containing punctuation
        element.id = "user.profile:1";

        // Wait for field initialization
        await instance.ready;

        // Find the owner directly by ID
        assert.equal(instance.getForm(element.id), element);

        // Ignore missing names
        assert.equal(instance.getForm(""), null);

        // Ignore elements of the wrong type
        assert.equal(instance.getForm("other-node"), null);

        // Report missing forms when asked for their data
        assert.throws(() => instance.getFormData("unknown"), /Form/);

        // Reject validation of missing forms
        assert.throws(() => instance.isValid("unknown"), /Form/);

        // Reject an empty required field
        assert.equal(instance.isValid(element.id), false);

        // Supply a value and capture a snapshot
        element.querySelector("input")!.value = "Jane";

        // Serialize the identified form
        const data = instance.getFormData(element.id);

        // Confirm that the value comes from the intended form
        assert.equal(data.get("user"), "Jane");

        // Validate the supplied snapshot
        assert.equal(instance.isValid(element.id, data), true);

    });

    // Keep author-defined restrictions when restoring the form
    it("unlocks only controls locked during submission and restores defaults", async() => {

        // Prepare both editable and permanently locked fields
        const {element, instance} = create(`
            <input name="title" value="Changed" default="Draft" value_id="4">
            <input name="author" readonly value="Owner">
            <input name="shared" type="checkbox" checked>
            <select name="category"><option>News</option></select>
            <button type="submit">Save</button>
            <button type="reset" disabled>Reset</button>
        `);

        // Wait for widget setup
        await instance.ready;

        // Resolve the editable title
        const title = element.querySelector("input")!;

        // Temporarily lock the form
        instance.lock();

        // Block edits and duplicate submissions
        assert.ok(title.readOnly);

        // Disable the category
        assert.ok(element.querySelector("select")!.disabled);

        // Prevent resubmission
        assert.ok(element.querySelector("button")!.disabled);

        // Complete the submission
        instance.unlock();

        // Restore the editable controls
        assert.equal(title.readOnly, false);

        // Re-enable the dropdown
        assert.equal(element.querySelector("select")!.disabled, false);

        // Re-enable the submit button
        assert.equal(element.querySelector("button")!.disabled, false);

        // Keep pre-existing restrictions
        assert.ok(element.querySelector("[name=author]")!.hasAttribute("readonly"));

        // Leave the reset action disabled
        assert.ok(element.querySelector("[type=reset]")!.hasAttribute("disabled"));

        // Restore the declared defaults
        instance.resetValue();

        // Restore the original title
        assert.equal(title.value, "Draft");

        // Remove the previous record identifier
        assert.equal(title.hasAttribute("value_id"), false);

        // Clear all defaults explicitly
        instance.resetValue(true);

        // Clear the checkbox state
        assert.equal(element.querySelector<HTMLInputElement>("[name=shared]")!.checked, false);

    });

    // Verify read-only checkbox protection and listener removal
    it("protects a fixed filter and releases click handlers on destroy", async(context) => {

        // Prepare a locked filter field
        const form = document.createElement("form");

        // Enable filter behavior
        form.dataset.formFilter = "";

        // Pair the checkbox with its operator
        form.innerHTML = '<div class="filter-field" data-filter-readonly><select class="filter-operator"><option>=</option></select><input name="active" type="checkbox"></div>';

        // Mount the filter
        document.body.append(form);

        // Release the form after the test
        context.after(() => form.remove());

        // Create an independent adapter
        const adapter = new Kmaterialize();

        // Access the checkbox
        const checkbox = form.querySelector("input")!;

        // Install the read-only behavior
        await adapter.initialize(checkbox, form);

        // Prevent operator changes
        assert.equal(form.querySelector("select")!.disabled, true);

        // Try editing the locked input
        checkbox.click();

        // Keep its initial state
        assert.equal(checkbox.checked, false);

        // Release the click guard
        adapter.destroy();

        // Click the original control again
        checkbox.click();

        // Confirm the browser can edit it again
        assert.equal(checkbox.checked, true);

    });

});

// Verify color selection, rendering and theming together
describe("Color controls", () => {

    // Verify the form bridge independently of the picker's canvas
    it("synchronizes picker defaults, saved colors and filter changes", async(context) => {

        // Load the legacy field
        const Color = (await import("../../../../src/Front/Library/Utility/Form/Color")).default;

        // Intercept the rendering boundary
        const Pickr = (await import("@simonwep/pickr")).default;

        // Capture writes to the picker
        const setColor = context.mock.fn();

        // Capture the save handler
        const on = context.mock.fn();

        // Provide only the widget methods used by the control
        const createPicker = context.mock.method(Pickr, "create", () => ({on, setColor}));

        // Configure the control with an empty value and a fallback
        const form = document.createElement("form");

        // Use the compact theme with fixed opacity
        form.innerHTML = '<input name="accent" value="" default="#123456" data-color-picker="pickr" data-color-theme="nano" data-color-opacity="false">';

        // Locate the underlying field
        const input = form.querySelector("input")!;

        // Create the color handler
        const field = new Color();

        // Bind the field to the simulated widget
        await field.init(input, form, {processQueryParams: query => query});

        // Inspect options passed to Pickr
        const settings = createPicker.mock.calls[0].arguments[0];

        // Restore the fallback
        assert.equal(settings.default, "#123456");

        // Honor the requested theme
        assert.equal(settings.theme, "nano");

        // Honor the opacity setting
        assert.equal(settings.lockOpacity, true);

        // Pass a filter change through the DOM change listener
        field.filterSet(input, "#112233", null, form);

        // Synchronize the picker
        assert.deepEqual(setColor.mock.calls[0].arguments, ["#112233"]);

        // Track the widget close action
        const hide = context.mock.fn();

        // Confirm the event type
        assert.equal(on.mock.calls[0].arguments[0], "save");

        // Commit a new picker value
        on.mock.calls[0].arguments[1]({toHEXA: () => "#abcdef"}, {hide});

        // Make the updated value available for submission
        assert.deepEqual(field.filterGetMultiple(input, form), [["accent", "#abcdef"]]);

        // Close the picker after saving
        assert.equal(hide.mock.callCount(), 1);

    });

    // Render user labels as text and observe native control state
    it("renders a color swatch and synchronizes a multiple select", async(context) => {

        // Supply browser color support when JSDOM lacks CSS.supports
        if(!globalThis.CSS?.supports){

            // Preserve the original capability descriptor
            const descriptor = Object.getOwnPropertyDescriptor(globalThis, "CSS");

            // Supply a minimal capability check for this fixture
            Object.defineProperty(globalThis, "CSS", {
                configurable: true,
                value: {...globalThis.CSS, supports: (property:string, value:string) => property === "color" && value === "#ff0000"},
            });

            // Restore the original environment
            context.after(() => {

                // Restore an existing CSS object
                if(descriptor)

                    // Reinstall the original property
                    Object.defineProperty(globalThis, "CSS", descriptor);
                else

                    // Remove the test capability
                    Reflect.deleteProperty(globalThis, "CSS");

            });

        }

        // Create the filter
        const form = document.createElement("form");

        // Include text that could be interpreted as markup
        form.innerHTML = '<select multiple name="color" data-filter-color><option selected value="red" data-color="#ff0000">&lt;b&gt;Red&lt;/b&gt;</option></select>';

        // Mount the control for widget initialization
        document.body.append(form);

        // Access the generated widget
        const input = form.querySelector("select") as HTMLSelectElement & {tomselect:TomSelect};

        // Prepare the adapter
        const adapter = new Kmaterialize();

        // Dispose of the widget after assertions
        context.after(() => {

            // Disconnect observers
            adapter.destroy();

            // Remove the original control
            form.remove();

        });

        // Use the real multiple select
        assert.equal(await adapter.initialize(input, form), true);

        // Keep the label literal
        assert.equal(input.tomselect.control.querySelector(".filter-color-choice span:last-of-type")?.textContent, "<b>Red</b>");

        // Verify the visible swatch
        assert.equal(input.tomselect.control.querySelector<HTMLElement>(".filter-color-swatch")?.style.backgroundColor, "rgb(255, 0, 0)");

        // Propagate native disabled state
        input.disabled = true;

        // Allow mutation observers to synchronize
        await Promise.resolve();

        // Disable the widget
        assert.ok(input.tomselect.isDisabled);

        // Enable the field again
        input.disabled = false;

        // Keep the field read-only
        input.setAttribute("readonly", "");

        // Flush the attribute mutations
        await Promise.resolve();

        // Lock editing while leaving the field enabled
        assert.ok(input.tomselect.isLocked);

        // Remove the remaining restriction
        input.removeAttribute("readonly");

        // Wait for the last mutation
        await Promise.resolve();

        // Restore editing
        assert.equal(input.tomselect.isLocked, false);

    });

    // Keep theme data and CSS variables consistent for individual controls
    it("applies a generated theme only to marked targets", async() => {

        // Load the theme utility after browser setup
        const Crazycolor = (await import("../../../../src/Front/Library/Crazycolor")).default;

        // Start without a source color
        const color = new Crazycolor("");

        // Avoid producing invalid JSON for missing themes
        assert.equal(color.getThemeAsJson(), "");

        // Generate a theme from a known color
        color.setNewTheme("#ff0000");

        // Verify the serialized source
        assert.equal(JSON.parse(color.getThemeAsJson()).source, 0xffff0000);

        // Prepare isolated targets
        const container = document.createElement("section");

        // Include a blank target to check scoping
        container.innerHTML = '<div data-crazy-color="#ff0000"></div><div data-crazy-color=""></div>';

        // Apply the generated theme directly
        assert.equal(color.applyTheme(container), true);

        // Apply themes to marked descendants
        Crazycolor.scanCrazyColor(container);

        // Inspect the generated CSS
        const primary = container.style.getPropertyValue("--md-sys-color-primary");

        // Require an actual color
        assert.match(primary, /^#[0-9a-f]{6}$/i);

        // Match the manually applied theme
        assert.equal(container.querySelector("div")!.style.getPropertyValue("--md-sys-color-primary"), primary);

        // Leave the empty target untouched
        assert.equal(container.lastElementChild!.hasAttribute("style"), false);

    });

});

// Check the browser events emitted by real widgets and forms
describe("Linked editors", () => {

    // Check native file path synchronization without a FilePond wrapper
    it("lists selected filenames and detaches the listener on cleanup", async() => {

        // Isolate the native file control
        const form = document.createElement("form");

        // Match the server-rendered file field
        form.innerHTML = '<div class="file-field"><input type="file" name="photos" multiple><input class="file-path" readonly></div>';

        // Locate the file picker
        const input = form.querySelector("input")!;

        // Locate its visible summary
        const summary = form.querySelector<HTMLInputElement>(".file-path")!;

        // Mount the adapter
        const adapter = new Kmaterialize();

        // Simulate selecting two files
        const files = [new File(["one"], "first.txt"), new File(["two"], "second.txt")];

        // Simulate the read-only browser selection
        Object.defineProperty(input, "files", {get: () => files});

        // Initialize the summary from the current values
        await adapter.initialize(input, form);

        // List the filenames in selection order
        assert.equal(summary.value, "first.txt, second.txt");

        // Repeat the full list in the tooltip
        assert.equal(summary.title, summary.value);

        // Remove the second selection
        files.pop();

        // Notify the adapter
        input.dispatchEvent(new Event("change"));

        // Refresh the visible list
        assert.equal(summary.value, "first.txt");

        // Release the field
        adapter.destroy();

        // Clear the selection after cleanup
        files.pop();

        // Notify detached listeners
        input.dispatchEvent(new Event("change"));

        // Leave the former summary untouched
        assert.equal(summary.value, "first.txt");

    });

    // Keep a locked date range closed even when its label is clicked
    it("guards calendar triggers while readonly and releases them on cleanup", async(context) => {

        // Create the date input with an adjacent label
        const form = document.createElement("form");

        // Configure a French date range
        form.innerHTML = '<div><input id="locked_period" name="days" data-date-picker="airdatepicker" data-date-lang="fr-FR" multiple readonly><label for="locked_period">Days</label></div>';

        // Provide the calendar with a mounted host
        document.body.append(form);

        // Locate the calendar field
        const input = form.querySelector("input")!;

        // Locate the trigger
        const label = form.querySelector("label")!;

        // Initialize the adapter
        const adapter = new Kmaterialize();

        // Clean up if a widget assertion fails
        context.after(() => {

            // Remove the adapter
            adapter.destroy();

            // Release the mounted form
            form.remove();

        });

        // Ensure the date control is handled
        assert.equal(await adapter.initialize(input, form), true);

        // Prevent interaction with the locked calendar
        assert.equal(label.dispatchEvent(new Event("click", {cancelable: true})), false);

        // Restore a value programmatically
        input.setAttribute("value", "2026-05-01 - 2026-05-03");

        // Allow the adapter to synchronize its widget
        await new Promise(resolve => setImmediate(resolve));

        // Unlock the editor
        input.readOnly = false;

        // Access the actual picker mounted by the adapter
        const {AirDatepickerField} = await import("kmaterialize");

        // Inspect the calendar for this specific field
        const picker = AirDatepickerField.getInstance(input).picker!;

        // A locked click should not open the calendar
        assert.equal(picker.visible, false);

        // Trigger the widget after unlocking
        label.click();

        // Allow asynchronous opening
        await new Promise(resolve => setImmediate(resolve));

        // Restore normal interaction
        assert.equal(picker.visible, true);

        // Disable the calendar through the other lock state
        input.disabled = true;

        // Allow the state observer to react to the disabled attribute
        await new Promise(resolve => setImmediate(resolve));

        // Close an already open calendar
        assert.equal(picker.visible, false);

        // Block focus on a disabled field
        assert.equal(input.dispatchEvent(new Event("focus", {cancelable: true})), false);

        // Disconnect the adapter
        adapter.destroy();

        // Release the trigger even while the control remains disabled
        assert.equal(label.dispatchEvent(new Event("click", {cancelable: true})), true);

    });

    // Keep the named field in sync with its visible editor
    it("synchronizes textarea changes, locking and cleanup", async(context) => {

        // Preserve the shared observer implementation
        const descriptor = Object.getOwnPropertyDescriptor(globalThis, "ResizeObserver")!;

        // Restore the observer after this fixture
        context.after(() => Object.defineProperty(globalThis, "ResizeObserver", descriptor));

        // Collect layout notifications for the editor
        let notify!:() => void;

        // Replace the layout API missing from jsdom
        const observe = context.mock.fn(function(callback:() => void){

            // Provide the native observer contract used by the adapter
            const result = {observe: context.mock.fn(), disconnect: context.mock.fn()};

            // Capture the observer for controlled resize events
            notify = callback;

            // Return the observer
            return result;

        });

        // Install the controlled observer
        Object.defineProperty(globalThis, "ResizeObserver", {configurable: true, value: observe});

        // Resolve the widget resizing helper
        const {Forms} = require("kmaterialize");

        // Track the actual resize calls
        const resize = context.mock.method(Forms, "textareaAutoResize");

        // Supply a plain editor and its submitted field
        const {element, instance} = create(
            '<input type="hidden" name="body" value="Draft" data-textarea-target="editor"><textarea id="editor"></textarea>',
            {adapter: "kmaterialize"}
        );

        // Wait for input bindings
        await instance.ready;

        // Read the two sides of the binding
        const input = element.querySelector("input")!;

        // Resolve the editor
        const editor = element.querySelector("textarea")!;

        // Show the saved value
        assert.equal(editor.value, "Draft");

        // Model a visible editor of a known width
        context.mock.method(editor, "getBoundingClientRect", () => ({width: 350}));

        // Measure the initial layout calls
        const initial = resize.mock.callCount();

        // Resize the editor
        notify();

        // Repeat the same measurement
        notify();

        // Skip redundant layout work
        assert.equal(resize.mock.callCount(), initial + 1);

        // Track the target of the forwarded change
        const targets:EventTarget[] = [];

        // Observe the event seen by consumers
        element.addEventListener("change", event => targets.push(event.target!));

        // Update the visible value
        editor.value = "Final";

        // Commit the edit
        editor.dispatchEvent(new Event("change", {bubbles: true}));

        // Forward exactly once through the submitted control
        assert.deepEqual(targets, [input]);

        // Read the submitted result
        assert.equal(instance.getFormData(element).get("body"), "Final");

        // Apply readonly state externally
        input.readOnly = true;

        // Wait for the mutation observer
        await Promise.resolve();

        // Mirror the lock
        assert.ok(editor.readOnly);

        // Provide the value used by a native reset
        input.setAttribute("default", "Initial");

        // Reset the hidden input and visible editor together
        element.reset();

        // Allow the post-reset callback to run
        await Promise.resolve();

        // Restore the authored default
        assert.equal(editor.value, "Initial");

        // Release all bindings
        instance.destroy();

        // Simulate a later edit
        editor.value = "Detached";

        // Dispatch the edit after cleanup
        editor.dispatchEvent(new Event("input", {bubbles: true}));

        // Keep the original result
        assert.equal(input.value, "Initial");

    });

    // Verify that tag creation and validation use the named field
    it("deduplicates tags and mirrors readonly and required state", async() => {

        // Build a required tag field with a duplicate
        const {element, instance} = create(
            '<select id="tags" class="tomselected no-autoinit" multiple data-select-tag><option selected>a</option><option selected>b</option></select>' +
            '<input type="hidden" name="tags" data-type="text" data-chips-target="tags" data-chips-required value=\'["a","a","b"]\' default=\'["a","b"]\'>',
            {adapter: "kmaterialize"}
        );

        // Wait for Tom Select
        await instance.ready;

        // Locate the submitted value
        const input = element.querySelector("input[name=tags]") as HTMLInputElement;

        // Obtain the public widget instance
        const select = (element.querySelector("select") as HTMLSelectElement & {tomselect: TomSelect}).tomselect;

        // Show each tag once
        assert.deepEqual(select.items, ["a", "b"]);

        // Clear all selections
        select.clear();

        // Synchronize the JSON value
        assert.equal(input.value, "[]");

        // Mark the empty control as invalid
        assert.equal(select.control_input.checkValidity(), false);

        // Restore a new tag from the backend
        input.value = '["draft"]';

        // Lock the saved selection
        input.readOnly = true;

        // Wait for both mutations
        await Promise.resolve();

        // Add missing choices and select the new value
        assert.deepEqual(select.items, ["draft"]);

        // Mirror readonly state
        assert.ok(select.isLocked);

        // Make the field editable
        input.readOnly = false;

        // Wait for the lock to be removed
        await Promise.resolve();

        // Permit new entries
        assert.equal(select.isLocked, false);

        // Clear the required warning
        assert.ok(select.control_input.checkValidity());

        // Mirror disabled state in the visible selector
        input.disabled = true;

        // Allow the observer to run
        await Promise.resolve();

        // Prevent changes while disabled
        assert.ok(select.isDisabled);

        // Re-enable editing
        input.disabled = false;

        // Synchronize the interactive control
        await Promise.resolve();

        // Reopen the selector
        assert.equal(select.isDisabled, false);

        // Reset to the saved tag list
        element.reset();

        // Wait for reset synchronization
        await Promise.resolve();

        // Restore the original order
        assert.deepEqual(select.items, ["a", "b"]);

    });

});

// Exercise the request boundary with a simulated HTTP service
describe("Form submission", () => {

    // Match relative request handling in the browser
    beforeEach((context) => {

        // Match the browser's resolution of relative API addresses
        const RequestClass = globalThis.Request;

        // Restore the original constructor after this submission
        context.after(() => {

            // Release the browser request implementation
            globalThis.Request = RequestClass;

        });

        // Preserve the request body and method while resolving the address
        globalThis.Request = class extends RequestClass {

            // Accept the same inputs as the browser
            constructor(input:RequestInfo|URL, init?:RequestInit){

                // Resolve relative URLs against the active document
                super(typeof input === "string" ? new URL(input, document.baseURI) : input, init);

            }

        };

    });

    // Restore both supported forms of initial record selection
    for(const [selection, path] of [["last/1", "last/1"], ["id/17", "17"]]){

        // Wait for the selected record to populate the editor
        it("loads the requested record with " + selection, async(context) => {

            // Provide a local response for the initial request
            const request = context.mock.method(globalThis, "fetch", async() => Response.json({
                results: [{_id: "17", title: "Current"}],
            }));

            // Set the source attributes before initialization resumes
            const {element, instance} = create('<input name="title"><button type="submit">Save</button>');

            // Choose the API entity
            element.setAttribute("entity", "report");

            // Select the startup query
            element.setAttribute("onready", selection);

            // Wait for form initialization
            await instance.ready;

            // Let the response populate the fields
            await new Promise(resolve => setImmediate(resolve));

            // Issue a single request
            assert.equal(request.mock.callCount(), 1);

            // Inspect the actual request
            const sent = request.mock.calls[0].arguments[0] as Request;

            // Request the selected resource
            assert.equal(new URL(sent.url).pathname, "/api/v2/report/" + path);

            // Populate the editor
            assert.equal(element.querySelector("input")!.value, "Current");

            // Retain an explicitly requested identifier for updates
            if(selection === "id/17")

                // Confirm the editor targets the selected resource
                assert.equal(element.getAttribute("value_id"), "17");

            // Enable the editor after loading
            assert.equal(element.querySelector("button")!.disabled, false);

        });

    }

    // Exercise multiple creates from one submit event
    // Uses the original payload when creating without a preprocessor
    it("uses the original payload when creating without a preprocessor", async(context) => {

        // Save the browser fixture constructor
        const BrowserFormData = globalThis.FormData;

        // Restore the fixture after the request
        context.after(() => {

            // Restore the browser constructor
            globalThis.FormData = BrowserFormData;

        });

        // Use the native request and payload together
        globalThis.FormData = NativeFormData;

        // Capture the submitted request
        const request = context.mock.method(globalThis, "fetch", async() => Response.json({results: [{_id: "4", title: "Published"}]}));

        // Record completion
        const done = context.mock.fn();

        // Mount the editor
        const {element, instance} = create('<input name="title" value="Draft"><button type="submit">Save</button>', {onSubmitDone: done});

        // Initialize the editor
        await instance.ready;

        // Select the endpoint
        element.setAttribute("entity", "report");

        // Create the report
        element.dispatchEvent(new Event("submit", {cancelable: true}));

        // Wait for the response
        await new Promise(resolve => setImmediate(resolve));

        // Send a single request
        assert.equal(request.mock.callCount(), 1);

        // Read the outgoing body
        const sent = request.mock.calls[0].arguments[0] as Request;

        // Check the original title
        assert.equal((await sent.formData()).get("title"), "Draft");

        // Check the response id
        assert.equal(element.querySelector("input")!.getAttribute("value_id"), "4");

        // Check the updated title
        assert.equal(element.querySelector("input")!.value, "Published");

        // Complete once
        assert.equal(done.mock.callCount(), 1);

        // Release the submit button
        assert.equal(element.querySelector("button")!.disabled, false);

    });

    // Submits a local form without making an HTTP request
    it("submits a local form without making an HTTP request", async(context) => {

        // Record unexpected requests
        const request = context.mock.method(globalThis, "fetch", async() => Response.json({}));

        // Record the local submission
        const done = context.mock.fn();

        // Create a local form
        const {element, instance} = create('<input name="title" value="Local"><button type="submit">Save</button>', {onSubmitDone: done});

        // Initialize the form
        await instance.ready;

        // Submit the form
        assert.equal(element.dispatchEvent(new Event("submit", {cancelable: true})), false);

        // Keep data local
        assert.equal(request.mock.callCount(), 0);

        // Complete once
        assert.equal(done.mock.callCount(), 1);

        // Check the local payload
        assert.equal((done.mock.calls[0].arguments[2] as FormData).get("title"), "Local");

        // Restore the submit control
        assert.equal(element.querySelector("button")!.disabled, false);

    });

    it("combines batch results in submission order and completes once", async(context) => {

        // Supply two distinct server responses
        const rows = [{_id: "17", title: "First"}, {_id: "18", title: "Second"}];

        // Count requests in order
        let sent = 0;

        // Isolate both calls from the network
        context.mock.method(globalThis, "fetch", async() => Response.json({results: [rows[sent++]]}));

        // Record completion notifications
        const completed:object[] = [];

        // Split the original submission into two requests
        const {element, instance} = create('<input name="title" value="Draft"><button type="submit">Save</button>', {
            onBeforeSubmit: () => rows.map(row => {

                // Prepare an independent request body for each row
                const data = new FormData();

                // Provide a distinct title
                data.set("title", row.title);

                // Return the request payload
                return data;

            }),
            onSubmitDone: (response, entity, data) => {

                // Preserve both the combined response and original form data
                completed.push({response, entity, title: data.get("title")});

            },
        });

        // Wait for the event handlers
        await instance.ready;

        // Use the create endpoint
        element.setAttribute("entity", "report");

        // Start the batch
        element.dispatchEvent(new Event("submit", {cancelable: true}));

        // Wait for both responses
        await new Promise(resolve => setImmediate(resolve));

        // Send each row exactly once
        assert.equal(sent, 2);

        // Complete once with all results and the initial draft
        assert.deepEqual(completed, [{response: {results: rows}, entity: "report", title: "Draft"}]);

        // Display the first saved row
        assert.equal(element.querySelector("input")!.value, "First");

        // Allow subsequent submissions
        assert.equal(element.querySelector("button")!.disabled, false);

    });

    // Display server messages and restore the editor for both outcomes
    for(const mode of ["create", "update", "post"]){

        // Exercise responses with and without a result envelope
        for(const accepted of [true, false]){

            // Distinguish a saved draft with a warning from a rejected submission
            it("unlocks after " + mode + (accepted ? " with warnings" : " with validation errors"), async(context) => {

                // Capture the current alert driver
                const descriptor = Object.getOwnPropertyDescriptor(window.Crazyobject, "alert");

                // Restore the application environment
                context.after(() => {

                    // Retain a previously registered driver
                    if(descriptor)

                        // Restore its original settings
                        Object.defineProperty(window.Crazyobject, "alert", descriptor);

                    else

                        // Remove the test driver
                        Reflect.deleteProperty(window.Crazyobject, "alert");

                });

                // Observe server messages
                const parseErrors = context.mock.fn();

                // Supply a local alert implementation
                Object.defineProperty(window.Crazyobject, "alert", {configurable: true, value: {parseErrors}});

                // Preserve the exact message returned by the backend
                const errors = accepted
                    ? [{code: 200, type: "warning", detail: "Draft saved"}]
                    : [{code: 422, type: "error", detail: "Name required"}]
                ;

                // A failed validation carries no results
                context.mock.method(globalThis, "fetch", async() => accepted
                    ? Response.json({errors, results: []})
                    : Response.json({errors}, {status: 422})
                );

                // Observe successful entity writes
                const onSubmitDone = context.mock.fn();

                // Create the editor
                const {element, instance} = create('<input name="name" value="Draft"><button type="submit">Submit</button>', {onSubmitDone});

                // Wait for event registration
                await instance.ready;

                // Choose the route
                element.setAttribute(mode === "post" ? "post" : "entity", mode === "post" ? "/save" : "draft");

                // Bind an existing record for updates
                if(mode === "update")

                    // Set the record id
                    element.setAttribute("value_id", "1");

                // Submit through the public listener
                element.dispatchEvent(new Event("submit", {cancelable: true}));

                // Confirm that the editor is locked while the request is pending
                assert.equal(element.querySelector("button")!.disabled, true);

                // Drain the mocked request chain
                await new Promise(resolve => setImmediate(resolve));

                // Forward a single message bundle
                assert.equal(parseErrors.mock.callCount(), 1);

                // Preserve all message details
                assert.deepEqual(parseErrors.mock.calls[0].arguments[0], errors);

                // Call the entity success hook only for accepted writes
                assert.equal(onSubmitDone.mock.callCount(), accepted && mode !== "post" ? 1 : 0);

                // Release the form after the response
                assert.equal(element.querySelector("button")!.disabled, false);

            });

        }

    }

    // Verify each public submission mode
    for(const [operation, method, path] of [
        ["create", "POST", "/api/v2/report/create"],
        ["update", "PUT", "/api/v2/report/update/17"],
        ["post", "POST", "/save"],
        ["delete", "DELETE", "/api/v2/report/delete/17"],
    ]){

        // Submit with the same event a browser would dispatch
        it("handles " + operation + " requests and unlocks the editor", async(context) => {

            // Capture the data supplied to hooks
            const values:string[] = [];

            // Return a server-normalized value
            const request = context.mock.method(globalThis, "fetch", async() => Response.json({
                results: [{_id: "17", title: "Saved"}],
            }));

            // Install the form hooks
            const {element, instance} = create('<input name="title" value="Draft"><button type="submit">Save</button>', {
                onBeforeSubmit: (entity, data) => {

                    // Capture the requested update or deletion
                    values.push(entity + ":" + data.get(operation === "delete" ? "id" : "title"));

                    // Use the provided data
                    return data;

                },
            });

            // Wait for handlers to attach
            await instance.ready;

            // Select the operation
            if(operation === "post")
                element.setAttribute("post", "/save");
            else
                element.setAttribute("entity", "report");

            // Supply a stored identifier for an existing record
            if(operation === "update" || operation === "delete")
                element.setAttribute("value_id", "17");

            // Capture the user-facing event before the request
            const observed:string[] = [];

            // Listen for normal submissions
            instance.setOnSubmit(event => observed.push(event.type));

            // Listen for deletions through the reset handler
            instance.setOnReset(event => observed.push(event.type));

            // Choose the correct browser event
            const type = operation === "delete" ? "reset" : "submit";

            // Prevent native form navigation
            assert.equal(element.dispatchEvent(new Event(type, {cancelable: true})), false);

            // Protect the editor during the pending request
            assert.ok(element.querySelector("button")!.disabled);

            // Let the response and callback chain finish
            await new Promise(resolve => setImmediate(resolve));

            // Send a single request
            assert.equal(request.mock.callCount(), 1);

            // Inspect the outgoing request
            const sent = request.mock.calls[0].arguments[0] as Request;

            // Use the correct method
            assert.equal(sent.method, method);

            // Preserve the record address
            assert.equal(new URL(sent.url).pathname, path);

            // Notify the registered observer once
            assert.deepEqual(observed, [type]);

            // Pass the right input to the entity hook
            assert.deepEqual(values, operation === "post" ? [] : [operation === "delete" ? "report:17" : "report:Draft"]);

            // Restore the submit button
            assert.equal(element.querySelector("button")!.disabled, false);

            // Apply the normalized value returned by creation
            if(operation === "create")
                assert.equal(element.querySelector("input")!.value, "Saved");

        });

    }

});

describe("Remote form choices", () => {

    // Exercise Tom Select directly through the default form adapter
    it("renders nested labels, restores defaults and reloads remote choices", {timeout: 10000}, async(context) => {

        // Return separate lists for initial and subsequent requests
        const options = [
            {id: "a", info: {name: "First <record>"}},
            {id: "b", info: {name: "Second"}},
        ];

        // Count remote calls without reaching a server
        let calls = 0;

        // Preserve the nested server response
        context.mock.method(globalThis, "fetch", async() => Response.json({
            results: {page: {entries: [options[calls++]]}},
        }));

        // Bind a nested data source and an escaped label template
        const {element, instance} = create(`<div>
            <select id="report_choice" name="project" data-type="select" default="a"
                data-select-remote='{"url":"/api/v2/project/filter?active=1","dataKey":"page.entries","value":"id","label":"{{info.name}}","search":["info.name"]}'>
            </select>
            <div class="progress" data-select-id="report_choice"></div>
        </div>`);

        // Wait for the initial list
        await instance.ready;

        // Inspect the mounted widget
        const select = (element.querySelector("select") as HTMLSelectElement & {tomselect: TomSelect}).tomselect;

        // Restore the configured default
        assert.equal(select.getValue(), "a");

        // Render nested values as text
        assert.equal(select.getItem("a")?.textContent, "First <record>");

        // Keep markup out of the selected label
        assert.equal(select.getItem("a")?.querySelector("record"), null);

        // Subscribe before triggering the remote request
        const loaded = new Promise<void>(resolve => select.on("load", () => resolve()));

        // Fetch another set of options
        select.load("Second");

        // Wait for the widget's asynchronous load event
        await loaded;

        // Allow pending request cleanup
        await new Promise(resolve => setImmediate(resolve));

        // Expose the flattened nested value for searching
        assert.equal(select.options.b["info.name"], "Second");

        // Settle the progress indicator
        assert.ok(element.querySelector(".progress")!.hasAttribute("disabled"));

        // Only fetch once per list
        assert.equal(calls, 2);

    });

});

// Keeps local choices available when the remote configuration is malformed
it("keeps local choices available when the remote configuration is malformed", async(context) => {

    // Prevent any external request
    const send = context.mock.method(globalThis, "fetch", async() => Response.json({results: []}));

    // Supply a valid fallback option
    const {element, instance} = create('<select name="team" data-type="select" data-select-remote="{broken"><option value="local" selected>Local</option></select>');

    // Wait for the local widget
    await instance.ready;

    // Keep the selected value
    assert.equal(element.querySelector("select")!.value, "local");

    // Avoid a request with an invalid URL
    assert.equal(send.mock.callCount(), 0);

});

// Resets form identifiers and restores zero and false defaults
it("resets form identifiers and restores zero and false defaults", async() => {

    // Mount a form with native and enhanced field defaults
    const {element, instance} = create(`
        <input type="number" name="score" value="12" default="0">
        <input type="checkbox" name="active" checked default="false">
        <input type="date" name="start" value="2026-03-07" default="2026-03-01">
        <select name="mode" data-type="select">
            <option value="draft" default>Draft</option>
            <option value="active" selected>Active</option>
        </select>
        <select name="tags[]" data-type="select" multiple>
            <option value="A" default>A</option>
            <option value="B" default>B</option>
            <option value="C" selected>C</option>
        </select>
    `);

    // Wait for the form widgets
    await instance.ready;

    // Mark the form as editing an existing record
    element.setAttribute("value_id", "17");

    // Apply the server defaults
    instance.resetValue();

    // Restore the correct day
    assert.equal(element.querySelector<HTMLInputElement>("[name=start]")!.value, "2026-03-01");

    // Restore the single selection
    assert.equal(element.querySelector("select")!.value, "draft");

    // Restore both default tags
    assert.deepEqual(Array.from(element.querySelectorAll("select[multiple] option:checked"), option => (option as HTMLOptionElement).value), ["A", "B"]);

    // Preserve zero as a valid numeric default
    assert.equal(element.querySelector<HTMLInputElement>("[name=score]")!.value, "0");

    // Restore an explicit false checkbox
    assert.equal(element.querySelector<HTMLInputElement>("[name=active]")!.checked, false);

    // Avoid updating the previously edited record
    assert.equal(element.hasAttribute("value_id"), false);

    // Clear all selected tags
    instance.resetValue(true);

    // Keep the selection empty when clearing defaults
    assert.equal(element.querySelectorAll("select[multiple] option:checked").length, 0);

});

// Restore input-backed selections without looking for child options
it("preserves JSON lists and plain values when resetting input-backed selects", async(context) => {

    // Let the application supply its own selection widgets
    const {element, instance} = create(
        `<input name="teams[]" data-type="select" default='["0","blue"]'>
         <input name="status" data-type="select" default="draft">`,
        {initializeInput: async() => true}
    );

    // Wait for input initialization
    await instance.ready;

    // Record the values delivered to both widgets
    const setValue = context.mock.fn();

    // Record explicit resets independently of default restoration
    const clear = context.mock.fn();

    // Supply the selection interface to both inputs
    for(const input of element.querySelectorAll("input"))

        // Observe the values through the widget's public API
        Object.assign(input, {tomselect: {setValue, clear}});

    // Reset to the declared values
    instance.resetValue();

    // Preserve the array and the scalar without converting the zero identifier
    assert.deepEqual(setValue.mock.calls.map(call => call.arguments[0]), [["0", "blue"], "draft"]);

    // Clear both widgets independently of their defaults
    instance.resetValue(true);

    // Confirm one clear for each widget
    assert.equal(clear.mock.callCount(), 2);

});

// Scans only mounted forms and releases submit hooks on destruction
it("scans only mounted forms and releases submit hooks on destruction", async(context) => {

    // Create an isolated root
    const root = document.createElement("main");

    // Select the framework root
    root.id = "crazy-root";

    // Mount the test content
    document.body.append(root);

    // Remove the temporary root after this test
    context.after(() => root.remove());

    // Capture local completions
    const done = context.mock.fn();

    // Use the local submission mode
    const {element, instance} = create('<input name="name" value="Draft">', {onSubmitDone: done});

    // Wait for listeners
    await instance.ready;

    // Mark the editor for scanning
    element.className = "crazy-form";

    // Move it into the mounted root
    root.append(element, document.createElement("form"));

    // Ignore plain forms
    assert.equal(instance.scan(), 1);

    // Submit once after scanning
    element.dispatchEvent(new Event("submit", {cancelable: true}));

    // Avoid duplicate listeners
    assert.equal(done.mock.callCount(), 1);

    // Detach all callbacks
    instance.destroy();

    // Submit after teardown
    element.dispatchEvent(new Event("submit", {cancelable: true}));

    // Leave the count unchanged
    assert.equal(done.mock.callCount(), 1);

});

// Shows inline validation errors and releases required field listeners
it("shows inline validation errors and releases required field listeners", async() => {

    // Mount the suffix and help text rendered by the form template
    const {element, instance} = create(`
        <div class="input-field">
            <input class="validate" name="title" required data-error="Title required">
            <div class="suffix">Hint</div>
            <span class="supporting-text">Your title</span>
        </div>
    `);

    // Wait for validation handlers
    await instance.ready;

    // Locate the required field
    const input = element.querySelector("input")!;

    // Trigger native validation
    assert.equal(input.checkValidity(), false);

    // Indicate which field failed
    assert.ok(element.querySelector(".input-field.error"));

    // Replace the hint with the configured message
    assert.equal(element.querySelector(".supporting-text")?.textContent, "Title required");

    // Use the error icon
    assert.equal(element.querySelector(".suffix i")?.textContent, "error");

    // Start the required input delay
    input.dispatchEvent(new Event("keyup"));

    // Supersede the pending check
    input.dispatchEvent(new Event("keyup"));

    // Release the timer and listeners
    instance.destroy();

    // Leave native validity checks alone after cleanup
    assert.equal(input.dispatchEvent(new Event("invalid", {cancelable: true})), true);

});

// Updates managed masks and restores the default after a native reset
it("updates managed masks and restores the default after a native reset", async(context) => {

    // Mount a one-time code input
    const form = document.createElement("form");

    // Specify both the initial and reset codes
    form.innerHTML = '<input name="code" data-otp value="123456" default="654321">';

    // Attach the form
    document.body.append(form);

    // Remove it after the test
    context.after(() => form.remove());

    // Locate the code control
    const input = form.querySelector("input")!;

    // Create an isolated adapter
    const adapter = new Kmaterialize();

    // Release observers
    context.after(() => adapter.destroy());

    // Isolate the adapter from the optional Maskito peer
    const {OtpInput} = require("kmaterialize");

    // Observe the values sent to the widget
    const setValue = context.mock.fn();

    // Record cleanup
    const destroy = context.mock.fn();

    // Supply just the widget lifecycle used by the adapter
    context.mock.method(OtpInput, "init", () => ({setValue, destroy}));

    // Ensure the mask is active
    assert.equal(await adapter.initialize(input, form), true);

    // Apply a programmatic update
    input.setAttribute("value", "456789");

    // Wait for the observer
    await new Promise(resolve => setImmediate(resolve));

    // Avoid emitting a second change event
    assert.deepEqual(setValue.mock.calls.at(-1)?.arguments, ["456789", false]);

    // Start a native reset
    form.reset();

    // Allow the adapter's reset microtask to finish
    await new Promise(resolve => setImmediate(resolve));

    // Verify the reset value
    assert.deepEqual(setValue.mock.calls.at(-1)?.arguments, ["654321", false]);

    // Release the mask
    adapter.destroy();

    // Release the managed widget only once
    assert.equal(destroy.mock.callCount(), 1);

});

// Round trips multiple choices and wildcard text without losing other filters
it("round trips multiple choices and wildcard text without losing other filters", async(context) => {

    // Preserve the URL
    const previous = window.location.href;

    // Restore history after the test
    context.after(() => window.history.replaceState({}, "", previous));

    // Open a saved search
    window.history.replaceState({}, "", "/?filters[board][team][0]=!=&filters[board][team][1]=a&filters[board][team][2]=b&filters[board][title]=*demo*&filters[other][id]=9");

    // Create the filter form
    const element = document.createElement("form");

    // Use the saved filter scope
    element.id = "board";

    // Add group and text comparisons
    element.innerHTML = '<select class="browser-default filter-operator" data-operator-name="team"><option value="*">*</option><option value="!=">Exclude</option></select><select name="team" data-type="radio" multiple><option value="a">Alpha</option><option value="b">Beta</option></select><select class="browser-default filter-operator" data-operator-name="title"><option value="=">Exact</option><option value="*">Contains</option></select><input name="title" data-type="text">';

    // Mount the filter
    document.body.append(element);

    // Remove the fixture
    context.after(() => element.remove());

    // Observe filter changes
    const changed = context.mock.fn();

    // Register the observer
    element.addEventListener("filterchange", changed);

    // Initialize from the URL
    const instance = new Form(element, {filter: true});

    // Register cleanup
    forms.push(instance);

    // Wait for the selectors
    await instance.ready;

    // Read the team comparison
    const operator = element.querySelector<HTMLSelectElement>("[data-operator-name=team]")!;

    // Restore the exclusion operator
    assert.equal(operator.value, "!=");

    // Check the team selection
    assert.deepEqual(instance.getFormData(element).getAll("team"), ["!=", "a", "b"]);

    // Check the text without wildcards
    assert.equal(element.querySelector<HTMLInputElement>("[name=title]")!.value, "demo");

    // Select equality
    operator.value = "=";

    // Apply changes
    operator.dispatchEvent(new Event("change", {bubbles: true}));

    // Observe the final query
    const query = new URLSearchParams(window.location.search);

    // Preserve another scope
    assert.equal(query.get("filters[other][id]"), "9");

    // Keep all selected teams
    assert.deepEqual([0, 1, 2].map(index => query.get("filters[board][team][" + index + "]")), ["=", "a", "b"]);

    // Check filter notification
    assert.ok(changed.mock.callCount() >= 2);

});

// Closes an autocomplete when its input becomes readonly and stops observing on cleanup
it("closes an autocomplete when its input becomes readonly and stops observing on cleanup", async(context) => {

    // Resolve the widget used by the adapter
    const {Autocomplete} = require("kmaterialize");

    // Track close events
    const close = context.mock.fn();

    // Track cleanup
    const destroy = context.mock.fn();

    // Use a controlled widget
    const initialize = context.mock.method(Autocomplete, "init", () => ({close, destroy}));

    // Create an isolated form
    const element = document.createElement("form");

    // Provide the limit
    element.innerHTML = '<input name="search" data-autocomplete-options=\'{"limit":3}\'>';

    // Find the input
    const input = element.querySelector("input")!;

    // Prepare the adapter
    const adapter = new Kmaterialize();

    // Release the adapter after the test
    context.after(() => adapter.destroy());

    // Initialize the input
    assert.equal(await adapter.initialize(input, element), true);

    // Preserve the options
    assert.deepEqual(initialize.mock.calls[0].arguments[1], {limit: 3});

    // Disable editing
    input.readOnly = true;

    // Wait for changes
    await new Promise(resolve => setImmediate(resolve));

    // Close the widget
    assert.equal(close.mock.callCount(), 1);

    // Release the adapter
    adapter.destroy();

    // Trigger a later change
    input.disabled = true;

    // Wait for observers
    await new Promise(resolve => setImmediate(resolve));

    // Avoid reopening released widgets
    assert.equal(close.mock.callCount(), 1);

    // Destroy the widget once
    assert.equal(destroy.mock.callCount(), 1);

});

// Restores saved radio choices across plain, dropdown and tag values
it("restores saved radio choices across plain, dropdown and tag values", async(context) => {

    // Load the filter handler
    const Radio = (await import("../../../../src/Front/Library/Utility/Form/Radio")).default;

    // Use filter mode
    const field = new Radio({filter: true});

    // Create an isolated form
    const form = document.createElement("form");

    // Add a named field
    form.innerHTML = '<input name="team" value="a">';

    // Select the field
    const input = form.querySelector("input")!;

    // Read a native input
    assert.deepEqual(field.filterGet(input, form), ["team", ["a"]]);

    // Apply a record identifier for this field only
    field.filterSet(input, "b", {team: "17"}, form);

    // Check the saved identifier
    assert.equal(form.getAttribute("value_id"), "17");

    // Simulate legacy dropdown markup
    Object.assign(input, {M_Dropdown: true, value: "b, c"});

    // Read both legacy values
    assert.deepEqual(field.getMultiple(input), [["team", ["b", "c"]]]);

    // Attach a tag control
    const setValue = context.mock.fn();

    // Get the current tags
    Object.assign(input, {tomselect: {getValue: () => "b", setValue}});

    // Read a single tag
    assert.deepEqual(field.get(input), ["team", ["b"]]);

    // Restore a pending selection
    field.filterSet(input, "pending", {$oid: "42"}, form);

    // Deliver the desired selection
    assert.deepEqual(setValue.mock.calls[0].arguments, ["pending"]);

    // Preserve pending restoration data
    assert.equal(JSON.parse(input.dataset.selectValueToSet!).value, "pending");

    // Map the object identifier
    assert.equal(form.getAttribute("value_id"), "42");

});

// Restores saved select values across native, dropdown and tag controls
it("restores saved select values across native, dropdown and tag controls", async(context) => {

    // Load the selection handler
    const Select = (await import("../../../../src/Front/Library/Utility/Form/Select")).default;

    // Use filter mode
    const field = new Select({filter: true});

    // Create an isolated form
    const form = document.createElement("form");

    // Add formatting attributes
    form.innerHTML = '<input name="team" data-form-value-prefix="(" data-form-value-suffix=")" value="a">';

    // Select the field
    const input = form.querySelector("input")!;

    // Apply the display format
    assert.deepEqual(field.filterGet(input, form), ["team", "(a)"]);

    // Apply a saved selection
    field.filterSet(input, "b", "17", form);

    // Check the record identifier
    assert.equal(form.getAttribute("value_id"), "17");

    // Simulate dropdown markup
    Object.assign(input, {M_Dropdown: true, value: "b, c"});

    // Read both values
    assert.deepEqual(field.getMultiple(input), [["team", ["b", "c"]]]);

    // Simulate multiple selected tags
    Object.assign(input, {tomselect: {getValue: () => ["x", "y"], setValue: context.mock.fn()}});

    // Read the selected tags
    assert.deepEqual(field.filterGetMultiple(input, form), [["team", ["x", "y"]]]);

});

// Keeps rich text synchronized and releases the editor
it("keeps rich text synchronized and releases the editor", async(context) => {

    // Use the installed adapter interface
    const {RichTextarea} = require("kmaterialize");

    // Track editor input
    const setValue = context.mock.fn();

    // Track editor cleanup
    const destroy = context.mock.fn();

    // Observe editor startup
    const init = context.mock.method(RichTextarea, "init", () => ({setValue, destroy}));

    // Create the source and editor
    const form = document.createElement("form");

    // Pair the editor with its native field
    form.innerHTML = '<input name="note" data-textarea-target="note-editor" value="draft"><textarea id="note-editor" data-editor="quill"></textarea>';

    // Mount the form
    document.body.append(form);

    // Remove the form
    context.after(() => form.remove());

    // Locate the submitted field
    const input = form.querySelector("input")!;

    // Locate the editor
    const editor = form.querySelector("textarea")!;

    // Set the editor font
    const adapter = new Kmaterialize({richTextarea: {stylesheet: "/font.css", fontFamily: "Test"}});

    // Remove the test stylesheet
    context.after(() => document.querySelector("link[data-rich-textarea-font]")?.remove());

    // Register widget cleanup
    context.after(() => adapter.destroy());

    // Initialize the editor
    assert.equal(await adapter.initialize(input, form), true);

    // Supply the chosen font
    assert.deepEqual(init.mock.calls[0].arguments[1], {fontFamily: "Test"});

    // Set the initial value silently
    assert.deepEqual(setValue.mock.calls[0].arguments, ["draft", false]);

    // Load the requested stylesheet
    assert.equal(document.querySelector("link[data-rich-textarea-font]")?.getAttribute("href"), "/font.css");

    // Update the visible text
    editor.value = "ready";

    // Commit the edit
    editor.dispatchEvent(new Event("change"));

    // Read the submitted value
    assert.equal(input.value, "ready");

    // Release the adapter
    adapter.destroy();

    // Release the editor once
    assert.equal(destroy.mock.callCount(), 1);

});

// Validates multiple required selections against a supplied payload
it("validates multiple required selections against a supplied payload", async() => {

    // Create a required list
    const {element, instance} = create('<select name="team" required multiple><option value="a">Alpha</option></select>');

    // Initialize the list
    await instance.ready;

    // Create an empty payload
    const data = new FormData();

    // Reject absent choices
    assert.equal(instance.isValid(element, data), false);

    // Submit an empty choice
    data.set("team[]", "");

    // Reject the empty choice
    assert.equal(instance.isValid(element, data), false);

    // Provide a valid choice
    data.set("team[]", "a");

    // Accept the supplied choice
    assert.equal(instance.isValid(element, data), true);

});

// Restores an inequality embedded in each remote filter choice
it("restores an inequality embedded in each remote filter choice", async(context) => {

    // Remember the original address
    const previous = window.location.href;

    // Restore history after the test
    context.after(() => window.history.replaceState({}, "", previous));

    // Open a saved filter
    window.history.replaceState({}, "", "/?filters[board][team][0]=!=a&filters[board][team][1]=!=b");

    // Mount the operator and choices
    const {element, instance} = create('<select data-operator-name="team" class="browser-default filter-operator"><option value="*">*</option><option value="!=">Exclude</option></select><select name="team" data-type="radio" multiple><option value="a">Alpha</option><option value="b">Beta</option></select>', {filter: true});

    // Match the saved form
    element.id = "board";

    // Wait for restored choices
    await instance.ready;

    // Check the operator
    assert.equal(element.querySelector("select")!.value, "!=");

    // Check both selected values
    assert.deepEqual(Array.from(element.querySelectorAll<HTMLOptionElement>("[name=team] option:checked"), option => option.value), ["a", "b"]);

});

// Exercise native and enhanced multiple selectors as dependency parents
for(const enhanced of [false, true]){

    // Keep dependent fields in sync with all selection changes
    it("locks a dependent field when the " + (enhanced ? "enhanced" : "native") + " multiple select is empty", async() => {

        // Supply real values including the string representation of zero
        const options = '<option value="0">Zero</option><option value="A">Alpha</option>';

        // Keep the native control unenhanced
        const {element, instance} = create(
            '<select multiple name="teams"' + (enhanced ? ' data-type="select"' : "") + '>' + options + '</select>' +
            '<input name="details" data-depends="teams">',
            {initializeInput: async input => !enhanced && input instanceof HTMLSelectElement}
        );

        // Wait for the initial dependency check
        await instance.ready;

        // Access the parent and optional widget
        const parent = element.querySelector("select") as HTMLSelectElement & {tomselect?:TomSelect};

        // Locate the dependent field
        const child = element.querySelector<HTMLInputElement>("input[name=details]")!;

        // Check the expected initialization path
        assert.equal(Boolean(parent.tomselect), enhanced);

        // Start locked
        assert.equal(child.disabled, true);

        // Add, replace and clear the parent selection
        for(const values of [["0"], ["0", "A"], ["A"], []]){

            // Use the active control's event mechanism
            if(parent.tomselect){

                // Notify the form through the widget
                parent.tomselect.setValue(values);

            }else{

                // Select all requested options
                for(const option of parent.options)

                    // Match by submitted value
                    option.selected = values.includes(option.value);

                // Notify listeners of the changed selection
                parent.dispatchEvent(new Event("change", {bubbles: true}));

            }

            // Lock only when no selection remains
            assert.equal(child.disabled, values.length === 0);

        }

    });

}

// Exercise the public API through the same selectors and DOM events as an application
describe("Form bindings", () => {

    // Keep selector lookup scoped to the application root
    it("reports invalid selectors and observes input only on the mounted form", async(context) => {

        // Mount the application and a form with grouped alternatives
        document.body.innerHTML = '<div id="crazy-root"><form id="edit"><input name="title" required><input type="radio" name="mode" value="a"><input type="radio" name="mode" value="b" checked></form></div>';

        // Distinguish an empty selector from a missing element
        await assert.rejects(new Form("").ready, /not valid/);

        // Report a missing form through the ready promise
        await assert.rejects(new Form("form.missing").ready, /can't be found/);

        // Bind by selector with persistence explicitly disabled
        const instance = new Form("#edit", {persistence: false});

        // Release all form listeners
        context.after(() => instance.destroy());

        // Wait for event registration
        await instance.ready;

        // Record changes as submitted values
        const observed:unknown[] = [];

        // Subscribe to input events only
        instance.setOnChange(event => observed.push([
            event.type, event.valid, event.itemEl, event.formData.get("title"), event.formData.getAll("mode")
        ]), {eventType: "input"});

        // Locate the required text field
        const input = document.querySelector("input")!;

        // Provide a valid title
        input.value = "News";

        // Ignore the other event type
        input.dispatchEvent(new Event("change", {bubbles: true}));

        // Capture the current form data
        input.dispatchEvent(new Event("input", {bubbles: true}));

        // Include only the selected alternative once
        assert.deepEqual(observed, [["input", true, input, "News", ["b"]]]);

        // Simulate a temporary lock issued by a loader
        input.setAttribute("disabled", "loading");

        // Release the lock
        instance.unlock();

        // Allow editing again
        assert.equal(input.disabled, false);

        // Wait for the required field debounce to settle
        const key = new Event("keyup", {cancelable: true});

        // Trigger the delayed validation callback
        input.dispatchEvent(key);

        // Wait beyond the validation window
        await new Promise(resolve => setTimeout(resolve, 550));

        // Confirm that the event was consumed
        assert.equal(key.defaultPrevented, true);

    });

    // Restore opted-in values before exposing the initialized form
    it("signals restoration only for opted-in persistence", async(context) => {

        // Keep the storage key separate from other cases
        const {element, instance} = create(
            '<template data-form-persist-name="title"></template><input name="title" value="Draft"><input name="ignored">',
            {persistence: {key: "test-draft"}}
        );

        // Observe initialization before the first awaited stage completes
        const restored = context.mock.fn();

        // Capture the event on the form
        element.addEventListener("crazyform:restored", restored);

        // Wait for restoration
        await instance.ready;

        // Signal exactly one restore
        assert.equal(restored.mock.callCount(), 1);

        // Allow only the named input to persist
        assert.deepEqual(Array.from(element.querySelectorAll("input"), input => input.dataset.persist), ["true", "false"]);

    });

    // Keep controls usable when persistence cannot initialize
    it("falls back to the authored values when storage setup fails", async() => {

        // Simulate a settings provider that throws on access
        const {element, instance} = create('<input name="title" value="Local">', {
            persistence: {
                get key():never {

                    // Reject access to saved settings
                    throw new Error("Storage unavailable");

                }
            }
        });

        // Continue initializing the form
        await instance.ready;

        // Preserve the local fallback
        assert.equal(instance.getFormData(element).get("title"), "Local");

    });

    // Reset native controls without a widget adapter
    it("restores a native filter selection and clears it on request", async(context) => {

        // Preserve unrelated navigation state
        const previous = window.location.href;

        // Reset the URL after the filter writes its parameters
        context.after(() => window.history.replaceState({}, "", previous));

        // Leave the native multiple select under browser control
        const {element, instance} = create(
            '<select name="group" multiple default="blue"><option value="red" selected>Red</option><option value="blue">Blue</option></select>',
            {filter: true, initializeInput: async() => true}
        );

        // Wait for filter initialization
        await instance.ready;

        // Read the browser selection
        const select = element.querySelector("select")!;

        // Restore the authored default
        instance.resetValue();

        // Deselect the previous option
        assert.deepEqual(Array.from(select.selectedOptions, option => option.value), ["blue"]);

        // Clear all options
        instance.resetValue(true);

        // Leave no stale selected values
        assert.equal(select.selectedIndex, -1);

    });

    // Keep text and date identifiers in the form for subsequent updates
    it("accepts named and document identifiers on plain text and date fields", async() => {

        // Load both legacy field implementations
        const TextField = (await import("../../../../src/Front/Library/Utility/Form/Text")).default;

        // Load the native date handler
        const DateField = (await import("../../../../src/Front/Library/Utility/Form/Date")).default;

        // Create the editor
        const form = document.createElement("form");

        // Keep the date input free of datepicker attributes
        form.innerHTML = '<input name="title"><input name="day" type="date">';

        // Read the native fields
        const [title, day] = Array.from(form.querySelectorAll("input"));

        // Initialize the handler
        const text = new TextField();

        // Prefer a field-specific identifier
        text.set(title, "First", {title: "one"}, form);

        // Keep the field identity
        assert.equal(title.getAttribute("value_id"), "one");

        // Accept a document identifier
        text.set(title, "Next", {$oid: "two"}, form);

        // Update the field identity
        assert.equal(title.getAttribute("value_id"), "two");

        // Use the ordinary date setter for a native date filter
        new DateField().filterSet(day, "2026-02-14", "three", form);

        // Preserve the ISO calendar date
        assert.equal(day.value, "2026-02-14");

    });

});

// Exercise the widget integration with controllable asynchronous lifecycles
describe("Form widget synchronization", () => {

    // Inspect the options passed to Pickr for translated forms
    it("prefers an existing color and generates a padded default for a fresh record", async(context) => {

        // Import the existing color control
        const Color = (await import("../../../../src/Front/Library/Utility/Form/Color")).default;

        // Capture the widget constructor
        const Pickr = (await import("@simonwep/pickr")).default;

        // Keep the test independent of the canvas implementation
        const picker = context.mock.method(Pickr, "create", () => ({on: context.mock.fn()}));

        // Prepare an existing record and a fresh field
        const form = document.createElement("form");

        // Select French labels for the saved color
        form.innerHTML = '<input name="saved" value="#abcdef" default="randomHex()" data-color-picker="pickr" data-color-locale="fr-fr"><input name="fresh" value="" default="randomHex()" data-color-picker="pickr">';

        // Exercise both initialization paths
        for(const input of form.querySelectorAll("input")){

            // Initialize the picker using the authored configuration
            await new Color().init(input, form, {processQueryParams: query => query});

        }

        // Preserve the saved value
        assert.equal(picker.mock.calls[0].arguments[0].default, "#abcdef");

        // Translate the action button
        assert.equal(picker.mock.calls[0].arguments[0].i18n["btn:save"], "Enregistrer");

        // Ensure generated colors include all six hex digits
        assert.match(picker.mock.calls[1].arguments[0].default, /^#[0-9a-f]{6}$/i);

    });

    // Keep the visible picker consistent with form state
    it("locks a managed color picker and restores its color after reset", async(context) => {

        // Isolate the external picker implementation
        const {ColorInput} = require("kmaterialize");

        // Record calls made by the adapter
        const pickr = {enable: context.mock.fn(), disable: context.mock.fn(), setColor: context.mock.fn()};

        // Substitute only the external widget
        context.mock.method(ColorInput, "init", () => ({pickr, destroy: context.mock.fn()}));

        // Use the adapter directly so the browser handles the reset
        const element = document.createElement("form");

        // Provide a native default value
        element.innerHTML = '<input name="accent" value="#abcdef" data-color-picker="pickr">';

        // Locate the underlying field
        const input = element.querySelector("input")!;

        // Bind the managed color picker
        const adapter = new Kmaterialize();

        // Release the state observer
        context.after(() => adapter.destroy());

        // Wait for the widget
        await adapter.initialize(input, element);

        // Start with an editable color
        assert.ok(pickr.enable.mock.callCount());

        // Simulate a user edit
        input.value = "#123456";

        // Lock the input
        input.readOnly = true;

        // Allow observation of the attribute
        await Promise.resolve();

        // Prevent further edits
        assert.ok(pickr.disable.mock.callCount());

        // Reset the native control
        element.reset();

        // Wait until the default is restored
        await Promise.resolve();

        // Synchronize silently
        assert.deepEqual(pickr.setColor.mock.calls.at(-1)?.arguments, ["#abcdef", true]);

    });

    // Mirror FilePond identity across replacement input nodes
    it("tags uploaded file controls and releases the file listener", async(context) => {

        // Obtain the external file widget constructor
        const {FileInput} = require("kmaterialize");

        // Mount the control inside its required wrapper
        const form = document.createElement("form");

        // Include an unwrapped input for the native fallback
        form.innerHTML = '<input type="file" class="filepond"><div class="file-field"><input type="file" class="filepond" data-file-locale="fr_FR"></div>';

        // Capture the controls
        const [plain, input] = Array.from(form.querySelectorAll("input"));

        // Provide a separate container owned by the widget
        const element = document.createElement("div");

        // Expose an input named by FilePond
        element.innerHTML = '<input name="attachment">';

        // Record the integration points
        const pond = {element, id: "upload", setOptions: context.mock.fn(), on: context.mock.fn(), off: context.mock.fn()};

        // Observe widget teardown
        const destroy = context.mock.fn();

        // Stub the external component
        context.mock.method(FileInput, "init", () => ({pond, destroy}));

        // Use the real framework adapter
        const adapter = new Kmaterialize();

        // Always release the observer
        context.after(() => adapter.destroy());

        // Delegate a standalone input to the legacy handler
        assert.equal(await adapter.initialize(plain, form), false);

        // Manage the wrapped control
        assert.equal(await adapter.initialize(input, form), true);

        // Forward the French language configuration
        assert.equal(pond.setOptions.mock.callCount(), 1);

        // Preserve the link to the current pond
        assert.equal(element.querySelector("input")!.dataset.pondId, "upload");

        // Simulate replacement by the external library
        element.innerHTML = '<input name="replacement">';

        // Read the event binding
        const [event, sync] = pond.on.mock.calls[0].arguments;

        // Check the FilePond event name
        assert.equal(event, "updatefiles");

        // Simulate an upload finishing
        sync();

        // Route the replacement through the file handler
        assert.equal(element.querySelector("input")!.dataset.type, "file");

        // Release the adapter
        adapter.destroy();

        // Unsubscribe the original listener
        assert.deepEqual(pond.off.mock.calls[0].arguments, [event, sync]);

        // Destroy the widget exactly once
        assert.equal(destroy.mock.callCount(), 1);

    });

    // Surface initialization failures and release the partially constructed widget
    it("destroys rejected masks and ignores later initialization after disposal", async(context) => {

        // Access the mask constructor
        const {MaskitoInput} = require("kmaterialize");

        // Record teardown
        const destroy = context.mock.fn();

        // Fail when the mask starts loading
        const init = context.mock.method(MaskitoInput, "init", () => ({
            ready: Promise.reject(new Error("Missing mask")),
            destroy,
        }));

        // Create the adapter
        const adapter = new Kmaterialize();

        // Prepare incomplete, reserved and masked inputs
        const form = document.createElement("form");

        // Use a range without its companion editor
        form.innerHTML = '<input data-filter-range-interval><input class="filter-operator"><input data-maskito>';

        // Read each fixture
        const [range, operator, mask] = Array.from(form.querySelectorAll("input"));

        // Let the legacy handler handle the missing host
        assert.equal(await adapter.initialize(range, form), false);

        // Leave operators for their own initializer
        assert.equal(await adapter.initialize(operator, form), true);

        // Propagate the original failure
        await assert.rejects(adapter.initialize(mask, form), /Missing mask/);

        // Detach the adapter
        adapter.destroy();

        // Release the failed widget only once
        assert.equal(destroy.mock.callCount(), 1);

        // Ignore calls after disposal
        assert.equal(await adapter.initialize(mask, form), true);

        // Do not recreate the widget
        assert.equal(init.mock.callCount(), 1);

    });

});

// Resolve deferred widgets after the user has left the page
for(const [component, markup] of [
    ["RangeInterval", '<input data-filter-range-interval><div class="range-interval"></div>'],
    ["TomSelectField", '<select name="item"></select>'],
    ["ColorInput", '<input data-color-picker="pickr">'],
    ["AirDatepickerField", '<input data-date-picker="airdatepicker">'],
    ["FileInput", '<div class="file-field"><input type="file" class="filepond"></div>'],
]){

    // Avoid reattaching listeners after asynchronous teardown
    it("releases a late " + component + " exactly once", async(context) => {

        // Access the dependency through the same module as the adapter
        const widget = require("kmaterialize")[component];

        // Count releases
        const destroy = context.mock.fn();

        // Defer widget readiness until the next microtask
        context.mock.method(widget, "init", () => ({ready: Promise.resolve(), destroy}));

        // Prepare the native field
        const form = document.createElement("form");

        // Insert the component markup
        form.innerHTML = markup;

        // Bind the field
        const adapter = new Kmaterialize();

        // Keep initialization pending
        const pending = adapter.initialize(form.querySelector<HTMLInputElement|HTMLSelectElement>("input, select")!, form);

        // Simulate navigation before the widget finishes loading
        adapter.destroy();

        // Prevent the caller from mounting a second handler
        assert.equal(await pending, true);

        // Release the late widget
        assert.equal(destroy.mock.callCount(), 1);

    });

}

// Ensure a failed search cannot leave a permanent spinner
it("settles blocked and failed remote choices and retries with the selected identity", async(context) => {

    // Load the legacy remote select implementation
    const Select = (await import("../../../../src/Front/Library/Utility/Form/Select")).default;

    // Create a remote field with the progress element used by the template
    const form = document.createElement("form");

    // Provide the identifier required by the progress element
    form.innerHTML = '<select id="search" name="project" data-select-clear="Clear project"></select><div class="progress" data-select-id="search"></div>';

    // Mount the control for Tom Select
    document.body.append(form);

    // Locate the select
    const input = form.querySelector("select") as HTMLSelectElement & {tomselect:TomSelect};

    // Keep requests within the fixture
    input.dataset.selectRemote = JSON.stringify({url: "/projects", label: "name", value: "id", search: ["name"]});

    // Return a known project
    const send = context.mock.method(globalThis, "fetch", async() => Response.json({results: [{id: "7", name: "Library"}]}));

    // Release the widget
    context.after(() => input.tomselect?.destroy());

    // Enable the clear button
    const field = new Select({filter: true});

    // Wait for the initial choices
    await field.init(input, form, {processQueryParams: query => query});

    // Retain the actual loader registered on the widget
    const search = () => new Promise(resolve => input.tomselect.settings.load!.call(input.tomselect, "Lib", options => {

        // Populate Tom Select before the handler restores any queued value
        if(options?.length)

            // Register the choices normally supplied by the widget loader
            input.tomselect.addOptions(options.map(option => ({...option})));

        // Report the rows provided by the handler
        resolve(options);

    }));

    // Record the initial number of calls
    const count = send.mock.callCount();

    // Block the search until a parent becomes available
    input.setAttribute("disabled", "depends");

    // Finish without remote results
    assert.equal(await search(), undefined);

    // Avoid contacting the server
    assert.equal(send.mock.callCount(), count);

    // Unblock the field
    input.disabled = false;

    // Simulate a transient failure
    send.mock.mockImplementationOnce(async() => Promise.reject(new Error("Offline")));

    // Return an empty list to the widget
    assert.deepEqual(await search(), []);

    // Queue a saved selection before the next response
    input.dataset.selectValueToSet = JSON.stringify({value: "7", valuesID: "saved"});

    // Retry the same search
    assert.deepEqual(await search(), [{id: "7", name: "Library"}]);

    // Wait until request cleanup completes
    await new Promise(resolve => setImmediate(resolve));

    // Consume the pending selection
    assert.equal(input.dataset.selectValueToSet, undefined);

    // Expose the submitted identifier
    assert.equal(input.value, "7");

    // Apply another record while the progress indicator is idle
    field.set(input, "7", "next", form);

    // Keep the new record identity
    assert.equal(input.getAttribute("value_id"), "next");

    // Hide the progress indicator
    assert.ok(form.querySelector(".progress")!.hasAttribute("disabled"));

});

// Restore a page-scoped filter through the form lifecycle
it("restores page filters and publishes subsequent edits to page state", async(context) => {

    // Access the state facade used by the form
    const State = (await import("../../../../src/Front/Library/State")).default;

    // Preserve the URL
    const previous = window.location.href;

    // Restore location after filter serialization
    context.after(() => window.history.replaceState({}, "", previous));

    // Clear conflicting query parameters
    window.history.replaceState({}, "", "/");

    // Supply the active page
    context.mock.method(window.Crazyobject.currentPage, "get", () => ({name: "Board"}));

    // Provide saved filter values
    context.mock.method(State, "get", () => ({page: () => ({title: "Stored"})}));

    // Capture page writes
    const page = context.mock.fn();

    // Supply the page state writer
    context.mock.method(State, "set", () => ({page}));

    // Mount a named filter
    const element = document.createElement("form");

    // Scope the saved state
    element.id = "tickets";

    // Match the filter template
    element.innerHTML = '<input name="title" data-type="text">';

    // Attach the fixture
    document.body.append(element);

    // Initialize the page filter
    const instance = new Form(element, {filter: true});

    // Release the listeners
    context.after(() => instance.destroy());

    // Wait for restoration
    await instance.ready;

    // Locate the restored field
    const input = element.querySelector("input")!;

    // Restore the page-specific search
    assert.equal(input.value, "Stored");

    // Change the query
    input.value = "Edited";

    // Notify the form
    input.dispatchEvent(new Event("change", {bubbles: true}));

    // Use the active page and the mounted form id
    assert.equal(page.mock.calls.at(-1)?.arguments[0], "Board._ui.partials.forms.tickets.values");

    // Persist the updated value
    assert.equal(page.mock.calls.at(-1)?.arguments[1].title, "Edited");

});

// Validate a legacy operator after edits and a reset
it("switches the wildcard operator on a checkbox and restores it on reset", async(context) => {

    // Keep history isolated from the remaining tests
    const previous = window.location.href;

    // Restore the original URL
    context.after(() => window.history.replaceState({}, "", previous));

    // Capture the legacy Materialize initialization
    const {FormSelect} = require("@materializecss/materialize");

    // Observe the operator without inserting additional widget controls
    const init = context.mock.method(FormSelect, "init", () => undefined);

    // Keep the checkbox initially unfiltered
    const {element, instance} = create(
        '<select class="filter-operator" data-operator-name="active"><option value="*" selected>Any</option></select><input name="active" type="checkbox">',
        {filter: true}
    );

    // Wait for the operator and input
    await instance.ready;

    // Locate the checkbox
    const input = element.querySelector("input")!;

    // Locate the dropdown
    const operator = element.querySelector("select")!;

    // Choose a value
    input.checked = true;

    // Request an exact filter
    input.dispatchEvent(new Event("change", {bubbles: true}));

    // Insert the equality option automatically
    assert.equal(operator.value, "=");

    // Reset the filters
    instance.resetValue();

    // Restore the original operator
    assert.equal(operator.value, "*");

    // Reinitialize the dropdown after both changes
    assert.ok(init.mock.callCount() >= 3);

});

// Verify the original date picker callback without depending on animation delays
it("notifies date listeners only for a complete range and closes on an outside click", async(context) => {

    // Use the calendar supplied by the existing field
    const AirDatepicker = (await import("air-datepicker")).default;

    // Load the framework handler
    const DateField = (await import("../../../../src/Front/Library/Utility/Form/Date")).default;

    // Observe selection of the initial range
    const select = context.mock.method(AirDatepicker.prototype, "selectDate");

    // Provide a range with two known dates
    const form = document.createElement("form");

    // Configure the calendar using the same attributes as the frontend
    form.innerHTML = '<input name="period[]" multiple data-date-picker="airdatepicker" value="2026-03-01 - 2026-03-02">';

    // Attach the fixture
    document.body.append(form);

    // Locate the calendar field
    const input = form.querySelector("input")!;

    // Initialize the range silently
    await new DateField().init(input, form, {processQueryParams: query => query});

    // Obtain the initialized picker from the real method call
    const picker = select.mock.calls[0].this;

    // Dispose the calendar
    context.after(() => picker.destroy());

    // Collect the ordered events
    const events:string[] = [];

    // Observe bubbling input events
    form.addEventListener("input", event => events.push(event.type));

    // Observe bubbling change events
    form.addEventListener("change", event => events.push(event.type));

    // Start the range
    picker.opts.onSelect({date: [new Date(2026, 2, 1)], datepicker: picker});

    // Wait until both endpoints are known
    assert.deepEqual(events, []);

    // Complete the selection
    picker.opts.onSelect({date: picker.selectedDates, datepicker: picker});

    // Notify once in native event order
    assert.deepEqual(events, ["input", "change"]);

    // Display the associated calendar
    picker.show();

    // Dismiss by clicking outside the widget
    document.body.click();

    // Do not leave an overlay active
    assert.equal(picker.visible, false);

});

// Apply saved dependent choices at both remote request boundaries
for(const type of ["Radio", "Select"]){

    // Exercise the real Tom Select instance and local response parsing
    it("restores dependent " + type + " records on preload and search", async(context) => {

        // Select the public handler
        const Field = type === "Radio"
            ? (await import("../../../../src/Front/Library/Utility/Form/Radio")).default
            : (await import("../../../../src/Front/Library/Utility/Form/Select")).default;

        // Bind the field to a filter
        const field = new Field({filter: true});

        // Mount the parent and the dependent field
        const form = document.createElement("form");

        // Supply a parent value for dependency checks
        form.innerHTML = '<input name="department" value="art"><select id="member" name="member" data-depends="department"></select><div class="progress" data-select-id="member"></div>';

        // Supply an attached control for widget initialization
        document.body.append(form);

        // Access the field and the registered loader
        const input = form.querySelector("select") as HTMLSelectElement & {tomselect:TomSelect};

        // Release listeners after each case
        context.after(() => input.tomselect?.destroy());

        // Include nested response data and query parameters in both loads
        input.dataset.selectRemote = JSON.stringify({
            url: "/members?active=true", label: "name", value: "id", dataKey: "list.rows", search: ["name"],
        });

        // Prepare the saved record
        input.dataset.dependsValue = JSON.stringify({value: "2", valuesID: "previous"});

        // Prepare two choices
        const rows = [{id: "1", name: "First"}, {id: "2", name: "Second"}];

        // Simulate the application response locally
        const send = context.mock.method(globalThis, "fetch", async() => Response.json({results: {list: {rows}}}));

        // Restore the dependent selection from the initial response
        await field.init(input, form, {processQueryParams: query => query});

        // The select handler resolves before its preload callback
        await new Promise(resolve => setImmediate(resolve));

        // Read the stored option
        assert.equal(input.value, "2");

        // Keep the bound record id
        assert.equal(input.getAttribute("value_id"), "previous");

        // Simulate searching again after the parent has changed
        const search = async():Promise<void> => {

            // Wait for the widget callback
            const options = await new Promise(resolve => input.tomselect.settings.load!.call(input.tomselect, "member", resolve));

            // Read only rows from the configured response path
            assert.deepEqual(options, rows);

            // Allow the selection replay and progress cleanup to settle
            await new Promise(resolve => setImmediate(resolve));

        };

        // Make room for a different saved value
        input.tomselect.clear(true);

        // Choose another record
        input.dataset.dependsValue = JSON.stringify({value: "1", valuesID: "next"});

        // Resolve the dependent record after a search
        await search();

        // Restore the new selection
        assert.equal(input.value, "1");

        // Simulate a queued edit before a subsequent response
        input.dataset.selectValueToSet = JSON.stringify({value: "2", valuesID: "edited"});

        // Replay the queued change
        await search();

        // Let the pending edit take precedence
        assert.equal(input.value, "2");

        // Consume the queued value
        assert.equal(input.dataset.selectValueToSet, undefined);

        // Issue one preload and two searches
        assert.equal(send.mock.callCount(), 3);

    });

}

// Evaluate dependency state again on each checkbox edit
it("unlocks a dependent input only after its checkbox is checked", async() => {

    // Prepare the dependent pair
    const {element, instance} = create('<input type="checkbox" name="enabled"><input name="details" data-depends="enabled">');

    // Await the first dependency check
    await instance.ready;

    // Locate the controls
    const [enabled, details] = Array.from(element.querySelectorAll("input"));

    // Block the dependent field
    assert.equal(details.disabled, true);

    // Check the parent
    enabled.click();

    // Enable editing
    assert.equal(details.disabled, false);

    // Clear the parent
    enabled.click();

    // Block the field again
    assert.equal(details.disabled, true);

});

// Reset grouped defaults through their mounted selection widgets
it("restores radio defaults separately for single and repeated field names", async(context) => {

    // Prepare groups that expose scalar and list defaults
    const {element, instance} = create(
        '<div data-radio-name="layout"><input type="radio" name="layout" value="grid" default><input type="radio" name="layout" value="list"></div>' +
        '<div data-radio-name="tags"><input type="radio" name="tags[]" value="news" default><input type="radio" name="tags[]" value="docs" default></div>'
    );

    // Wait for the controls
    await instance.ready;

    // Locate the groups
    const [layout, , first, second] = Array.from(element.querySelectorAll("input"));

    // Record the values passed to the selection widgets
    const single = context.mock.fn();

    // Observe the list independently
    const multiple = context.mock.fn();

    // Model the enhanced single selection
    Object.assign(layout, {tomselect: {setValue: single}});

    // Model the enhanced group
    for(const input of [first, second])

        // Route each selection to the widget
        Object.assign(input, {tomselect: {setValue: multiple}});

    // Restore the authored defaults
    instance.resetValue();

    // Send a scalar to the ordinary control
    assert.deepEqual(single.mock.calls[0].arguments, ["grid"]);

    // Preserve both values for the repeated field
    assert.deepEqual(multiple.mock.calls[0].arguments, [["news", "docs"]]);

});
