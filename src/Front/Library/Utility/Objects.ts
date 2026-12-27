/**
 * Utility
 *
 * Front TS Scrips for multiple tasks
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */

/**
 * Dependances
 */
import Arrays from "./Arrays";

/**
 * Arrays
 *
 * Methods for manage arrays
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
export default class Objects {

    /** Public static methods
     ******************************************************
     */

    /**
     * Array Filter
     * 
     * @param obj Input object
     * @param separator Separator to nested (default ".")
     * @return any
     */
    public static convertToNestedObject = (obj:Object, separator:string = '.'):any => {

        // Declare result
        const result = {};
    
        // Iteration obj
        for(const key in obj){

            // Check has key
            if (obj.hasOwnProperty(key)) {

                // Check include separator
                if(key.includes(separator)){

                    // Set key
                    const keys = key.split(separator);

                    // Set current
                    let current = result;
    
                    // Iteration keys
                    for(let i = 0; i < keys.length; i++){

                        // Check key
                        if (i === keys.length - 1)

                            // Set current
                            current[keys[i]] = obj[key];

                        else {

                            // Set current
                            current[keys[i]] = current[keys[i]] || {};

                            // Update current
                            current = current[keys[i]];

                        }

                    }

                }else
                // Check if object    
                if (typeof obj[key] === 'object' && obj[key] !== null)

                    // Set result
                    result[key] = this.convertToNestedObject(obj[key], separator);

                // Set result
                else result[key] = obj[key];

            }

        }
    
        // Return result
        return result;
        
    }

    /**
     * Flatten
     * 
     * Convert nested structure to a flat structure with separator
     * 
     * @param obj - The object to flatten
     * @param prefix - The prefix for keys (default is an empty string)
     * @param separator - The separator used between keys (default is ".")
     * @returns A flattened object
     */
    public static flatten = (
        obj: Record<string, any> = {}, 
        prefix: string = '', 
        separator: string = '.'
    ): Record<string, any> => {

        const result: Record<string, any> = {};

        for (const [key, value] of Object.entries(obj)) {
            const newKey = prefix ? `${prefix}${separator}${key}` : key;

            if (typeof value === 'object' && value !== null && !Array.isArray(value)) {
                Object.assign(result, Objects.flatten(value, newKey, separator));
            } else {
                result[newKey] = value;
            }
        }

        return result;

    }
    
    /**
     * Unflatten
     *
     * Expand literal keys without following inherited properties or invoking prototype setters.
     *
     * @param obj Flat own-property collection
     * @param separator Separator used in the keys, defaulting to a dot
     * @returns Nested objects preserving ordinary prototypes and literal property names
     */
    public static unflatten = (
        obj:Record<string, any> = {},
        separator:string = "."
    ):Record<string, any> => {

        // Prepare result using the established plain-object contract.
        const result:Record<string, any> = {};

        // Read only explicit entries from the supplied collection.
        for(const [key, value] of Object.entries(obj)){

            // Split the literal path into property names.
            const parts = key.split(separator);

            // Start each entry at the newly created root.
            let node = result;

            // Descend through this entry's own branches only.
            for(let index = 0; index < parts.length; index++){

                // Read the current literal property name.
                const part = parts[index];

                // Store leaves without invoking the inherited __proto__ setter.
                if(index === parts.length - 1){

                    // Preserve enumerable, writable and configurable data properties.
                    Object.defineProperty(node, part, {
                        value,
                        enumerable: true,
                        writable: true,
                        configurable: true,
                    });

                }else{

                    // Inspect only an existing own data property, never an inherited branch or getter.
                    const child = Object.getOwnPropertyDescriptor(node, part)?.value;

                    // Create an own branch when no usable object was explicitly stored here.
                    if(child === null || typeof child !== "object"){

                        // Treat constructor and __proto__ as ordinary local property names.
                        Object.defineProperty(node, part, {
                            value: {},
                            enumerable: true,
                            writable: true,
                            configurable: true,
                        });

                    }

                    // Follow the own branch rather than a shared JavaScript prototype.
                    node = node[part];

                }

            }

        }

        // Return result.
        return result;

    }

    /**
     * Deep merge
     * 
     * Deeply merge multiple objects.
     * 
     * @param createIfNotExists - Whether to create a new entry if the key does not exist in the merged object
     * @param inputs - All objects to merge
     * @returns The merged object
     */
    public static deepMergeOld = (
        createIfNotExists: boolean = false,
        ...inputs: Array<Record<string, any>>
    ): Record<string, any> => {

        // Base object to start merging into
        const merged: Record<string, any> = {};

        // Iterate over each input object
        for (const obj of inputs) {
            for (const [key, value] of Object.entries(obj)) {
                if (typeof value === 'object' && !Array.isArray(value) && value !== null) {
                    // If the value is an object and the key exists in the merged object, merge them recursively
                    merged[key] = Objects.deepMerge(createIfNotExists, merged[key] || {}, value);
                } else {
                    // Handle createIfNotExists flag
                    if (createIfNotExists && merged[key] !== undefined) {
                        merged[key] = Array.isArray(merged[key])
                            ? [...merged[key], value] 
                            : [merged[key], value];
                    } else {
                        // Otherwise, assign the value directly
                        merged[key] = value;
                    }
                }
            }
        }

        return merged;
    }

    /**
     * Deep Merge Alt
     * 
     * Deeply merge multiple objects.
     * 
     * @param createIfNotExists - Whether to create a new entry if the key does not exist in the merged object
     * @param inputs - All objects to merge
     * @returns The merged object
     */
    public static deepMerge = (createIfNotExists:boolean, ...inputs:any[]):any => {

        // Preserve the existing rule for missing primitive values
        const result = inputs.reduce((target, source) => Objects._merge(
            target, source, createIfNotExists,
            (previous, next) => createIfNotExists || previous !== undefined ? next : previous
        ), {});

        // Return result
        return result;

    };

    /**
     * Merge Owned Fields
     *
     * @param target Current destination
     * @param source Incoming value
     * @param createIfNotExists Recursively initialize new fields
     * @param combine Resolve primitive values
     * @returns {any}
     */
    private static _merge(
        target:any, source:any, createIfNotExists:boolean, combine:(previous:any, next:any) => any
    ):any {

        // Keep the destination for absent sources
        let result = target;

        // Merge array elements by index
        if(Array.isArray(source)){

            // Preserve an existing array
            result = Array.isArray(target) ? target : [];

            // Visit populated indices
            source.forEach((item, index) => {

                // Skip inherited array entries
                if(Object.hasOwn(source, index)){

                    // Resolve only the destination's own element
                    const previous = Object.getOwnPropertyDescriptor(result, index)?.value;

                    // Store the merged element
                    Objects._setOwnValue(result, index, Objects._merge(previous, item, createIfNotExists, combine));

                }

            });

        }else if(source !== null && typeof source === "object"){

            // Preserve an existing object
            result = target !== null && typeof target === "object" && !Array.isArray(target) ? target : {};

            // Visit the source's enumerable fields
            for(const key of Object.keys(source)){

                // Avoid inherited values and destination getters
                const previous = Object.getOwnPropertyDescriptor(result, key)?.value;

                // Preserve direct insertion when recursive initialization is disabled
                const next = previous === undefined && !createIfNotExists
                    ? source[key]
                    : Objects._merge(previous, source[key], createIfNotExists, combine);

                // Store the result as an own field
                Objects._setOwnValue(result, key, next);

            }

        }else if(source !== null && source !== undefined){

            // Apply the caller's primitive merge rule
            result = combine(target, source);

        }

        // Return result
        return result;

    }

    /**
     * Deep merge with separator
     * 
     * Deeply merge multiple objects with an optional separator for string values.
     * 
     * @param createIfNotExists - Whether to create a new entry if the key does not exist in the merged object
     * @param separator - String used to concatenate values for the same key
     * @param inputs - All objects to merge
     * @returns The merged object
     */
    public static deepMergeWithSeparator = (createIfNotExists:boolean, separator:string, ...inputs:any[]):any => {

        // Join only pairs of string values
        const result = inputs.reduce((target, source) => Objects._merge(
            target, source, createIfNotExists,
            (previous, next) => typeof previous === "string" && typeof next === "string"
                ? previous + separator + next
                : next
        ), {});

        // Return result
        return result;

    };

    /**
     * Sort By Key 
     * 
     * @param input 
     * @param orderKey 
     * @param maxOrder 
     * @returns {Record<string, Item>}
     */
    public static sortByKey = (
        input: Record<string, Item>, 
        orderKey: string = 'order', 
    ): Record<string, Item> => {
        // Convert the object to an array of key-value pairs
        const entries = Object.entries(input);

        // Filter, handle missing `orderKey`, and sort based on the specified `orderKey` property
        const sortedEntries = entries
            .filter(([, value]) => typeof value[orderKey] === 'number' && value[orderKey] > 0)
            .sort(([, a], [, b]) => a[orderKey] - b[orderKey]);

        // Convert the sorted array back to an object
        const sortedObject: Record<string, Item> = {};
        for (const [key, value] of sortedEntries) {
            sortedObject[key] = value;
        }

        return sortedObject;
    }

    /**
     * Set Value
     * 
     * Set Value into object
     * 
     * @param obj 
     * @param path 
     * @param value 
     */
    public static setValue =(
      obj:UnknownObject,
      path:string|string[],
      value:any,
      separator:null|string = "."
    ):void => {

        // Check path
        if(!Array.isArray(path))

            // Set path
            path = separator 
                ? path.split(separator)
                : [path]
            ;

        // Start at the supplied root
        let current = obj;

        // Follow only data properties owned by the current object
        for(const [index, key] of path.entries()){

            // Write the final value
            if(index === path.length - 1){

                // Store literal names without invoking inherited setters
                Objects._setOwnValue(current, key, value);

            }else{

                // Inspect the branch without calling getters
                let child = Object.getOwnPropertyDescriptor(current, key)?.value;

                // Replace missing or scalar branches
                if(child === null || typeof child !== "object"){

                    // Allocate a branch for this object only
                    child = {};

                    // Bypass inherited setters
                    Objects._setOwnValue(current, key, child);

                }

                // Continue through the local branch
                current = child;

            }

        }

    }

    /**
     * Write An Own Data Property
     *
     * @param target Destination object or array
     * @param key Field name or array index
     * @param value New field value
     * @returns {void}
     */
    private static _setOwnValue(target:object, key:string|number, value:unknown):void {

        // Preserve existing data flags, including array length
        const field = Object.getOwnPropertyDescriptor(target, key);

        // Respect read-only data properties
        if(field?.writable === false)

            // Reject the write as a strict assignment would
            throw new TypeError("Cannot write a read-only property");

        // Define data directly without invoking setters
        Object.defineProperty(target, key, field?.writable
            ? {value}
            : {value, writable:true, enumerable:true, configurable:true}
        );

    }

    /**
     * Equals 
     * 
     * Check if two array are equals
     * 
     * @param value1
     * @param value2
     * @returns {boolean}
     */
    public static equal = (value1:any, value2:any):boolean => {

        // Return eqal from array
        return Arrays.equal(value1, value2);

    }

    /**
     * Difference
     * 
     * Get object that represents difference between multiple objects
     * 
     * @param objects:any[]
     * @returns {any}
     */
    public static difference(onlyUpdated:boolean = false, ...objects:any[]):any {

        // Initialize the final result.
        let result:any = {};

        // Check that at least two objects were provided.
        if(objects.length >= 2) {

            // Recursive function used to compare values.
            const diff = (values:any[], exists:boolean[]):any => {

                // Initialize the result for the current level.
                let currentResult:any = {};

                // Check whether at least one value is an object.
                let hasObject = false;

                // Check whether at least one value is an array.
                let hasArray = false;

                // Check whether all values are equal.
                let allEqual = true;

                // Compare every value against the first value.
                for(let i = 1; i < values.length; i++){

                    // Compare the current value with the first value.
                    if(
                        JSON.stringify(values[i]) !==
                        JSON.stringify(values[0])
                    ) {
                        
                        // At least one value is different.
                        allEqual = false;

                    }

                }

                // Check every value to determine its type.
                for(const value of values) {

                    // Check if the value is an object.
                    if(
                        value !== null &&
                        typeof value === "object" &&
                        !Array.isArray(value)
                    ) {

                        // At least one object exists.
                        hasObject = true;

                    }

                    // Check if the value is an array.
                    if(Array.isArray(value)) {

                        // At least one array exists.
                        hasArray = true;

                    }

                }

                // If all values are equal, there is no difference.
                if(allEqual) {

                    // Keep the current result empty.

                // If at least one value is an object, compare its properties.
                } else if(hasObject) {

                    // Create a set containing every property name.
                    const keys = new Set<string>();

                    // Iterate through all values.
                    for(const value of values) {

                        // Only inspect objects.
                        if(
                            value !== null &&
                            typeof value === "object" &&
                            !Array.isArray(value)
                        ) {

                            // Add all properties to the set.
                            Object.keys(value).forEach(key => {

                                // Add the property.
                                keys.add(key);

                            });

                        }

                    }

                    // Compare every property.
                    for(const key of keys) {

                        // Get the value of this property from every object.
                        const childValues = values.map(value => {

                            // Return the property when the value is an object.
                            if(
                                value !== null &&
                                typeof value === "object" &&
                                !Array.isArray(value)
                            ) {
                            
                                return value[key];

                            }

                            // Return undefined when the value is not an object.
                            return undefined;

                        });

                        // Determine whether the property exists in each object.
                        const childExists = values.map(value => {

                            // Check whether the value is an object.
                            if(
                                value !== null &&
                                typeof value === "object" &&
                                !Array.isArray(value)
                            ) {

                                // Check whether the property actually exists.
                                return Object.prototype.hasOwnProperty.call(
                                    value,
                                    key
                                );

                            }

                            // Property does not exist.
                            return false;

                        });

                        // Check if the property exists in the latest object.
                        const existsInLatest =
                            childExists[childExists.length - 1];

                        // Check if the property existed in a previous object.
                        const existedBefore =
                            childExists
                                .slice(0, -1)
                                .some(exists => exists);

                        // Skip new properties when only updated values
                        // are requested.
                        if(
                            onlyUpdated &&
                            existsInLatest &&
                            !existedBefore
                        ) {

                            // Do not include the new property.
                            continue;

                        }

                        // Recursively calculate the difference.
                        const childDiff = diff(
                            childValues,
                            childExists
                        );

                        // Add the difference if one was found.
                        if(
                            childDiff !== undefined &&
                            (
                                typeof childDiff !== "object" ||
                                childDiff === null ||
                                Object.keys(childDiff).length > 0
                            )
                        ) {

                            // Set current.
                            currentResult[key] = childDiff;

                        }

                        // Explicitly keep deleted properties.
                        if(
                            existedBefore &&
                            !existsInLatest
                        ) {

                            // Set the deleted value to undefined.
                            currentResult[key] = undefined;

                        }

                    }

                } else
                // If at least one value is an array, keep the latest array value.
                if(hasArray) {

                    // Store the latest value.
                    currentResult = values[values.length - 1];

                // Otherwise, the values are primitive values.
                } else {

                    // Store the latest value.
                    currentResult = values[values.length - 1];

                }

                // Return the result of this recursive level.
                return currentResult;

            };

            // Calculate the complete difference.
            result = diff(
                objects,
                objects.map(() => true)
            );

        }

        // Return the result.
        return result;
        
    }

    /**
     * Map Headers
     * 
     * @param headers
     * @param row 
     * @returns {Record<T[number], any}
     */
    public static mapHeaders = <T extends readonly string[]>(headers: T,row: Record<number, any>): Record<T[number], any> => {
    
        // Return result
        return Object.fromEntries(
            Object.entries(row).map(([key, value]) => [headers[Number(key)], value])
        ) as Record<T[number], any>;

    }

    /**
     * Sort Key
     * 
     * @param obj 
     * @param asc 
     * @returns 
     */
    public static sortKey = <T>(obj:Record<string,T>, asc:boolean = true):Record<string,T> => {

        // Set entries
        const entries = Object.entries(obj);

        // Set sort
        entries.sort((a, b) => (a[0] > b[0] ? (asc ? 1 : -1) : (asc ? -1 : 1)));

        // Set result
        const result: Record<string, T> = {};

        // Iteration entires
        for (let i = 0; i < entries.length; i++) {

            // Set key value
            const [key, value] = entries[i];

            // Set result
            result[key] = value;

        }

        // Return result
        return result;

    }

    /**
     * Keys Prefix
     * 
     * @param obj 
     * @param prefix 
     * @param level 
     * @param currentLevel 
     * @returns {Record<string,unknown>}
     */
    public static keysPrefix = (
        obj:Record<string,unknown>,
        prefix:string,
        level:number = 1,
        currentLevel:number = 1
    ):Record<string, unknown> => Object.fromEntries(

        // Map of obj
        Object.entries(obj).map(([key, value]) => {

            // New key
            const newKey = currentLevel === level
                ? `${prefix}${key}`
                : key
            ;

            // New value
            const newValue = 
                value !== null &&
                typeof value === "object" &&
                !Array.isArray(value)
                    ? this.keysPrefix(
                          value as Record<string, unknown>,
                          prefix,
                          level,
                          currentLevel + 1
                      )
                    : value
            ;

            // Return
            return [newKey, newValue];

        })
        
    );
    
}

export type UnknownObject = Record<string, any>;

interface Item {
    [key: string]: any;
}