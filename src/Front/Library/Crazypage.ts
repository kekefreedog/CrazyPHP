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
import Pageregister from "./Pageregister";
import Crazyrequest from "./Crazyrequest";
import Arrays from "./Utility/Arrays";
import Loader from "./Loader/Page";
import Crazyurl from './Crazyurl';
import State from "./State";

/**
 * Crazy Page
 *
 * Methods for build your page script
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
export default abstract class Crazypage {

    /** Private Parameters
     ******************************************************
     */

    /**
     * Page register
     */
    private pageRegister:Pageregister|null = null;

    /** 
     * @param className:string 
     * Duplicate of the class name because build change name of class
     */
    public static readonly className:string;

    /** 
     * @param html:string 
     * Duplicate of the class name because build change name of class
     */
    public static readonly html:string|null|CallableFunction = null;

    /** 
     * @param css:string 
     * Duplicate of the class name because build change name of class
     */
    public static readonly css:null|Object = null;

    /** 
     * @param parameters:string 
     * List of parameters needed for this page
     */
    public static readonly parameters:string[] = [];

    /** 
     * @param queryParameters:string 
     * List of parameters needed for this page
     */
    public static readonly queryParameters:string[] = [];

    /**
     * @param options:LoaderPageOptions
     */
    public options:LoaderPageOptions|null;

    /**
     * @param statePageEvents
     * List of event attach to the current page state
     */
    public statePageEvents?:stateEvent[];

    /**
     * @param pageState:any
     * State of the page
     */
    public pageState:any = null;

    /**
     * Constructor
     */
    public constructor(options:LoaderPageOptions|null = null){

        /**
         * Set Options
         */
        this.options = options;

        /**
         * Set Current Page
         */
        this.setCurrentPage();

        /**
         * Dispatch Events
         */
        this.dispatchEvents();

    }

    /** Abstract methods
     ******************************************************
     */

    /**
     * On Ready
     *
     * @return void
     */
    public abstract onReady:CallableFunction;

    /**
     * Get Class Name
     * 
     * @return string
     */
    public static getClassName():string {

        // Return name
        return this.className;

    }

    /** Private methods
     ******************************************************
     */

    /**
     * Set current page
     * 
     * @return void
     */
    private setCurrentPage = ():void => {

        // Check name
        if(this.options?.name){

            // Set page state
            this.pageState = State.get().page(this.options.name);

        }

    }

    /** Private methods | Utilities
     ******************************************************
     */

    /**
     * Register Page Events
     *
     * @param events Subscriptions owned by this page instance
     * @returns {void}
     */
    public registerEvents = (events:stateEvent[]):void => {

        // Resolve the page once for all callbacks
        const page = this.options?.name;

        // Require a named page
        if(page)

            // Register the supplied relative selectors
            for(const event of events)

                // Release these listeners on the next accepted navigation
                State.set().event(
                    page + "_" + event.name,
                    event.callback,
                    "_page." + page + "." + event.selector,
                    {
                        context: "page",
                        target: page,
                        lifetime: "page",
                        payload: event.payload,
                        equality: event.equality
                    }
                );

    }

    /**
     * Dispatch Events
     *  
     * Dispatch all new events
     *  
     * @return void
     */
    public dispatchEvents = ():void => {

    }

    /**
     * Dispatch Event
     *  
     * Dispatch one event
     *  
     * @param event:string
     * @param callable:CallableFunction
     * @return void
     */
    private dispatchEvent = (event:string, callable:CallableFunction):void => {



    }

    /** Private methods | Utilities
     ******************************************************
     */

    /**
     * Load Script
     * 
     * Load JS Script after page loaded
     * 
     * @source https://www.educative.io/answers/how-to-dynamically-load-a-js-file-in-javascript
     * 
     * @param url:string Url to load
     * @param async 
     */
    private static loadScript = (url:string, async:boolean = true, type:string = "text/javascript"):Promise<any> => {

        // Return promise
        return new Promise((resolve, reject) => {

            // Try
            try {

                // Script
                const scriptEle:HTMLScriptElement = document.createElement("script");

                // Set type
                scriptEle.type = type;

                // Set async
                scriptEle.async = async;

                // Set url
                scriptEle.src = url;
    
                // Event if loaded
                scriptEle.addEventListener("load", (ev) => {

                    // Set resolve response
                    resolve({ status: true });

                });
    
                // Event if error
                scriptEle.addEventListener("error", (ev) => {

                    
                    // Set resolve response
                    reject({
                        status: false,
                        message: `Failed to load the script ${url}`
                    });

                });
    
                // Add element in body
                document.body.appendChild(scriptEle);

            // Error
            }catch(error){

                // Reject
                reject(error);

            }

        });

    };

    /**
     * convertToUrl
     * 
     * @param path Path to the url
     * @param base Base of the path
     * @return URL
     */
    private convertToUrl = (path:string = "", base:string = window.location.href):URL => {

        // Declare variables
        let result:URL;

        // Check path start with /
        if(path.startsWith("/"))

            // New url with base
            result = new URL(path, base);

        else

            // New url
            result = new URL(path);

        // Return result
        return result;

    }

    /** Public methods partial
     ******************************************************
     */

    /**
     * Get All Partials
     * 
     * @returns {Array<Object>}
     */
    public getAllPartials = ():Array<RegisterPartialScanned> => {

        // Declare result
        let result:Array<RegisterPartialScanned> = [];

        // Check partials
        if(Array.isArray(this.options?.partials))

            // Fill result
            result = this.options?.partials as Array<RegisterPartialScanned>

        // Return result
        return result;

    }

    /**
     * Get Partial By Name
     * 
     * @param name Name of the partial
     * @param reverse Reverse partials list before search in
     * @returns {Object|null}
     */
    public getPartial = (name:string, reverse:boolean = false):RegisterPartialScanned|null => {

        // Prepare result
        let result:RegisterPartialScanned|null = null;

        // Check name
        if(name){

            // Get partials
            let partials = this.getAllPartials();

            // Check if reverse
            if(reverse)

                // Search a copy to preserve the mounted partial order
                partials = partials.slice().reverse();

            // Filter
            let filtered = Arrays.filterByKey(partials, "name", name);

            // Check filtered
            if(Array.isArray(filtered) && filtered.length)

                // Get first element found
                result = filtered.shift();

        }

        // Return result
        return result;

    }

    /**
     * Get Partial By Id
     * 
     * @param id Id of the partial
     * @returns {Object|null}
     */
    public getPartialById = (id:number):RegisterPartialScanned|null => {

        // Prepare result
        let result:RegisterPartialScanned|null = null;

        // Include the first partial when IDs start at zero
        if(Number.isInteger(id)){

            // Get partials
            let partials = this.getAllPartials();

            // Filter
            let filtered = Arrays.filterByKey(partials, "id", id);

            // Check filtered
            if(Array.isArray(filtered) && filtered.length)

                // Get first element found
                result = filtered.shift();

        }

        // Return result
        return result;

    }

    /** Public methods
     ******************************************************
     */

    /**
     * Redirect To
     * 
     * Redirect to another page
     * @param path:string Name of the page to redirect to
     * @param reloadPage:boolean Force a real reload of the page
     * @returns {boolean} result
     */
    public redirectTo = (path:string = "", reloadPage:boolean = false):boolean => {
        
        // Declare variables
        let url:URL = this.convertToUrl(path);

        // Set result
        let result:boolean = false;

        // Check if reload page
        if(reloadPage){

            // Set new location
            window.location.assign(url);

            // Return result
            return result;

        }

        // Check page redirect
        if(this.pageRegister === null)

            // New page redirect
            this.pageRegister = new Pageregister();

        // New redirection
        this.pageRegister.redirect(path);

        // Return result
        return result;

    }

    /**
     * Redirect By Name
     * 
     * Redirect to page by name
     * 
     * @param name:string Name of the page -> script with ask to server the path
     * @param options:RedirectByNameOptions Option for define arguments / mimetype...
     * @param reloadPage:boolean Force a real reload of the page
     * @returns {void}
     */
    public redirectByName = (name:string, options:RedirectByNameOptions, reloadPage:boolean = false):void => {

        // Check reload page
        if(!reloadPage){

            // Load page
            new Loader({
                name: name,
                arguments: options.arguments,
            });

        }else{

            // Prepare query
            let query:Object = {
                filters: {
                    name: name
                },
                options: {}
            };

            // Check options arguments
            if("arguments" in options && options.arguments !== null){

                // Add options
                query["options"].arguments = options.arguments;

            }

            // New request
            new Crazyrequest(
                "/api/v2/Router/filter",
                {
                    method: "GET",
                    responseType: options.mimetype,
                    from: "internal",
                    ignoreHash: true
                }
            )
                .fetch(query)
                .then(result => {

                    // Check result
                    if(
                        result &&
                        "results" in result && 
                        Array.isArray(result.results) &&
                        result.results.length === 1 &&
                        "name" in result.results[0] &&
                        "path" in result.results[0]
                    ){
                
                        // Redirect to page
                        window.location.href = result.results[0].path;
                        
                    }else{

                        // Identify the unresolved route
                        throw new Error(`No page corresponding to "${name}" in the router collection`);

                    }

                })
                .catch(error => console.error(error))
            ;

        }

    }

    /** Public methods | State
     ******************************************************
     */

    /**
     * Get Page State
     * 
     * Load current page state
     * 
     * @param forceRefresh:boolean
     * @returns {Promise(Object|Array<any>)}
     */
    public getPageState = async (forceRefresh:boolean = false):Promise<Object|Array<any>> => {

        // Set result
        let result:Object = {};

        // Check if state in options
        if(
            forceRefresh ||
            this.options === null ||
            this.options.state === undefined
        ){      
            
            // Get current url
            let url = Crazyurl.get(true);

            // Set parameters string
            let parametersString = "";

            // Get parameters
            let parameters = Crazyurl.getQueryParameters();

            // Check parameters
            if(Object.keys(parameters).length)

                // Set parametersString
                parametersString = `&${Crazyurl.toQueryString(parameters)}`;

            // New query
            let query = new Crazyrequest(
                `${url}?catch_state=true${parametersString}`,
                {
                    method: "get",
                    cache: false,
                    responseType: "json",
                    from: "internal"
                }
            );
    
            // Rerurn result
            result = query.fetch()
                .then(
                    (data) => {

                        // Check options
                        if(this.options && this.options.status){
            
                            // Set state
                            this.options.state = data;
            
                            // Set state status
                            this.options.status.hasState = true;

                            // Set state
                            this.options.name && State.set().page(this.options.name, this.options.state);

                            // Return result
                            return this.options.state;
            
                        }

                        // Else return data
                        return data

                    }
                );

        }else{

            // Set result
            // @ts-ignore
            result = this.options.state as object;

        }

        // Return result
        return result;

    }

    /** Public static methods
     ******************************************************
     */

    /**
     * Load Action
     * 
     * Load the page bundle only when a build hash is available.
     * 
     * @deprecated
     * 
     * @param name
     * @param async
     * @returns {Promise<any>}
     */
    public static loadAction = async(name:string, async:boolean = true):Promise<any> => {

        // Prepare the result
        let result:Promise<any>;

        // Allow applications that still expose the legacy hash getter
        const application:typeof window.Crazyobject & {getHash?:()=>string|null} = window.Crazyobject;

        // Read the available build without starting a watch refresh
        const hash = typeof application?.getHash === "function"
            ? application.getHash()
            : application?.hash?.get?.(false)
        ;

        // Reject unavailable builds before inserting a script
        if(typeof hash !== "string" || !hash.trim())

            // Report the requested page to the caller
            throw new Error(`Cannot load page "${name}" without a build hash.`);

        // Load the versioned page script
        result = this.loadScript(`/dist/page/app/${name}.${hash}.js`, async);

        // Return the result
        return result;

    }

    /**
     * Load Page State
     *
     * @param url Optional page URL with query parameters
     * @param updateState Update the current page when still mounted
     * @returns {Promise<PageState>}
     */
    public static loadPageState = async(url:string = "", updateState:boolean = true):Promise<PageState> => {

        // Resolve relative URLs against the active page
        const target = new URL(url || window.location.href, window.location.href);

        // Request the state representation
        target.searchParams.set("catch_state", "true");

        // Capture the requesting instance before awaiting the response
        const current = window.Crazyobject.currentPage.get();

        // Prepare the page request
        const query = new Crazyrequest(target.href, {
            method: "get",
            cache: false,
            responseType: "json",
            from: "internal"
        });

        // Prepare result
        const result:PageState = await query.fetch();

        // Ignore stale responses after navigation
        if(
            updateState &&
            current?.name &&
            current === window.Crazyobject.currentPage.get() &&
            result &&
            typeof result === "object"
        )

            // Replace the page under its actual name
            State.set().page(current.name, result);

        // Return result
        return result;

    }

}
