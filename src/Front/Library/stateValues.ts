/**
 * State Values
 *
 * Keep stored values private across application, listener and raw store boundaries.
 *
 * @package    kzarshenas/crazyphp
 */

/** Public Methods | Values
 ******************************************************
 */

/**
 * Check For A Container
 *
 * @param value Candidate value
 * @returns {boolean}
 */
export function container(value:unknown):value is Record<string, any> {

    // Exclude null and primitive leaves
    const result = value !== null && typeof value === "object";

    // Return result
    return result;

}

/**
 * Copy A State Branch
 *
 * @param value Acyclic application data
 * @returns {T}
 */
export function snapshot<T>(value:T):T {

    // Keep primitives and opaque functions unchanged
    let result:any = value;

    // Avoid object enumeration for primitive leaves
    if(container(value)){

        // Preserve indexed data and sparse slots
        if(Array.isArray(value)){

            // Preallocate large arrays
            result = new Array(value.length);

            // Visit only present slots
            for(let index = 0; index < value.length; index++)

                // Preserve holes
                if(index in value)

                    // Detach the record
                    result[index] = snapshot(value[index]);

        }else if(value instanceof Date){

            // Preserve the timestamp
            result = new Date(value.getTime());

        }else if(value instanceof RegExp){

            // Reset the match cursor on a fresh expression
            result = new RegExp(value.source, value.flags);

        }else if(value instanceof Map){

            // Allocate an independent collection
            result = new Map();

            // Detach object keys as well as values
            for(const [key, item] of value)

                // Populate the detached map
                result.set(snapshot(key), snapshot(item));

        }else if(value instanceof Set){

            // Allocate an independent set
            result = new Set();

            // Preserve iteration order
            for(const item of value)

                // Detach each member
                result.add(snapshot(item));

        }else if(ArrayBuffer.isView(value) || value instanceof ArrayBuffer){

            // Isolate binary buffers
            result = structuredClone(value);

        }else{

            // Normalize application objects to data records
            result = {};

            // Preserve enumerable data including legacy prototype fields
            for(const key in value){

                // Define special keys as data without invoking prototype setters
                if(key === "__proto__")

                    // Preserve the field as an own property
                    Object.defineProperty(result, key, {
                        value: snapshot(value[key]), enumerable: true, writable: true, configurable: true
                    });

                else

                    // Isolate nested fields
                    result[key] = snapshot(value[key]);

            }

        }

    }

    // Return result
    return result;

}

/**
 * Compare Two State Values
 *
 * @param next Incoming value
 * @param previous Stored value
 * @param deep Compare child values recursively
 * @returns {boolean}
 */
export function equal(next:unknown, previous:unknown, deep:boolean = true):boolean {

    // Reuse structural sharing and preserve NaN and signed zero semantics
    let result = Object.is(next, previous);

    // Compare only distinct containers
    if(!result && container(next) && container(previous)){

        // Avoid allocating an array of keys for large collections
        if(Array.isArray(next) || Array.isArray(previous)){

            // Require arrays of equal length
            result = Array.isArray(next) && Array.isArray(previous) && next.length === previous.length;

            // Stop at the first changed slot
            for(let index = 0; result && index < next.length; index++)

                // Distinguish holes from explicit undefined
                result = (index in next) === (index in previous) && (
                    deep ? equal(next[index], previous[index]) : Object.is(next[index], previous[index])
                );

        }else if(next instanceof Date || previous instanceof Date){

            // Compare timestamps
            result = next instanceof Date && previous instanceof Date && Object.is(next.getTime(), previous.getTime());

        }else if(next instanceof RegExp || previous instanceof RegExp){

            // Include the complete expression
            result = next instanceof RegExp && previous instanceof RegExp && next.toString() === previous.toString();

        }else if(next instanceof Map || previous instanceof Map){

            // Match map keys without depending on insertion order
            result = next instanceof Map && previous instanceof Map && next.size === previous.size;

            // Visit every matching pair
            if(result)

                // Check values under the same key
                for(const [key, value] of next as Map<unknown, unknown>){

                    // Distinguish missing keys from undefined values
                    result = previous.has(key) && (deep ? equal(value, previous.get(key)) : Object.is(value, previous.get(key)));

                    // Stop on mismatch
                    if(!result)

                        // Skip the remaining entries
                        break;

                }

        }else if(next instanceof Set || previous instanceof Set){

            // Preserve ordered set comparison
            result = next instanceof Set && previous instanceof Set && next.size === previous.size &&
                equal(Array.from(next), Array.from(previous), deep);

        }else if(ArrayBuffer.isView(next) || ArrayBuffer.isView(previous) || next instanceof ArrayBuffer || previous instanceof ArrayBuffer){

            // Read only the represented bytes
            const bytes = (value:Record<string, any>) => value instanceof ArrayBuffer
                ? new Uint8Array(value)
                : new Uint8Array(value.buffer, value.byteOffset, value.byteLength);

            // Match binary type and size
            result = next.constructor === previous.constructor && next.byteLength === previous.byteLength;

            // Compare binary contents without copying the buffers
            if(result){

                // Resolve the left view
                const left = bytes(next);

                // Resolve the right view
                const right = bytes(previous);

                // Stop at the first mismatch
                for(let index = 0; result && index < left.length; index++)

                    // Compare the current byte
                    result = left[index] === right[index];

            }

        }else{

            // Enumerate the current record once
            const keys = Object.keys(next);

            // Require the same number of fields
            result = keys.length === Object.keys(previous).length;

            // Compare own properties until a difference appears
            for(let index = 0; result && index < keys.length; index++){

                // Resolve the field
                const key = keys[index];

                // Compare children by identity for shallow subscriptions
                result = Object.prototype.hasOwnProperty.call(previous, key) && (
                    deep ? equal(next[key], previous[key]) : Object.is(next[key], previous[key])
                );

            }

        }

    }

    // Return result
    return result;

}

/**
 * Resolve An Own Property Path
 *
 * @param state Starting branch
 * @param keys Path segments
 * @returns {any}
 */
export function read(state:StatePage, keys:string[]):any {

    // Start at the supplied root
    let result:any = state;

    // Descend through own fields only
    for(const key of keys){

        // Stop at an absent segment
        if(!container(result) || !Object.prototype.hasOwnProperty.call(result, key)){

            // Preserve missing-path semantics
            result = null;

            // End traversal
            break;

        }

        // Preserve falsy primitives
        result = result[key] ?? null;

    }

    // Return result
    return result;

}
