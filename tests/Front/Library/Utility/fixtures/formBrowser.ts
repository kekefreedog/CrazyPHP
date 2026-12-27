/**
 * Form Browser Fixture
 *
 * Share the browser environment and widget cleanup across form test suites.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependencies
 */
import type KmaterializeType from "../../../../../src/Front/Library/Utility/Form/Adapter/Kmaterialize";
import type FormType from "../../../../../src/Front/Library/Utility/Form";
import {after, before} from "node:test";
import {JSDOM} from "jsdom";

/** Test Fixtures
 ******************************************************
 */

// Load the adapter after installing browser globals
export let Kmaterialize:typeof KmaterializeType;

// Load the form constructor in the same realm
export let Form:typeof FormType;

// Keep the browser available for cleanup
let dom:JSDOM;

// Keep the FormData implementation recognized by the native Request constructor
export const NativeFormData = globalThis.FormData;

// Track mounted forms until all tests have completed
export const forms:FormType[] = [];

// Remember original Node globals
const descriptors = new Map<string, PropertyDescriptor|undefined>();

// Keep native timers and scheduling APIs
const TIMER_KEYS = new Set(["performance", "setTimeout", "clearTimeout", "setInterval", "clearInterval", "setImmediate", "clearImmediate", "queueMicrotask"]);

/** Lifecycle
 ******************************************************
 */

// Install the DOM environment before loading browser-dependent modules
before(async() => {

    // Use a real origin for browser storage and relative URLs
    dom = new JSDOM("<!doctype html><html><body></body></html>", {url: "http://localhost/", pretendToBeVisual: true});

    // Install DOM globals while preserving Node timers
    for(const key of Object.getOwnPropertyNames(dom.window)){

        // Preserve Node scheduling
        if(TIMER_KEYS.has(key))

            // Keep the existing implementation
            continue;

        // Read the current property before installing the DOM global
        const previous = Object.getOwnPropertyDescriptor(globalThis, key);

        // Leave non-configurable globals alone
        if(previous && !previous.configurable)

            // Keep the existing implementation
            continue;

        // Save the original descriptor for teardown
        descriptors.set(key, previous);

        // Expose this property to the widgets
        Object.defineProperty(globalThis, key, {value: (dom.window as any)[key], configurable: true, writable: true});

    }

    // Save any host observer before simulating layout in jsdom
    descriptors.set("ResizeObserver", Object.getOwnPropertyDescriptor(globalThis, "ResizeObserver"));

    // Provide a layout observer without measuring elements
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

    // Keep animations idle
    Element.prototype.getAnimations = () => [];

    // Provide widget media queries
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

    // Allow widgets to await font loading
    Object.defineProperty(document, "fonts", {value: {ready: Promise.resolve()}});

    // Supply the current page registry
    (window as any).Crazyobject = {currentPage: {get: () => undefined, set: () => {}}};

    // Load utilities after installing their browser dependencies
    Form = (await import("../../../../../src/Front/Library/Utility/Form")).default;

    // Initialize the browser adapter
    Kmaterialize = (await import("../../../../../src/Front/Library/Utility/Form/Adapter/Kmaterialize")).default;

});

// Destroy forms and restore the original global environment
after(async() => {

    // Remove widget listeners
    forms.forEach(form => form.destroy());

    // Release browser timers
    dom.window.close();

    // Allow pending cleanup handlers to run
    await new Promise(resolve => setTimeout(resolve, 0));

    // Restore global descriptors after widget cleanup
    for(const [key, descriptor] of descriptors){

        // Restore the previous global when it existed
        if(descriptor){

            // Restore the original Node property
            Object.defineProperty(globalThis, key, descriptor);

        }else{

            // Drop properties introduced by the test browser
            Reflect.deleteProperty(globalThis, key);

        }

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
export const create = (markup:string, options:Partial<FormOptions> = {}) => {

    // Attach the form before initializing widgets
    const element = document.createElement("form");

    // Populate the controls
    element.innerHTML = markup;

    // Mount the form in the browser
    document.body.append(element);

    // Track the utility for lifecycle cleanup
    const instance = new Form(element, options);

    // Register the form for teardown
    forms.push(instance);

    // Pair the element with its controller
    const result = {element, instance};

    // Return the attached fixture
    return result;

};
