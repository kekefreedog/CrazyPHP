/**
 * Frontend State
 *
 * Manage reactive page, application and partial data with Killa.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import {createStore} from "killa";

/**
 * State
 *
 * Route page operations to independent stores and preserve the public root schema.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2026 Kévin Zarshenas
 */
export default class State {

    /** Public Parameters
     ******************************************************
     */

    /** Initial application state */
    public static defaultSchema:StatePage = {
        _page: {},
        _global: {},
        _partial: {},
    };

    /** Private Parameters
     ******************************************************
     */

    /** Shared application state */
    private static _instance:State;

    /** Operation selected by the latest accessor */
    private _trigger:"set"|"get"|"delete" = "get";

    /** Shared data and any pages requested through the live root store */
    private _root = createStore<StatePage>(State.defaultSchema);

    /** Isolated pages until a caller needs a live aggregate */
    private _pages:Map<string, StateStore>|null = new Map();

    /** Named subscribers and their individual disposal handles */
    private readonly _events = new Map<string, StateSubscription>();

    /** Methods installed by the application */
    private readonly _dynamicMethods = new Set<string>();

    /**
     * Initialize State
     */
    private constructor(){

        // Keep custom preloaded pages in the root store
        if(Object.keys(State.defaultSchema._page ?? {}).length)

            // Preserve the supplied schema as one unit
            this._pages = null;

    }

    /** Public Static Methods
     ******************************************************
     */

    /**
     * Select Read Access
     *
     * @returns {State}
     */
    public static get = ():State => {

        // Prepare the singleton on first access
        const result = State._instance ??= new State();

        // Select read access
        result._trigger = "get";

        // Return result
        return result;

    }

    /**
     * Select Write Access
     *
     * @returns {State}
     */
    public static set = ():State => {

        // Prepare result
        const result = State.get();

        // Select write access
        result._trigger = "set";

        // Return result
        return result;

    }

    /**
     * Select Delete Access
     *
     * @returns {State}
     */
    public static delete = ():State => {

        // Prepare result
        const result = State.get();

        // Select delete access
        result._trigger = "delete";

        // Return result
        return result;

    }

    /** Public Methods | Data
     ******************************************************
     */

    /**
     * Get Live Store
     *
     * Raw writes and root subscriptions require one authoritative Killa store.
     * Merge once and keep that store live for the lifetime of the singleton.
     *
     * @returns {StateStore}
     */
    public store = ():StateStore => {

        // Prepare result
        const result = this._root;

        // Join isolated pages on first access
        if(this._pages){

            // Capture the current data before switching modes
            const snapshot = this._snapshot();

            // Route subsequent operations to the same live store
            this._pages = null;

            // Populate the store before attaching page listeners
            result.setState(() => snapshot, true);

            // Transfer subscriptions without emitting a page change
            for(const event of this._events.values()){

                // Release the original page subscription
                event.unsubscribe();

                // Bind to the same path on the live store
                event.unsubscribe = result.subscribe(event.callback, event.selector);

            }

        }

        // Return result
        return result;

    }

    /**
     * Access Root Path
     *
     * @param key Dot-separated path from the application root
     * @param value Replacement value for write access
     * @returns {any}
     */
    public data = (key:string, value?:any):any => {

        // Prepare result
        let result:any = null;

        // Parse the path once for all operations
        const keys = key.split(".");

        // Reject empty segments and prototype traversal
        if(keys.every(part => part && !["__proto__", "constructor", "prototype"].includes(part))){

            // Resolve the page partition when a page name is present
            const page = keys[0] === "_page" ? keys[1] : undefined;

            // Read a detached snapshot
            if(this._trigger === "get"){

                // Collect all pages only when explicitly requested
                const snapshot = key === "_page"
                    ? this._snapshot()
                    : this._resolve(page, false).getState()
                ;

                // Select the requested value
                result = this._read(snapshot, keys);

            }else if(this._trigger === "delete" || value !== undefined){

                // Resolve the store responsible for this mutation
                const store = key === "_page" ? this.store() : this._resolve(page, this._trigger === "set");

                // Replace the root on deletion because Killa normally merges top-level keys
                const remove = this._trigger === "delete";

                // Apply the operation to Killa's private draft
                store.setState(state => this._update(state, keys, value, remove), remove);

            }

        }

        // Return result
        return result;

    }

    /**
     * Access Page
     *
     * @param page Page name with an optional nested path
     * @param value Relative path for reads or replacement for writes
     * @returns {any}
     */
    public page = (page?:string, value?:any):any => {

        // Prepare result
        let result:any = null;

        // Resolve omitted names from the active page
        const name = page || window.Crazyobject.currentPage.get()?.name;

        // Require a resolved page
        if(name){

            // Append the optional read path
            const suffix = this._trigger === "get" && value ? "." + value : "";

            // Access the page namespace
            result = this.data("_page." + name + suffix, value);

        }

        // Return result
        return result;

    }

    /**
     * Access Shared Partial
     *
     * @param partialName Partial key
     * @param value Replacement value
     * @returns {any}
     */
    public globalPartial = (partialName:string, value?:any):any => {

        // Prepare result
        const result = partialName ? this.data("_partial." + partialName, value) : null;

        // Return result
        return result;

    }

    /**
     * Read Or Clear All Data
     *
     * @returns {StatePage}
     */
    public all = ():StatePage => {

        // Prepare result
        let result:StatePage = {};

        // Read a full snapshot
        if(this._trigger === "get"){

            // Assemble the application data
            result = this._snapshot();

        }else{

            // Restore data while keeping application methods
            this.reset(false);

        }

        // Return result
        return result;

    }

    /**
     * Reset State
     *
     * @param removeMethods Remove dynamically registered methods
     * @returns {void}
     */
    public reset = (removeMethods:boolean = true):void => {

        // Restore shared data from Killa's initial schema
        this._root.resetState();

        // Restore isolated pages while preserving live subscriptions
        if(this._pages){

            // Capture the current stores before invoking any callbacks
            const stores = Array.from(this._pages.values());

            // Reset each page to an empty namespace
            for(const store of stores)

                // Notify listeners of removed data
                store.resetState();

        }

        // Check method cleanup
        if(removeMethods){

            // Remove registered application methods
            for(const name of this._dynamicMethods)

                // Release the bound method
                delete (this as any)[name];

            // Clear registrations
            this._dynamicMethods.clear();

        }

    }

    /**
     * Manage Dynamic Method
     *
     * @param name Application method name
     * @param method Function to bind to this instance
     * @returns {any}
     */
    public method = (name:string, method?:Function):any => {

        // Prepare result
        let result:any = null;

        // Register only application-owned names
        if(
            this._trigger === "set" &&
            method &&
            (!(name in this) || this._dynamicMethods.has(name))
        ){

            // Bind the method
            (this as any)[name] = method.bind(this);

            // Record ownership
            this._dynamicMethods.add(name);

        }else if(this._trigger === "get"){

            // Read the method
            result = (this as any)[name];

        }else if(this._trigger === "delete" && this._dynamicMethods.delete(name)){

            // Remove the application method
            delete (this as any)[name];

        }

        // Return result
        return result;

    }

    /** Public Methods | Events
     ******************************************************
     */

    /**
     * Manage Named Subscription
     *
     * @param name Event name or all events when omitted
     * @param callback Subscriber receiving current and previous snapshots
     * @param selector Optional root path to watch
     * @param options Page context and lifetime
     * @returns {any}
     */
    public event = (
        name?:string,
        callback?:(state:any, prevState:any) => void,
        selector?:string,
        options?:StateEventOptions
    ):any => {

        // Prepare result
        let result:any = null;

        // Register or replace one subscription
        if(this._trigger === "set" && name && callback){

            // Release the existing callback before replacing it
            this._removeEvent(name);

            // Resolve the optional selector
            const keys = selector?.split(".");

            // Keep page-relative subscriptions on their target store
            const page = options?.context === "page" ? options.target : undefined;

            // Use the live root for callbacks requiring application snapshots
            const store = page && keys?.[0] === "_page" && keys[1] === page
                ? this._resolve(page)
                : this.store()
            ;

            // Translate a dot path into Killa's function selector
            const select = keys ? (state:StatePage) => this._read(state, keys) : undefined;

            // Give each subscription its own function because Killa annotates subscribers
            const notify = (state:StatePage, previous:StatePage) => {

                // Resolve dynamic page context when no target was supplied
                const target = options?.context === "page"
                    ? options.target ?? window.Crazyobject.currentPage.get()?.name
                    : undefined
                ;

                // Pass the requested snapshots to the application
                callback(
                    target ? state._page?.[target] ?? null : state,
                    target ? previous._page?.[target] ?? null : previous
                );

            };

            // Save the individual Killa disposal handle
            this._events.set(name, {
                name,
                callback: notify,
                selector: select,
                pageScoped: options?.lifetime === "page",
                unsubscribe: store.subscribe(notify, select),
            });

        }else if(this._trigger === "get"){

            // Read one entry or the named registry
            result = name ? this._events.get(name) ?? null : Object.fromEntries(this._events);

        }else if(this._trigger === "delete"){

            // Remove only the requested named subscriptions
            for(const key of name ? [name] : this._events.keys())

                // Leave unrelated Killa subscribers intact
                this._removeEvent(key);

        }

        // Return result
        return result;

    }

    /**
     * Release Outgoing Page Events
     *
     * @returns {void}
     */
    public releasePageEvents = ():void => {

        // Check each subscription's lifetime
        for(const event of this._events.values())

            // Keep application-level subscriptions
            if(event.pageScoped)

                // Release the page instance before replacing its state
                this._removeEvent(event.name);

    }

    /** Private Methods | Stores
     ******************************************************
     */

    /**
     * Resolve Store
     *
     * @param page Optional page name
     * @param create Allocate a missing page on writes and subscriptions
     * @returns {StateStore}
     */
    private _resolve = (page?:string, create:boolean = true):StateStore => {

        // Prepare result
        let result = this._root;

        // Allocate each page independently
        if(page && this._pages){

            // Keep reads and deletions free of new allocations
            if(create && !this._pages.has(page))

                // Start with an empty page namespace
                this._pages.set(page, createStore<StatePage>({_page: {}}));

            // Missing pages are absent from the shared root as well
            result = this._pages.get(page) ?? this._root;

        }

        // Return result
        return result;

    }

    /**
     * Assemble Root Snapshot
     *
     * @returns {StatePage}
     */
    private _snapshot = ():StatePage => {

        // Prepare the detached shared data
        const result = this._root.getState();

        // Collect page snapshots without changing their subscriptions
        if(this._pages)

            // Visit each page once
            for(const store of this._pages.values())

                // Add only existing page entries
                Object.assign(result._page, store.getState()._page);

        // Return result
        return result;

    }

    /**
     * Remove Subscription
     *
     * @param name Registered event
     * @returns {void}
     */
    private _removeEvent = (name:string):void => {

        // Unsubscribe just this callback
        this._events.get(name)?.unsubscribe();

        // Release the registry entry
        this._events.delete(name);

    }

    /** Private Methods | Paths
     ******************************************************
     */

    /**
     * Read Own Path
     *
     * @param state State snapshot
     * @param keys Path segments
     * @returns {any}
     */
    private _read = (state:StatePage, keys:string[]):any => {

        // Prepare result
        let result:any = state;

        // Traverse explicit data properties
        for(const key of keys){

            // Check the next branch
            if(
                result === null ||
                typeof result !== "object" ||
                !Object.prototype.hasOwnProperty.call(result, key)
            ){

                // Preserve the missing-path convention
                result = null;

                // Stop at the missing branch
                break;

            }

            // Follow the property
            result = result[key] ?? null;

        }

        // Return result
        return result;

    }

    /**
     * Update Own Path
     *
     * @param state Detached Killa draft
     * @param keys Validated path segments
     * @param value Replacement value
     * @param remove Delete the selected entry
     * @returns {StatePage}
     */
    private _update = (state:StatePage, keys:string[], value:any, remove:boolean):StatePage => {

        // Prepare result
        const result = state;

        // Start at the draft root
        let current:any = result;

        // Resolve the parent container
        for(let index = 0; index < keys.length - 1; index++){

            // Read the next branch
            const key = keys[index];

            // Create missing containers only on writes
            if(
                !Object.prototype.hasOwnProperty.call(current, key) ||
                current[key] === null ||
                typeof current[key] !== "object"
            ){

                // Stop deletion at missing parents
                if(remove){

                    // Mark the path as absent
                    current = null;

                    // End traversal
                    break;

                }

                // Infer an array from the following numeric segment
                current[key] = /^(0|[1-9]\d*)$/.test(keys[index + 1]) ? [] : {};

            }

            // Descend into the container
            current = current[key];

        }

        // Read the final property name
        const key = keys[keys.length - 1];

        // Update the selected property
        if(!remove){

            // Assign the new value
            current[key] = value;

        }else if(current && Object.prototype.hasOwnProperty.call(current, key)){

            // Preserve dense array indices
            if(Array.isArray(current) && /^(0|[1-9]\d*)$/.test(key)){

                // Remove the selected item
                current.splice(Number(key), 1);

            }else if(!Array.isArray(current)){

                // Remove the selected object property
                delete current[key];

            }

        }

        // Return result
        return result;

    }

}

/** Types
 ******************************************************
 */

/** Public Killa store including reset and subscription disposal */
type StateStore = ReturnType<typeof createStore<StatePage>>;

/** Optional page projection and navigation cleanup */
interface StateEventOptions {
    context?:"page";
    target?:string;
    lifetime?:"page";
}

/** Lifecycle of one named Killa subscription */
interface StateSubscription {
    name:string;
    callback:(state:StatePage, previous:StatePage) => void;
    selector?: (state:StatePage) => any;
    pageScoped:boolean;
    unsubscribe:() => boolean;
}
