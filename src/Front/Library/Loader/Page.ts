/**
 * Loader
 *
 * Front TS Scrips for load elements
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */

/**
 * Dependances
 */
import {default as LoaderScript} from './../Loader/Script';
import PageCacheManager from '../Utility/PageCacheManager';
import Crazyrequest from './../Crazyrequest';
import Crazycolor from '../Crazycolor';
import Cookie from '../Utility/Cookie';
import Crazyurl from '../Crazyurl';
import DomRoot from '../Dom/Root';
import State from '../State';

/**
 * Crazy Page Loader
 *
 * Methods for load a page
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
export default class Page {

    /** Private statis parameters 
     ******************************************************
     */

    /** @param cache */
    private static cache:PageCacheManager;

    /** @var _redirected Expected cancellation after a response redirects the page */
    private static readonly _redirected = Symbol("Page redirected");

    /**
     * Constructor
     * 
     * @param options:LoaderPageOptions Options with all page details
     */
    public constructor(options:LoaderPageOptions){

        // Load page detail
        return Page.loadPageDetail(options)
            .then(
                // Load Pre Action
                Page.loadPreAction
            )
            .then(
                // Load Pre Action
                Page.loadUrl
            )
            .then(
                // Open New Tab (if needed)
                Page.openNewTab
            )
            .then(
                // Load Page Cache Manager
                Page.loadPageCacheManager
            )
            .then(
                // Load Script
                Page.loadScript
            )
            .then(
                // Load page State
                Page.loadPageState
            )
            .then(
                // Update the URL only after accepting the page state
                Page.updateUrl
            )
            .then(
                // Update Title
                Page.updateTitle
            )
            .then(
                // Clean Potential Exisiting Partials
                Page.cleanPotentialExisitingPartials
            )
            .then(
                // Load Style
                Page.loadStyle
            )
            .then(
                // Load Content
                Page.loadContent
            )
            .then(
                // Load Content
                Page.registerInHistory
            )
            .then(
                (options:LoaderPageOptions) => {
                    // Check ready state
                    // Page loading from back
                    if(document.readyState !== 'loading') {
                        // Load Content
                        Page.applyColorSchema(options)
                            .then(
                                // Scan Partials
                                Page.scanPartials
                            )
                            .then(
                                // Scan Partials
                                Page.loadOnReadyScript
                            )
                            .then(
                                // Load Post Action
                                Page.loadPostAction
                            )
                            .then(
                                // Set current page
                                Page.setCurrentPage
                            ).catch(
                                Page.catchError
                            );
                    // Page loading from front
                    }else{
                        // Event listener
                        document.addEventListener('DOMContentLoaded', () => {
                            // Load Content
                            Page.applyColorSchema(options)
                                .then(
                                    // Scan Partials
                                    Page.scanPartials
                                )
                                .then(
                                    // Scan Partials
                                    Page.loadOnReadyScript
                                )
                                .then(
                                    // Load Post Action
                                    Page.loadPostAction
                                )
                                .then(
                                    // Set current page
                                    Page.setCurrentPage
                                ).catch(
                                    Page.catchError
                                );
                        });
                    }

                }
            ).catch(
                Page.catchError
            );

    }

    /** Public methods 
     ******************************************************
     */

    /**
     * Load Page Detail
     * 
     * Load Detail of the page
     * Return an object following this schema 
     *  {
     *      pageName:string
     *      pageUrl:string
     *      instance:Page
     *      content:
     *      style:
     *      preAction:callable
     *      postAction:callable
     *      
     *  }
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static loadPageDetail = async(options:LoaderPageOptions):Promise<LoaderPageOptions> => {

        // Let keys
        let keys:Array<keyof LoadPageOptionsStatus> = ["isCurrentPage", "hasState", "scriptRegistered", "urlLoaded", "preActionExecuted", "urlUpdated", "titleUpdated", "styleLoaded", "contentLoaded", "onReadyExecuted", "historyRegistered","postActionExecuted","hasColor"];

        // Prepare options
        for(let currentKey of keys){

            // Check key is in options status
            if(options.status !== undefined && options.status !== null && currentKey in options.status)

                // Continue
                continue;
            
            // Set status
            options = Page.setStatus(options, currentKey, false);

        }

        // Return options
        return options;

    }

    /**
     * Load Pre Action
     * 
     * Execute custom pre actions
     * 
     * > Executed only the first time that the page is loaded
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static loadPreAction = async(options:LoaderPageOptions):Promise<LoaderPageOptions> =>  {

        // Check status
        if(options.status?.preActionExecuted === true)

            // Stop function
            return options;

        // Get global pre action
        let globalPreAction = Page.getGlobalPreAction();

        // Check globalPreAction
        if(globalPreAction !== null)

            // Call preaction
            options = globalPreAction(options);

        // Check if preAction is callable
        if(typeof options.preAction === "function")

            // Call preaction
            options = options.preAction(options);

        // Set status
        options = Page.setStatus(options, "preActionExecuted", true);

        // Return options
        return options;

    }

    /**
     * Load Page Cache Manager
     *
     * @param options Page navigation options
     * @returns The same navigation options
     */
    public static loadPageCacheManager = async (options:LoaderPageOptions):Promise<LoaderPageOptions> => {

        // Prepare result
        const result = options;

        // Initialize the shared cache on first navigation
        if(!this.cache)

            // Reuse this manager for subsequent navigations
            this.cache = new PageCacheManager();

        // Return result
        return result;

    }

    /**
     * Load Script
     * 
     * Load Js scripts of the page
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static loadScript = async (options:LoaderPageOptions):Promise<LoaderPageOptions> => {

        // Prepare result
        let result = options;

        // Check status
        if(result.status?.scriptRegistered === false && result.name){

            // Get hash
            const hash = window.Crazyobject.hash.get();

            // Set url
            const url = `/dist/page/app/${result.name}.${hash}.js`;

            // Track whether the cached script loaded successfully
            let loaded = false;

            // Track the temporary script URL for cleanup
            let blobUrl:string|undefined;

            // Try loading the script through the cache manager
            try{

                // Read the requested script
                const content = await this.cache.fetch(url);

                // Execute an available script
                if(content){

                    // Create the temporary script URL
                    blobUrl = URL.createObjectURL(new Blob([content], {type: "text/javascript"}));

                    // Load the cached script
                    await LoaderScript.load(blobUrl, result.name, true);

                    // Record the successful load
                    loaded = true;

                }

            }catch(error){

                // Check whether a failed blob script was inserted
                if(blobUrl){

                    // Find the element that would prevent a direct retry
                    const element = window.document.getElementById(`script-${result.name}`);

                    // Remove only this failed blob script
                    if(element?.getAttribute("src") === blobUrl)

                        // Allow the direct loader to insert its script
                        element.remove();

                }

                // Report the failure before the direct script load
                console.warn("Could not load the cached page script", error);

            }finally{

                // Release the temporary URL on success or failure
                if(blobUrl)

                    // Revoke the object URL
                    URL.revokeObjectURL(blobUrl);

            }

            // Fall back when there is no usable cached script
            if(!loaded)

                // Load the original URL directly
                await LoaderScript.load(url, result.name, true);

            // Get registered
            const registered = window.Crazyobject.registerPage.getRegistered(result.name);

            // Check html
            if(registered !== null && "classReference" in registered && "html" in registered?.classReference && registered?.classReference.html){

                // Set html in options
                result.content = registered?.classReference.html;

            }

            // Check the registered stylesheet
            if(registered !== null && "classReference" in registered && "css" in registered?.classReference && registered?.classReference.css && "default" in registered?.classReference.css && typeof registered?.classReference.css.default === "string"){

                // Set the page style
                result.style = registered?.classReference.css.default
                    .toString()
                    .replace(/\r?\n|\r/g, "")               // Remove end of line
                    .replace(/\/\*[\s\S]*?\*\//g, "")       // Remove /* Comment */
                ;

            }

            // Set script loaded
            result.scriptLoaded = registered?.classReference;

            // Set options
            result = this.setStatus(result, "scriptRegistered", true);

        }

        // Return options
        return result;

    }

    /**
     * Load Url
     * 
     * Load url from name and arguments
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static loadUrl = async(options:LoaderPageOptions):Promise<LoaderPageOptions> => {

        // Prepare result
        let result = options;

        // Resolve the initial server-rendered page URL
        if(result.status?.urlLoaded === true){

            // Preserve an explicitly supplied URL
            if(!result.url)

                // Read the current page URL
                result.url = new URL(Crazyurl.get(true));

        }else 
        // If not url    
        if(!result.url){

            // Prepare the internal route query
            const query = {
                filters: { name: result.name },
                options: { arguments: result.arguments ?? {} }
            };

            // Prepare the route request
            const request = new Crazyrequest("/api/v2/Router/filter", {
                method: "GET",
                from: "internal",
                ignoreHash: true,
                cache: false,
            });

            // Fetch the named route
            const response = await request.fetch(query);

            // Validate the resolved route
            if(
                response &&
                Array.isArray(response.results) &&
                response.results.length === 1 &&
                typeof response.results[0].path === "string"
            ){

                // Parse the backend route without trusting its proxy hostname
                const routeUrl = new URL(response.results[0].path, window.location.href);

                // Keep named application routes on the browser origin
                const pageUrl = new URL(window.location.origin);

                // Preserve the route pathname
                pageUrl.pathname = routeUrl.pathname;

                // Preserve the route query
                pageUrl.search = routeUrl.search;

                // Preserve the route fragment
                pageUrl.hash = routeUrl.hash;

                // Set the resolved application URL
                result.url = pageUrl;

                // Check the optional route state
                if(response.results[0].state && Object.keys(response.results[0].state).length){

                    // Preserve the returned state
                    result.state = response.results[0].state;

                    // Mark the state as available
                    result = Page.setStatus(result, "hasState", true);

                }

            }else{

                // Reject an unknown route
                throw new Error(`No page corresponding to "${result.name}" in the router collection`);

            }

            // Mark the URL as resolved
            result = Page.setStatus(result, "urlLoaded", true);

        }

        // Return result
        return result;

    }

    /**
     * Open New Tab
     * 
     * Open new tab if needed
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static openNewTab = async(options:LoaderPageOptions):Promise<LoaderPageOptions> => {

        // Prepare result
        const result = options;

        // Check for a resolved new-tab navigation
        if(result.openInNewTab && result.status?.urlLoaded && result.url){

            // Open the resolved application URL
            window.open(String(result.url), "_blank");

            // Stop the current page loader without reporting an error
            throw Page._redirected;

        }

        // Return result
        return result;

    }

    /**
     * Load Page State
     * 
     * Load current page state
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static loadPageState = async(options:LoaderPageOptions):Promise<LoaderPageOptions> => {

        // Prepare result
        let result = options;

        // Check the resolved page
        if(result.url && result.name){

            // Normalize caller-supplied relative URLs
            const pageUrl = new URL(String(result.url), window.location.href);

            // Preserve allowed query parameters when loading the current page
            if(pageUrl.href === Crazyurl.get(true)){

                // Resolve the parameters declared by this page
                const params = Crazyurl.getQueryParameters(result.scriptLoaded?.queryParameters);

                // Encode the current parameters once
                pageUrl.search = Crazyrequest.toQueryString(params);

            }

            // Preserve explicit route arguments and remove the browser fragment
            pageUrl.hash = "";

            // Request state even when the route already contains a query
            pageUrl.searchParams.set("catch_state", "true");

            // Prepare the page state request
            const query = new Crazyrequest(pageUrl.href, {
                method: "get",
                cache: false,
                from: "internal",
            });

            // Fetch the page state and dispatch its response events
            const pageState = await query.fetch();

            // Clear the consumed state cookie
            Cookie.clear(Page.COOKIE_UUID_STATE, "/");

            // Stop rendering a page whose response navigates elsewhere
            if(
                Array.isArray(pageState?._events) &&
                pageState._events.some(
                    (event:LoaderEventRedirection) => event.type === "redirect" &&
                    event.target !== "_blank" &&
                    (
                        event.name ||
                        event.url
                    )
                )
            )

                // Leave the redirect event in charge of the next page
                throw Page._redirected;

            // Detach outgoing listeners before a same-name page receives new data
            State.get().releasePageEvents();

            // Store only accepted page state
            State.set().page(result.name, pageState);

            // Mark the state as loaded
            result = Page.setStatus(result, "hasState", true);

        }

        // Return result
        return result;

    }

    /**
     * Update Url
     * 
     * Update url of the page
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static updateUrl = async(options:LoaderPageOptions):Promise<LoaderPageOptions> =>  {

        // Check status
        if(options.status?.urlUpdated === true)

            // Stop function
            return options;

        // Check url in options
        if("url" in options && options.url !== null){

            // Set new url
            Crazyurl.set(options.url);

        }

        // Return options
        return options;
    }

    /**
     * Update Title
     * 
     * Update title of the page
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static updateTitle = async(options:LoaderPageOptions):Promise<LoaderPageOptions> =>  {

        // Check status
        if(options.status?.titleUpdated === true)

            // Stop function
            return options;

        // Get potentiel title
        let potentialTitle:string|null = State.get().page(`${options.name}._ui.title`);

        // Declare new title
        let titleNew = typeof potentialTitle === "string"
            ? potentialTitle
            : options.name
        ;

        // Check titleNew
        if(titleNew)

            // Set title
            document.title = titleNew;

        // Return options
        return options;        

    }

    /**
     * Clean Potential Exisiting Partials
     * 
     * Load Css styles of the page
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static cleanPotentialExisitingPartials = async(options:LoaderPageOptions):Promise<LoaderPageOptions> =>  {

        // Set current page
        let currentPage = window.Crazyobject.currentPage.get();

        // Check current page
        if(currentPage && currentPage.partials && Array.isArray(currentPage.partials) && currentPage.partials.length)

            // Iteration partials
            for(let partialObject of currentPage.partials)

                // Check scriptRunning
                if(partialObject.scriptRunning)

                    // Execute destroy
                    partialObject.scriptRunning.onDestroy();

        // Return options
        return options;       

    }

    /**
     * Load Style
     * 
     * Load Css styles of the page
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static loadStyle = async(options:LoaderPageOptions):Promise<LoaderPageOptions> =>  {

        // Check status
        if(options.status?.styleLoaded === true)

            // Stop function
            return options;

        // Check if css is set
        if("style" in options && typeof options.style == "string"){

            // Create style element
            let styleEl = document.createElement("style");

            // Add id to style el
            styleEl.setAttribute("id", `style-${options.name}`);

            // Set inner text
            styleEl.innerText = options.style;

            // Set status
            Page.setStatus(options, "styleLoaded", true);

            // Append the style element to the head of the document
            document.head.appendChild(styleEl);

        }

        // Return options
        return options;
        
    }

    /**
     * Load Content
     * 
     * Load html Content of the page
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static loadContent = async(options:LoaderPageOptions):Promise<LoaderPageOptions> =>  {

        // Check status
        if(options.status?.contentLoaded === true)

            // Stop function
            return options;

        // Check content
        if(options.name && "content" in options && typeof options.content === "function"){

            // Get page state
            let pageState = State.get().page(options.name);

            // Get content
            let content:string = options.content(pageState);

            // Set content of dom root
            DomRoot.setContent(content);

        }

        // Return options
        return options;
        
    }


    /**
     * Scan Partials
     * 
     * Scan partials in html
     * 
     * @param options 
     * @returns 
     */
    public static scanPartials = async(options:LoaderPageOptions):Promise<LoaderPageOptions> => {

        // Check status
        if(options.status?.partialsScanned === true)

            // Stop function
            return options;

        // Scan partials and get result
        let partialsScanned:Object = window.Crazyobject.partials.scan("body");

        // Check partials scanned
        if(Object.keys(partialsScanned).length){

            // Set partials
            options.partials = partialsScanned;

            // Iteration partial script
            for(let partial in options.partials){

                // Run partial script
                let instance = new options.partials[partial].callable({...options.partials[partial], page:options.scriptLoaded});

                // Push instance in options
                options.partials[partial].scriptRunning = instance;

            }

        }
        
        // Set status
        options = Page.setStatus(options, "partialsScanned", true);

        // Return options
        return options

    }

    public static registerInHistory = async(options:LoaderPageOptions):Promise<LoaderPageOptions> => {

        // Check status
        if(options.status?.historyRegistered === true)

            // Stop function
            return options;

        // Get url
        let urlString:string = options.url ? options.url?.toString() : "";

        // Check history in window Crazyobject
        window.Crazyobject.historyPage.register({
            href: urlString,
            loader: Page.resetOptions(options),
            state: options.name ? State.get().page(options.name) : null
        })

        // Return options
        return options

    }

    /**
     * Apply Color Schema
     * 
     * Apply color schema
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static applyColorSchema = async(options:LoaderPageOptions):Promise<LoaderPageOptions> =>  {

        // Get document
        let doc = document;

        // Check name
        if(options.name){

            // Set state stored
            let pageState = State.get().page(options.name);

            // Get potential overide source
            // @ts-ignore
            let newSource = typeof pageState === "object" && pageState
                ? pageState._ui?.materialDynamicColors?.source
                : null
            ;

            // Get body
            let bodyEl = document.body;

            // Check new source
            if(typeof newSource === "string" && newSource){

                // Set dataset
                bodyEl.dataset.crazyColor = newSource;


            }else
            // Check if default
            if("defaultColor" in bodyEl.dataset){

                // Get default color
                let defaultSource = bodyEl.dataset.defaultColor;

                // Check defaultSource
                if(typeof defaultSource === "string" && defaultSource)

                    // Set crazy color
                    bodyEl.dataset.crazyColor = defaultSource;

            }

            // Scan crazy color
            let result = Crazycolor.scanCrazyColor(doc);
            
            // Check
            if(result?.length)

                // Set status
                options = this.setStatus(options, "hasColorApplied", true);
       
        }

        // Return options
        return options

    }

    /**
     * Load On Ready Script Action
     * 
     * Execute on ready script
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static loadOnReadyScript = async(options:LoaderPageOptions):Promise<LoaderPageOptions> =>  {

        // Check status
        if(options.status?.onReadyExecuted === true)

            // Stop function
            return options;

        // Check script loaded
        if("scriptLoaded" in options && options.scriptLoaded && "constructor" in options.scriptLoaded){
            
            // Set current class
            let currentClass:any = options.scriptLoaded;

            // New instance of this class
            let instance = new currentClass(options);

            // Set scriptRunning
            options.scriptRunning = instance;

            // Set status
            options = Page.setStatus(options, "onReadyExecuted", true);
            
        }
        
        // Return options
        return options;

    }

    /**
     * Load Post Action
     * 
     * Execute custom pre actions
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static loadPostAction = async(options:LoaderPageOptions):Promise<LoaderPageOptions> =>  {

        // Check status
        if(options.status?.postActionExecuted === true)

            // Stop function
            return options;

        // Get global pre action
        let globalPostAction = Page.getGlobalPostAction();

        // Check globalPreAction
        if(globalPostAction !== null)

            // Call preaction
            options = globalPostAction(options);

        // Check if preAction is callable
        if(typeof options.postAction === "function")

            // Call postAction
            options = options.postAction(options);

        // Set options is loaded
        options = Page.setStatus(options, "postActionExecuted", true);

        // Return options
        return options;
        
    }

    /**
     * set Current Page
     * 
     * Set current page
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @return Promise<LoaderPageOptions>
     */
    public static setCurrentPage = async(options:LoaderPageOptions):Promise<LoaderPageOptions> =>  {

        // Check status
        if(options.status?.onReadyExecuted === true)

            // Set curret page
            window.Crazyobject.currentPage.set(options);

        // Return options
        return options;
        
    }

    /** Private methods | Error
     ******************************************************
     */

    /**
     * Catch Error
     *
     * @param error Loading failure or expected redirect cancellation
     */
    private static catchError(error:any):void {

        // Report failures while ignoring an expected navigation cancellation
        if(error !== Page._redirected)

            // Display the loading error
            console.error(error);

    }

    /** Private methods
     ******************************************************
     */

    /**
     * Set Status
     * 
     * Set status in options
     * 
     * @param options:LoaderPageOptions Options with all page details
     * @param key:string Key of the status
     * @param value :boolean True of False
     * @return Promise<LoaderPageOptions>
     */
    private static setStatus(options:LoaderPageOptions, key:keyof LoadPageOptionsStatus, value:boolean):LoaderPageOptions {

        // Check status is defined in options
        if(!("status" in options) || options.status === null || !options.status)

            // Set status
            options.status = {};

        // Set key in status
        options.status[key] = value;

        // Return options
        return options;

    }

    /**
     * Reset option
     * 
     * 
     */
    private static resetOptions(options:LoaderPageOptions):LoaderPageOptions {

        // Set options status
        options = Page.setStatus(options, "isCurrentPage", false);
        options = Page.setStatus(options, "hasState", false);
        options = Page.setStatus(options, "styleLoaded", false);
        options = Page.setStatus(options, "contentLoaded", false);
        options = Page.setStatus(options, "onReadyExecuted", false);
        options = Page.setStatus(options, "postActionExecuted", false);
        options = Page.setStatus(options, "urlUpdated", false);

        // Return options
        return options;

    }

    /** Public static | Global
     ******************************************************
     */

    /**
     * Set Global Pre Action
     * 
     * @param callable 
     */
    public static setGlobalPreAction = (callable:null|(((options:LoaderPageOptions)=>LoaderPageOptions))=null):void => {

        // Set globalPreAction
        Page.globalPreAction = callable;

    }

    /**
     * Set Global Pre Action
     * 
     * @param callable 
     */
    public static getGlobalPreAction = ():(null|(((options:LoaderPageOptions)=>LoaderPageOptions))) => {

        // Set globalPreAction
        return Page.globalPreAction;

    }

    /**
     * Set Global Post Action
     * 
     * @param callable 
     */
    public static setGlobalPostAction = (callable:null|(((options:LoaderPageOptions)=>LoaderPageOptions))=null):void => {

        // Set globalPreAction
        Page.globalPostAction = callable;

    }

    /**
     * Set Global Pre Action
     * 
     * @param callable 
     */
    public static getGlobalPostAction = ():(null|(((options:LoaderPageOptions)=>LoaderPageOptions))) => {

        // Set globalPreAction
        return Page.globalPostAction;

    }

    /** Private static | Global
     ******************************************************
     */

    /** @var globalPreAction */
    private static globalPreAction:null|(((options:LoaderPageOptions)=>LoaderPageOptions)) = null;

    /** @var globalPostAction */
    private static globalPostAction:null|(((options:LoaderPageOptions)=>LoaderPageOptions)) = null;

    /** @var COOKIE_UUID_STATE */
    private static COOKIE_UUID_STATE = "crazy_state_uuid";

}