/**
 * State Storage
 *
 * Publish immutable application roots. Only this module depends on the storage engine.
 *
 * @package    kzarshenas/crazyphp
 */

/**
 * Dependances
 */
import {container, equal, snapshot} from "./stateValues";
import {createStore} from "zustand/vanilla";

// Match existing array creation and splice semantics
const INDEX = /^(0|[1-9]\d*)$/;

/**
 * Internal State Store
 */
export default class stateStore {

    /** Private Parameters
     ******************************************************
     */

    /** The only committed version */
    private readonly _store;

    /** Mutable copies owned exclusively by the outermost batch */
    private _pending?:{root:StatePage, owned:WeakSet<object>};

    /**
     * Initialize The Store
     *
     * @param schema Initial application data
     */
    public constructor(schema:StatePage){

        // Detach the initial state from the public schema
        this._store = createStore<StatePage>(() => snapshot(schema));

    }

    /** Public Methods | Internal Storage
     ******************************************************
     */

    /**
     * Read The Current Internal Version
     *
     * @returns {StatePage}
     */
    public current():StatePage {

        // Prefer pending edits during a batch
        const result = this._pending?.root ?? this.committed();

        // Return result
        return result;

    }

    /**
     * Resolve The Last Publication For New Subscriptions
     *
     * @returns {StatePage}
     */
    public committed():StatePage {

        // Never retain an editable draft as a subscription cursor
        const result = this._store.getState();

        // Return result
        return result;

    }

    /**
     * Read The Initial Internal Version
     *
     * @returns {StatePage}
     */
    public initial():StatePage {

        // Retrieve the isolated initial schema
        const result = this._store.getInitialState();

        // Return result
        return result;

    }

    /**
     * Subscribe To Publications
     *
     * @param listener Internal observer of immutable roots
     * @returns {Function}
     */
    public subscribe(listener:(state:StatePage, previous:StatePage) => void):() => boolean {

        // Retain one disposer for this registration
        const dispose = this._store.subscribe(listener);

        // Preserve the public unsubscribe result
        let active = true;

        // Dispose at most once
        const result = () => {

            // Capture the previous status
            const result = active;

            // Remove an active listener
            if(active){

                // Release the engine subscription
                dispose();

                // Mark the handle as spent
                active = false;

            }

            // Return result
            return result;

        };

        // Return result
        return result;

    }

    /**
     * Apply A Legacy Root Update
     *
     * @param value External data
     * @param replace Replace the complete root
     * @returns {void}
     */
    public replace(value:StatePage, replace:boolean):void {

        // Preserve partial updates from the live store
        const next = replace ? value : {...this.current(), ...value};

        // Skip equivalent replacements
        if(!equal(this.current(), next))

            // Detach only incoming fields
            this._publish(replace ? snapshot(value) : {...this.current(), ...snapshot(value)});

    }

    /**
     * Check State Path Segments
     *
     * @param keys Path segments
     * @returns {boolean}
     */
    public static validPath(keys:string[]):boolean {

        // Require at least one segment
        let result = keys.length > 0;

        // Inspect every segment, including sparse slots
        for(const key of keys){

            // Reject invalid fields before traversing the state
            if(typeof key !== "string" || !key || key === "__proto__" || key === "constructor" || key === "prototype"){

                // Reject the complete path
                result = false;

                // Stop checking segments
                break;

            }

        }

        // Return result
        return result;

    }

    /**
     * Update A State Path
     *
     * @param keys Nonempty path
     * @param value Incoming value
     * @param remove Delete the target
     * @returns {void}
     */
    public update(keys:string[], value:unknown, remove:boolean):void {

        // Retain a stable path throughout the update
        const path = Array.from(keys);

        // Validate direct store calls before touching a draft
        if(stateStore.validPath(path))

            // Apply the validated operation
            this._update(path, value, remove);

    }

    /**
     * Apply A Validated Update
     *
     * @param keys Validated path segments
     * @param value Incoming value
     * @param remove Delete the target
     * @returns {void}
     */
    private _update(keys:string[], value:unknown, remove:boolean):void {

        // Locate the parent before allocating any copies
        let parent:any = this.current();

        // Resolve existing ancestors
        for(let index = 0; index < keys.length - 1 && container(parent); index++)

            // Follow only data fields owned by the current parent
            parent = Object.getOwnPropertyDescriptor(parent, keys[index])?.value;

        // Resolve the final field
        const field = keys[keys.length - 1];

        // Distinguish a missing field from an own field containing null
        const property = container(parent) ? Object.getOwnPropertyDescriptor(parent, field) : undefined;

        // Ignore missing deletions and equivalent assignments
        if(remove ? property && (!Array.isArray(parent) || INDEX.test(field)) : !property || !equal(property.value, value)){

            // Finish isolating input before touching any pending copies
            const incoming = remove ? undefined : snapshot(value);

            // Copy each changed ancestor just once per batch
            const next = this._copy(this.current());

            // Descend through the mutable path
            let current = next;

            // Prepare each parent
            for(let index = 0; index < keys.length - 1; index++){

                // Resolve the next field
                const key = keys[index];

                // Read the local branch without invoking a getter
                const branch = Object.getOwnPropertyDescriptor(current, key)?.value;

                // Preserve unaffected siblings
                if(container(branch)){

                    // Acquire a writable copy before descending
                    const child = this._copy(branch);

                    // Replace only the value of the existing data field
                    Object.defineProperty(current, key, {value:child});

                    // Continue through the detached branch
                    current = child;

                }else{

                    // Select a container for the next path segment
                    const child = INDEX.test(keys[index + 1]) ? [] : {};

                    // Create a local branch without invoking inherited setters
                    this._writeField(current, key, child);

                    // Reuse the new container in subsequent batch edits
                    this._pending?.owned.add(child);

                    // Continue through the new container
                    current = child;

                }

            }

            // Apply the leaf operation
            if(!remove){

                // Store the detached value directly on the writable parent
                this._writeField(current, field, incoming);

            }else if(Array.isArray(current)){

                // Close the gap left by an array deletion
                current.splice(Number(field), 1);

            }else if(Object.prototype.hasOwnProperty.call(current, field)){

                // Delete only a field owned by this writable parent
                if(!Reflect.deleteProperty(current, field))

                    // Preserve strict deletion failure semantics
                    throw new TypeError("Cannot delete the state field");

            }

            // Deliver immediately outside a batch
            this._publish(next);

        }

    }

    /**
     * Join Nested Synchronous Batches
     *
     * @param callback Synchronous edits
     * @returns {T}
     */
    public batch<T>(callback:() => T):T {

        // Prepare result
        let result:T;

        // Share one copy set and rollback boundary
        const outer = !this._pending;

        // Capture the committed root only at the outer boundary
        const pending = this._pending ??= {root: this.current(), owned: new WeakSet()};

        // Clear pending state on both successful and exceptional exits
        try{

            // Reject native async callbacks before they start
            if(callback.constructor.name === "AsyncFunction")

                // Keep asynchronous work outside the transaction
                throw new TypeError("State.batch requires a synchronous callback");

            // Apply edits to the private draft
            result = callback();

            // Also catch callbacks returning a promise
            if(typeof (result as any)?.then === "function")

                // Discard edits made before the promise was returned
                throw new TypeError("State.batch requires a synchronous callback");

        }finally{

            // Restore immediate writes before invoking any subscribers
            if(outer)

                // Discard pending data on an escaping exception
                this._pending = undefined;

        }

        // Suppress batches that restored their starting values
        if(outer && !equal(this.current(), pending.root))

            // Publish one immutable version
            this._publish(pending.root);

        // Return result
        return result;

    }

    /** Private Methods | Structural Sharing
     ******************************************************
     */

    /**
     * Write An Own State Field
     *
     * @param target Writable object or array
     * @param key Validated field name
     * @param value Detached value
     * @returns {void}
     */
    private _writeField(target:StatePage, key:string, value:unknown):void {

        // Preserve existing property flags, including array length
        const exists = Object.prototype.hasOwnProperty.call(target, key);

        // Define new fields as ordinary writable data
        Object.defineProperty(target, key, exists
            ? {value}
            : {value, writable:true, enumerable:true, configurable:true}
        );

    }

    /**
     * Acquire A Writable Container
     *
     * @param value Existing container
     * @returns {StatePage}
     */
    private _copy(value:StatePage):StatePage {

        // Reuse an already private ancestor
        let result = value;

        // Detach shared containers only
        if(!this._pending?.owned.has(value)){

            // Keep siblings by reference
            result = Array.isArray(value) ? value.slice() : {...value};

            // Remember mutable copies until publication
            this._pending?.owned.add(result);

        }

        // Return result
        return result;

    }

    /**
     * Stage Or Publish An Internal Version
     *
     * @param next Complete next root
     * @returns {void}
     */
    private _publish(next:StatePage):void {

        // Retain pending data for in-batch reads
        if(this._pending)

            // Delay notifications until commit
            this._pending.root = next;

        else

            // Replace the immutable root synchronously
            this._store.setState(next, true);

    }

}
