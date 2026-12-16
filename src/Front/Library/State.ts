/**
 * Frontend State
 *
 * Manage reactive page, application and partial data.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import {container, equal, read, snapshot} from "./stateValues";
import stateStore from "./stateStore";

/**
 * State
 *
 * Keep page, partial and application state behind one snapshot API.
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

    /** Private storage for every page and shared namespace */
    private readonly _root = new stateStore(State.defaultSchema);

    /** Direct listeners have independent ownership from named events */
    private readonly _direct = new Map<StateListener, () => boolean>();

    /** Stable public store without access to internal references */
    private readonly _live:StateStore;

    /** Named subscribers and their individual disposal handles */
    private readonly _events = new Map<string, StateSubscription>();

    /** Methods installed by the application */
    private readonly _dynamicMethods = new Set<string>();

    /**
     * Initialize State
     */
    private constructor(){

        // Keep one live handle across resets and navigations
        this._live = Object.freeze<StateStore>({
            $$store: Symbol("CrazyPHP.State"),
            getState: () => snapshot(this._root.current()),
            getServerState: () => snapshot(this._root.initial()),
            setState: (update, force = false) => this._root.replace(update(this._live.getState()) || {}, force),
            resetState: value => this._root.replace(container(value) ? value : this._root.initial(), true),
            subscribe: this._subscribe,
            destroy: () => {

                // Dispose direct subscriptions individually
                for(const unsubscribe of this._direct.values())

                    // Remove the listener and release its registration
                    unsubscribe();

                // Release named callbacks as well
                for(const name of this._events.keys())

                    // Remove the corresponding handle
                    this._removeEvent(name);

            }
        });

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

    /**
     * Publish Synchronous Data Changes Together
     *
     * @param callback Edits sharing one rollback boundary
     * @returns {T}
     */
    public static batch<T>(callback:() => T):T {

        // Preserve the current access mode when joining an active batch
        const result = (State._instance ??= new State())._root.batch(callback);

        // Return result
        return result;

    }

    /** Public Methods | Data
     ******************************************************
     */

    /**
     * Get Live Store
     *
     * @returns {StateStore}
     */
    public store = ():StateStore => {

        // Return the stable application-facing facade
        const result = this._live;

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

            // Resolve the branch before creating a snapshot
            if(this._trigger === "get"){

                // Detach only the requested value
                result = snapshot(read(this._root.current(), keys));

            }else if(this._trigger === "delete" || value !== undefined){

                // Preserve unaffected branches
                this._root.update(keys, value, this._trigger === "delete");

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
            result = this._live.getState();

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

        // Restore the original schema while keeping registrations
        this._live.resetState();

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
            result = typeof (this as any)[name] === "function" ? (this as any)[name] : undefined;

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
    public event = <T = any, S = any>(
        name?:string,
        callback?:StateListener<T>,
        selector?:string,
        options?:StateEventOptions<S>
    ):any => {

        // Prepare result
        let result:any = null;

        // Register or replace one subscription
        if(this._trigger === "set" && name && callback){

            // Release the existing callback before replacing it
            this._removeEvent(name);

            // Resolve the optional selector
            const keys = selector?.split(".");

            // Resolve selectors against internal data without allocating snapshots
            const select = keys ? (state:StatePage) => read(state, keys) : undefined;

            // Resolve page context once per delivery for legacy dynamic targets
            const notify = (state:StatePage, previous:StatePage) => {

                // Keep explicit targets independent of the currently mounted page
                const target = options?.context === "page"
                    ? options.target ?? window.Crazyobject.currentPage.get()?.name
                    : undefined;

                // Detach each matching listener's own payload
                callback(
                    snapshot(target ? state._page?.[target] ?? null : state),
                    snapshot(target ? previous._page?.[target] ?? null : previous)
                );

            };

            // Subscribe once per name even when callbacks are reused
            const dispose = this._watch(notify, select, options, callback);

            // Track the handle independently from other registrations
            this._events.set(name, {
                name,
                callback: notify,
                selector: select,
                pageScoped: options?.lifetime === "page",
                unsubscribe: () => {

                    // Remove the original registration at most once
                    const result = dispose();

                    // Ignore stale handles after replacement
                    if(result)

                        // Release the callback and its owner
                        this._events.delete(name);

                    // Return result
                    return result;

                }
            });

        }else if(this._trigger === "get"){

            // Read one entry or the named registry
            result = name ? this._events.get(name) ?? null : Object.fromEntries(this._events);

        }else if(this._trigger === "delete"){

            // Remove only the requested named subscriptions
            for(const key of name ? [name] : this._events.keys())

                // Leave unrelated subscribers intact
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

    /** Private Methods | Subscriptions
     ******************************************************
     */

    /**
     * Subscribe Through The Live Store
     *
     * @param callback Application subscriber
     * @param selector Optional user code operating on detached state
     * @param options Payload and comparison strategy
     * @returns {Function}
     */
    private _subscribe = (
        callback:StateListener,
        selector?:(state:StatePage) => any,
        options?:StateWatchOptions
    ):() => boolean => {

        // Preserve direct subscriber identity
        let result = this._direct.get(callback);

        // Avoid duplicate listeners for the same function
        if(!result){

            // Detach arbitrary user selectors from the internal root
            const select = selector ? (state:StatePage) => selector(snapshot(state)) : undefined;

            // Preserve full application snapshots for ordinary listeners
            const notify = (state:StatePage, previous:StatePage) => callback(snapshot(state), snapshot(previous));

            // Keep direct registrations separate from page navigation
            const dispose = this._watch(notify, select, options, callback);

            // Release the callback only once
            result = () => {

                // Unsubscribe the original listener
                const result = dispose();

                // Ignore stale handles after re-registration
                if(result)

                    // Drop the direct subscriber reference
                    this._direct.delete(callback);

                // Return result
                return result;

            };

            // Retain the live handle until disposal
            this._direct.set(callback, result);

        }

        // Return result
        return result;

    };

    /**
     * Filter Publications Before Copying Callback Data
     *
     * @param notify Full page or root delivery
     * @param select Internal selection
     * @param options Optional payload and equality
     * @param callback Selected payload delivery
     * @returns {Function}
     */
    private _watch(
        notify:StateListener<StatePage>,
        select:((state:StatePage) => any) | undefined,
        options:StateWatchOptions | undefined,
        callback:StateListener
    ):() => boolean {

        // Bypass selection bookkeeping for ordinary raw root observers
        const unfiltered = !select && !options?.equality && options?.payload !== "selection";

        // Use the entire root when no selector was supplied
        const resolve = select ?? ((state:StatePage) => state);

        // Capture the comparison policy for this registration
        const compare = options?.equality ?? "deep";

        // Resolve the initial value once
        let last = unfiltered ? undefined : resolve(this._root.committed());

        // Preserve synchronous depth-first delivery during nested writes
        const result = this._root.subscribe(unfiltered ? notify : (state, previous) => {

            // Resolve the branch before preparing either callback argument
            const next = resolve(state);

            // Shared references cannot have changed
            let same = Object.is(next, last);

            // Compare only changed selections with an applicable policy
            if(!same && (select || options?.equality) && compare !== "reference")

                // Keep custom comparison code away from internal references
                same = typeof compare === "function"
                    ? compare(snapshot(next), snapshot(last))
                    : equal(next, last, compare === "deep");

            // Skip snapshots for unmatched subscriptions
            if(!same || (!select && !options?.equality)){

                // Save the previous selection before reentrant writes
                const prior = last;

                // Update the cursor before invoking application code
                last = next;

                // Deliver only the selected branch on request
                if(options?.payload === "selection")

                    // Keep both arguments detached
                    callback(snapshot(next), snapshot(prior));

                else

                    // Preserve legacy page and root arguments
                    notify(state, previous);

            }

        });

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

    }

}

/** Public Types
 ******************************************************
 */

/** Current and previous detached values */
export type StateListener<T = any> = (state:T, previous:T) => void;

/** Comparators return true when the selection is unchanged */
export type StateEquality<T = any> = "reference" | "shallow" | "deep" | ((next:T, previous:T) => boolean);

/** Delivery and equality use separate types for legacy full-page callbacks */
export interface StateWatchOptions<T = any> {
    payload?:"page" | "selection";
    equality?:StateEquality<T>;
}

/** Named listener context and lifetime */
export interface StateEventOptions<T = any> extends StateWatchOptions<T> {
    context?:"page";
    target?:string;
    lifetime?:"page";
}

/** Detached live store for direct application access */
export interface StateStore {
    readonly $$store:symbol;
    getState():StatePage;
    getServerState():StatePage;
    setState(update:(state:StatePage) => Partial<StatePage>, force?:boolean):void;
    resetState(state?:unknown):void;
    subscribe<T>(callback:StateListener<T>, selector:(state:StatePage) => T, options:StateWatchOptions<T> & {payload:"selection"}):() => boolean;
    subscribe<T>(callback:StateListener<StatePage>, selector?:(state:StatePage) => T, options?:StateWatchOptions<T>):() => boolean;
    destroy():void;
}

/** Lifecycle of one named subscription */
interface StateSubscription {
    name:string;
    callback:(state:StatePage, previous:StatePage) => void;
    selector?: (state:StatePage) => any;
    pageScoped:boolean;
    unsubscribe:() => boolean;
}
