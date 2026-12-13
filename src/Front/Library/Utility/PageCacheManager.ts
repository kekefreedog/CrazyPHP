/**
 * Utility
 *
 * Front TS Scrips for multiple tasks
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2025 Kévin Zarshenas
 */

/**
 * Dependances
 */
import Crazycache from "../Crazycache";
import Strings from "./Strings";

/**
 * Page Cache Manager
 *
 * Methods for manage page cache using
 * Service Worker CacheStorage or LocalForage
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2025 Kévin Zarshenas
 */
export default class PageCacheManager {

    /** Private parameters
     ******************************************************
     */

    /** Prefix shared by both page stores */
    private readonly _prefix = "page-cache-";

    /** CacheStorage namespace retained across builds */
    private readonly _cacheName = "MyCrazyApp-PageCache";

    /** Storage key for the last completed background purge */
    private readonly _markerKey = "crazy-page-cache-hash";

    /** Backend selected for this manager */
    private readonly _mode:"cache"|"localforage";

    /** Browser cache storage, when accessible */
    private readonly _caches:CacheStorage;

    /** Dedicated fallback store */
    private readonly _store:Crazycache;

    /** Latest build announced by the application */
    private _currentHash:string|null = null;

    /** Sequence number of the latest scheduled build cleanup */
    private _purgeGeneration = 0;

    /** Order mutations so an older cleanup cannot remove a newer write */
    private _mutations:Promise<void> = Promise.resolve();

    /**
     * Constructor
     *
     * @param mode Preferred storage backend
     */
    public constructor(mode:"cache"|"localforage" = "cache"){

        // Probe browser storage only when requested
        if(mode === "cache" && typeof window !== "undefined"){

            // Check whether the browser grants access to CacheStorage
            try{

                // Capture the storage handle for the life of the manager
                this._caches = window.caches;

            }catch{

                // Restricted browser contexts can deny access to the property itself
            }

        }

        // Select the available backend
        this._mode = this._caches 
            ? "cache"
            : "localforage"
        ;

        // Open a private fallback store
        if(this._mode === "localforage"){

            // Report the automatic fallback
            if(mode === "cache")

                // Identify the backend selected for this browser
                console.warn("CacheStorage unavailable, switching to localforage.");

            // Isolate page data from other localforage users
            this._store = new Crazycache("page-cache", {
                storeName: "page_cache",
                timestamps: false
            });

        }

        // Subscribe to build changes in browser contexts
        if(typeof window !== "undefined"){

            // Listen for builds announced after navigation starts
            window.addEventListener("crazyHashChange", event => this._schedulePurge((event as CustomEvent<string>).detail));

            // Schedule cleanup for the build already known at startup
            this._schedulePurge(window.Crazyobject?.hash?.get(false));

        }

    }

    /** Public async parameters
     ******************************************************
     */

    /**
     * Has
     * 
     * Has Page
     * 
     * @param page 
     * @param currentHash 
     * @returns {Promise<boolean>}
     */
    public has = async (page:string, currentHash:string):Promise<boolean> => {

        // Init result
        let result:boolean = false;

        // Check inputs
        if(page && currentHash){

            // If localforage mode
            if(this._mode === "localforage"){

                // Get item
                const data = await this._store.get<CachedPage>(this._prefix + page);

                // Set result
                result = !!data && data.hash === currentHash;

            }else{

                // Open cache
                const cache = await this._caches.open(this._cacheName);

                // Set key
                const key = this._request(page, currentHash);

                // Match cache
                const response = await cache.match(key);

                // Set result
                result = !!response;

            }

        }

        // Return result
        return result;

    }

    /**
     * Get
     * 
     * Get Page
     * 
     * @param page 
     * @returns {Promise<string|null>}
     */
    public get = async (page:string):Promise<string|null> => {

        // Init result
        let result:string|null = null;

        // Check page
        if(page){

            // If localforage mode
            if(this._mode === "localforage"){

                // Get data
                const data = await this._store.get<CachedPage>(this._prefix + page);

                // Set result
                result = data ? data.content : null;

            }else{

                // Open cache
                const cache = await this._caches.open(this._cacheName);

                // Get keys
                const keys = await cache.keys();

                // Find match
                const match = keys.find(req => this._parseKey(req.url)?.name === page);

                // If match
                if(match){

                    // Match response
                    const response = await cache.match(match);

                    // Set result
                    result = response ? await response.text() : null;

                }

            }

        }

        // Return result
        return result;

    }

    /**
     * Set
     * 
     * Set Page
     * 
     * @param page 
     * @param hash 
     * @param content 
     * @returns {Promise<void>}
     */
    public set = async (page:string, hash:string, content:string):Promise<void> => {

        // Check inputs
        if(page && hash && content){

            // Store the page and retire earlier versions after a successful write
            await this._write(page, hash, content, this._currentHash);

        }

    }

    /**
     * Delete
     *
     * @param page Exact page name to remove
     * @returns {Promise<void>}
     */
    public delete = async (page:string):Promise<void> => {

        // Check the page name
        if(page){

            // Order deletion with outstanding writes
            await this._enqueue(async () => {

                // Select the dedicated fallback store
                if(this._mode === "localforage"){

                    // Remove the page by its exact key
                    await this._store.remove(this._prefix + page);

                }else{

                    // Open the page cache
                    const cache = await this._caches.open(this._cacheName);

                    // Remove every version of this page
                    await this._deleteEntries(cache, entry => entry.name === page);

                }

            });

        }

    }

    /**
     * Delete All
     *
     * Clear the selected page store, including retired page cache namespaces.
     * 
     * @returns {Promise<void>}
     */
    public deleteAll = async ():Promise<void> => {

        // Order the reset with outstanding writes
        await this._enqueue(async () => {

            // Select the dedicated fallback store
            if(this._mode === "localforage"){

                // Clear only the page store
                await this._store.clear();

            }else{

                // Remove the active cache and all retired page caches
                await this._deleteCaches(true);

            }

        });

    }

    /**
     * Purge Stale
     *
     * @param currentHash Build to retain
     * @returns Number of stale page entries removed from the active store
     * @returns {Promise<number>}
     */
    public purgeStale = async (currentHash:string):Promise<number> => {

        // Order the purge with page writes
        const result = await this._enqueue(() => this._purgeStale(currentHash));

        // Return the number of removed entries
        return result;

    }

    /**
     * Fetch
     *
     * @param pageUrl Page bundle URL
     * @returns {Promise<string|null>} Script content on a hit or a successful download
     */
    public fetch = async (pageUrl:string):Promise<string|null> => {

        // Prepare result
        let result:string|null = null;

        // Check the bundle URL
        if(pageUrl){

            // Read the bundle filename
            const filename = pageUrl.split("/").pop() || pageUrl;

            // Read the page name
            const page = filename.split(".")[0];

            // Preserve the fallback key used for unversioned scripts
            const hash = Strings.extractHash(pageUrl) || "nohash";

            // Remember which build requested the download
            const requestedBuild = this._currentHash;

            // Try reading the exact version
            try{

                // Select the dedicated fallback store
                if(this._mode === "localforage"){

                    // Read the page record
                    const cached = await this._store.get<CachedPage>(this._prefix + page);

                    // Use the record only for the requested version
                    if(cached?.hash === hash)

                        // Read the cached script
                        result = cached.content;

                }else{

                    // Open the page cache
                    const cache = await this._caches.open(this._cacheName);

                    // Match both the page name and hash
                    const cached = await cache.match(this._request(page, hash));

                    // Check for a cache hit
                    if(cached){

                        // Report the cache hit
                        console.log(`✅ Using cached ${page}@${hash}`);

                        // Read the cached script
                        result = await cached.text();

                    }else{

                        // Report the cache miss
                        console.log(`🌐 Fetching fresh ${page}@${hash}`);

                    }

                }

            }catch(error){

                // Fall through to the download when storage is unavailable
                console.warn("Could not read the page cache", error);

            }

            // Download missing scripts
            if(result === null){

                // Fetch the requested bundle
                const response = await fetch(pageUrl);

                // Accept only successful responses
                if(response.ok){

                    // Preserve response metadata for CacheStorage
                    const cached = this._mode === "cache" ? response.clone() : undefined;

                    // Read the script independently of the cache write
                    result = await response.text();

                    // Store the successful response
                    await this._write(page, hash, result, requestedBuild, cached);

                }else{

                    // Report failed downloads to the loader
                    console.warn(`Failed to fetch ${pageUrl}`);

                }

            }

        }

        // Return result
        return result;

    }

    /** Public parameters
     ******************************************************
     */

    /**
     * Get Mode
     * 
     * Return current backend mode used by the cache manager
     * 
     * @returns {'cache'|'localforage'}
     */
    public getMode = ():'cache'|'localforage' => {

        // Return current mode
        return this._mode;

    }

    /** Private Methods
     ******************************************************
     */

    /**
     * Build Request
     *
     * Anchor the cache key at the origin on every route.
     * 
     * @param page
     * @param hash
     * @returns {Request}
     */
    private _request(page:string, hash:string):Request {

        // Prepare the canonical page request
        const result = new Request(new URL(`/${this._prefix}${page}-${hash}`, window.location.origin));

        // Return result
        return result;

    }

    /**
     * Parse Key
     *
     * Legacy relative requests can occur under nested routes. Match their entire
     * final path segment. Localforage keeps its hash in the record instead.
     * 
     * @param key
     * @param storedHash
     * @returns {PageVersion|null}
     */
    private _parseKey(key:string, storedHash?:string):PageVersion|null {

        // Prepare result
        let result:PageVersion|null = null;

        // Extract the pathname without the query string or fragment
        const path = storedHash === undefined ? new URL(key, window.location.href).pathname : key;

        // Match a versioned key or the exact legacy unversioned sentinel
        const match = storedHash === undefined
            ? /\/page-cache-([A-Za-z0-9_]+)-([a-f0-9]{6,}|nohash)$/.exec(path)
            : /^page-cache-([A-Za-z0-9_]+)$/.exec(path)
        ;

        // Check the key format
        if(match)

            // Recover the exact page identity
            result = {name: match[1], hash: storedHash ?? match[2]};

        // Return result
        return result;

    }

    /**
     * Enqueue Mutation
     *
     * Serialize read-modify-write operations without locking cache hits or downloads.
     * 
     * @returns {Promise<T>}
     */
    private _enqueue<T>(operation:() => Promise<T>):Promise<T> {

        // Start after earlier mutations have settled
        const result = this._mutations.then(operation);

        // Keep subsequent mutations runnable even if this one fails
        this._mutations = result.then(() => undefined, () => undefined);

        // Return this operation's outcome
        return result;

    }

    /**
     * Write Page
     *
     * Publish a new version before pruning its predecessors. A quota failure
     * gets one retry after stale pages have been removed.
     * 
     * @param page
     * @param hash
     * @param content
     * @param requestedBuild
     * @param response
     * @returns {Promise<void>}
     */
    private async _write(page:string, hash:string, content:string, requestedBuild:string|null, response?:Response):Promise<void> {

        // Isolate storage errors from script loading
        try{

            // Keep the write and its cleanup together
            await this._enqueue(async () => {

                // Skip an obsolete download if the application has switched builds
                if(requestedBuild === this._currentHash || hash === this._currentHash){

                    // Open CacheStorage only for the selected backend
                    const cache = this._mode === "cache" ? await this._caches.open(this._cacheName) : null;

                    // Prepare a fresh response body for each write attempt
                    const write = () => cache
                        ? cache.put(this._request(page, hash), response?.clone() ?? new Response(content, {
                            headers: {"Content-Type": "text/html; charset=utf-8"},
                        }))
                        : this._store.set(this._prefix + page, {hash, content})
                    ;

                    // Attempt the write before removing any old version
                    try{

                        // Publish the page
                        await write();

                    }catch(error){

                        // Identify quota failures including the legacy DOM code
                        if((error as Error)?.name === "QuotaExceededError" || (error instanceof DOMException && error.code === 22)){

                            // Attempt reclamation before retrying the write
                            try{

                                // Reclaim stale pages for the current build
                                await this._purgeStale(this._currentHash ?? hash);

                            }catch(purgeError){

                                // Report incomplete reclamation and still allow the single retry
                                console.warn("Could not reclaim page cache storage", purgeError);

                            }

                            // Retry the same write once
                            await write();

                        }else{

                            // Report other storage failures without a retry
                            throw error;

                        }

                    }

                    // Retire old versions only after the new response is available
                    if(cache)

                        // Keep sibling pages and the newly published version
                        await this._deleteEntries(cache, entry => entry.name === page && entry.hash !== hash);

                }

            });

        }catch(error){

            // Allow the caller to use the downloaded script without caching it
            console.warn("Could not update the page cache", error);

        }

    }

    /**
     * Delete Entries
     *
     * @param cache
     * @param matches
     * @returns {Promise<number>} Number of matching requests actually removed
     */
    private async _deleteEntries(cache:Cache, matches:(entry:PageVersion) => boolean):Promise<number> {

        // Prepare result
        let result = 0;

        // Inspect the cached requests
        for(const request of await cache.keys()){

            // Recover the page name and build from the pathname
            const entry = this._parseKey(request.url);

            // Delete only identified pages selected by the caller
            if(entry && matches(entry) && await cache.delete(request))

                // Count a successful deletion
                result++;

        }

        // Return result
        return result;

    }

    /**
     * Delete Caches
     *
     * @param includeCurrent Also delete the active namespace during an explicit reset
     * @returns {Promise<void>}
     */
    private async _deleteCaches(includeCurrent:boolean):Promise<void> {

        // Inspect existing cache namespaces
        for(const name of await this._caches.keys()){

            // Select the requested page cache namespaces
            if(name.startsWith(this._cacheName) && (includeCurrent || name !== this._cacheName))

                // Remove the entire retired cache
                await this._caches.delete(name);

        }

    }

    /**
     * Purge Stale Entries
     *
     * Run inside the current mutation, including during quota recovery
     * 
     * @param currentHash
     * @returns {Promise<number>}
     */
    private async _purgeStale(currentHash:string):Promise<number> {

        // Prepare result
        let result = 0;

        // Select the dedicated fallback store
        if(this._mode === "localforage"){

            // Collect keys before deleting so iteration visits every record
            const stale:string[] = [];

            // Inspect the hash stored alongside each script
            await this._store.iterate<CachedPage>((record, key) => {

                // Recognize an exact page key
                const entry = this._parseKey(key, record.hash);

                // Select other builds
                if(entry && entry.hash !== currentHash)

                    // Remember this stale page
                    stale.push(key);

            });

            // Delete the selected pages
            for(const key of stale){

                // Remove the record
                await this._store.remove(key);

                // Count a successful deletion
                result++;

            }

        }else{

            // Open the active page cache
            const cache = await this._caches.open(this._cacheName);

            // Count stale versions removed from the active cache
            result = await this._deleteEntries(cache, entry => entry.hash !== currentHash);

            // Retire obsolete page cache namespaces
            await this._deleteCaches(false);

        }

        // Return result
        return result;

    }

    /**
     * Schedule Purge
     *
     * Coalesce superseded builds and remember a hash only after cleanup succeeds.
     * 
     * @param hash
     * @returns {void}
     */
    private _schedulePurge(hash:string|null|undefined):void {

        // Accept a newly observed build
        if(hash && hash !== this._currentHash){

            // Update the target immediately so older downloads can recognize it
            this._currentHash = hash;

            // Distinguish a rollback from an older callback for the same hash
            const generation = ++this._purgeGeneration;

            // Defer cleanup until the browser has yielded
            const run = () => this._enqueue(async () => {

                // Skip a build superseded before its cleanup started
                if(generation === this._purgeGeneration){

                    // Prepare the last completed build from an earlier session
                    let previous:string|null = null;

                    // Consult the startup marker before any intervening build can write pages
                    if(generation === 1){

                        // Read the marker without requiring access to browser storage
                        try{

                            // Load the last completed background purge
                            previous = window.localStorage.getItem(this._markerKey);

                        }catch{

                            // A browser with restricted storage can still purge this session
                        }

                    }

                    // Check whether this build still needs a purge
                    if(previous !== hash){

                        // Remove stale page versions
                        await this._purgeStale(hash);

                        // Persist success for subsequent navigations and reloads
                        try{

                            // Update the browser marker
                            window.localStorage.setItem(this._markerKey, hash);

                        }catch{

                            // The completed purge is still remembered for this session
                        }

                    }

                }

            }).catch(error => console.warn("Could not purge the page cache", error));

            // Prefer idle time when the browser supports it
            if(typeof window.requestIdleCallback === "function"){

                // Schedule the pending build cleanup
                window.requestIdleCallback(run);

            }else{

                // Yield the current navigation before cleanup
                window.setTimeout(run, 0);

            }

        }

    }

}

/** Interfaces
 ******************************************************
 */

/** Parsed page version in either backend */
interface PageVersion {
    name:string;
    hash:string;
}

/** Page data stored in localforage */
interface CachedPage {
    hash:string;
    content:string;
}
