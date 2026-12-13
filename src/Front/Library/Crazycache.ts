/**
 * Front
 *
 * Front TS Scrips for your Crazy App
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */

/**
 * Dependances
 */
import localforage from "localforage";

/**
 * Cache
 *
 * Methods for manage cache in worker service
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
export default class Crazycache {

    /** Parameters
     ******************************************************
     */

    /** Cache Storage instance */
    private instance:LocalForage;

    /** @param nameReserved  Reserved name of item */
    public nameReserved:Array<string> = [
        "dateCreated", "dateUpdated", "dateLoaded"
    ];

    /**
     * Constructor
     * 
     * @param name Database suffix after the crazy- prefix
     * @param options Storage driver, object store and timestamp preferences
     */
    public constructor(name:string = "crazy-cache", options:CacheOptions = {}){

        // Check the cache name
        if(!name)

            // Reject an empty database name
            throw new Error("Cache name can't be empty !");

        // Open the selected object store
        this.instance = localforage.createInstance({
            name: "crazy-" + name,
            ...(options.storeName ? {storeName: options.storeName} : {}),
            ...(options.driver === "localStorage" ? {driver: localforage.LOCALSTORAGE} : {})
        });

        // Maintain legacy timestamps for caches that use them
        if(options.timestamps !== false){

            // Initialize metadata after the store opens
            this.instance.ready().then(() => this.setDefaultProperties()).catch(error => console.warn(error));

        }

    }

    /** Public Methods
     ******************************************************
     */

    /**
     * Get
     * 
     * Get item in current cache instance
     * 
     * @param key:string
     * @returns {Promise<T|null>}
     */
    public get = async <T = any>(key:string):Promise<T|null> => {

        // Read the stored value
        const result = await this.instance.getItem<T>(key);

        // Return result
        return result;

    }

    /**
     * Set Item
     *
     * @param key Storage key
     * @param value Value to persist
     * @param callback Optional legacy argument
     * @returns {Promise<T>}
     */
    public set = async <T = any>(key:string, value:T, callback?:CallableFunction):Promise<T> => {

        // Persist the supplied value
        const result = await this.instance.setItem(key, value);

        // Return result
        return result;

    }

    /**
     * Remove Item
     *
     * @param key Storage key
     * @returns {Promise<void>}
     */
    public remove = async (key:string):Promise<void> => {

        // Remove the matching entry
        await this.instance.removeItem(key);

    }

    /**
     * Clear Store
     *
     * @returns {Promise<void>}
     */
    public clear = async ():Promise<void> => {

        // Clear this instance's object store
        await this.instance.clear();

    }

    /**
     * Visit Stored Items
     *
     * @param visit Inspect each value and its key
     * @returns {Promise<void>}
     */
    public iterate = async <T>(visit:(value:T, key:string) => void):Promise<void> => {

        // Visit the records in this object store
        await this.instance.iterate<T, void>(visit);

    }

    /** Private methods
     ******************************************************
     */

    /**
     * Set Default Properties
     * 
     * Set Default Propoerties in LocalForage
     * 
     * @returns {void}
     */
    private setDefaultProperties = ():void => {

        // New date
        let date = new Date();

        // Check instance
        if(this.instance)

            // Iteration key
            for(let item of ["dateCreated", "dateUpdated", "dateLoaded"])

                // Set created date and update time
                this.instance.getItem(item).then(async (value) => {

                    // Check if null
                    if(value === null || item == "dateLoaded")

                        // Set current date
                        await this.instance?.setItem(item, date);


                // Catch error
                }).catch((err) => {

                    /* Warning */
                    console.warn(err);

                });

    }

}

/** Storage options for an independently named cache. */
interface CacheOptions {

    /** Override the default driver selection. */
    driver?:"localStorage";

    /** Select a named object store in the cache database. */
    storeName?:string;

    /** Maintain the cache creation, update and load dates by default. */
    timestamps?:boolean;

}
