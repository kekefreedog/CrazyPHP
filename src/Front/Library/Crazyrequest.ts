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
import MessagePack from "./Utility/MessagePack";
import LoaderEvents from "./Loader/Events";
import Crazycache from "./Crazycache";
import hash from "object-hash";

/**
 * Crazy Request
 *
 * Methods for fetch http request
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
export default class Crazyrequest{

    /**
     * Parameters
     */

    /** @vat url */
    public url:string;

    /** @var header */
    public header:Headers|null = null;

    /** @var options */
    public options:CrazyFetchOption = {};

    /** @var defaultOptions */
    public defaultOptions:CrazyFetchOption = {
        method: "get",
        header: {},
        cache: false,
        responseType: "json",
        responseEncoding: "utf8",
        from: "internal",
        catchEvents: true,
        requestType: "json",
    };

    /** @var requestOptions */
    public requestOptions:RequestInit|undefined;

    /** @var request */
    public request:Request;

    /** @var lastResponse */
    public lastResponse?:Response;

    /** @var lastResponseContentType */
    public lastResponseContentType?:string;

    /** @var lastResponseCrazyHash */
    public lastResponseCrazyHash?:string;

    /** @var getParameters */
    public getParameters:string = "";

    /**
     * Constructor
     */
    public constructor(url:string, options:CrazyFetchOption = {}) {

        // Set url
        this.url = this.prepareUrl(url);
    
        // Prepare options
        this.prepareGivenOptions(options);

        // Prepare request options
        this.prepareRequestOptions();

    }

    /** Public Methods
     ******************************************************
     */

    /**
     * Fetch the Requested Resource
     *
     * @param body Optional request parameters or payload
     * @returns {Promise<any>} Decoded content or an explicitly requested Blob
     */
    public fetch = (body:Array<any>|Object|string|BodyInit|undefined = undefined):Promise<any> => {

        // Prepare result
        let result:Promise<any>;

        // Release the previous response
        this.lastResponse = undefined;

        // Reset the content type for empty responses
        this.lastResponseContentType = undefined;

        // Apply the original request serialization
        this.pushBodyInRequestOptions(body);

        // Include query parameters in the request URL
        const request = new Request(this.getUrl(true), this.requestOptions);

        // Keep binary downloads separate from cached decoded objects
        const key = this.options.cache && this.options.responseType !== "blob"
            ? this.getKey(request, body)
            : null
        ;

        // Preserve the request cache's asynchronous lookup contract
        if(key)

            // Return the cached value without performing a network read
            result = new Crazycache("request").get(key);

        else

            // Decode the response once and expose its metadata to the caller
            result = fetch(request).then(response => this._decode(response));

        // Return result
        return result;

    }

    /** Private Methods | Fetch
     ******************************************************
     */

    /**
     * Decode a Response
     *
     * @param response Original HTTP response including its status and headers
     * @returns {Promise<any>} Requested binary body or automatically decoded content
     */
    private async _decode(response:Response):Promise<any> {

        // Prepare result
        let result:any = null;

        // Keep status and headers available even when decoding fails
        this.lastResponse = response;

        // Resolve the application revision
        const revision = response.headers.get("Crazy-Hash");

        // Update internal requests unless the caller opted out
        if(this.options.from === "internal" && revision && this.options.ignoreHash !== true){

            // Retain the revision on the request
            this.lastResponseCrazyHash = revision;

            // Update the application revision
            window.Crazyobject.hash.set(revision);

        }

        // Preserve support for responses without a content type
        const contentType = response.headers.get("Content-Type");

        // Respect explicit binary reads before attempting any textual decoding
        if(this.options.responseType === "blob"){

            // Expose the MIME type independently of the payload
            this.lastResponseContentType = contentType?.split(";")[0].trim();

            // Preserve every byte including empty and non-UTF-8 bodies
            result = await response.blob();

        }else
        // If json
        if(contentType?.includes("application/json")){

            // Preserve the original JSON content type
            this.lastResponseContentType = contentType;

            // Decode the structured body
            result = await response.json();

        }else
        // If message pack
        if(contentType?.includes("application/msgpack")){

            // Preserve the original MessagePack content type
            this.lastResponseContentType = contentType;

            // Decode the binary message
            result = MessagePack.parse(new Uint8Array(await response.arrayBuffer()));

        }else
        // Other case
        if(contentType){

            // Strip optional charset parameters from text metadata
            this.lastResponseContentType = contentType.split(";")[0].trim();

            // Keep the default text decoder for other media types
            result = await response.text();

        }

        // Dispatch events only from structured responses
        if(
            this.options.catchEvents &&
            result &&
            typeof result === "object" &&
            Array.isArray(result._events) &&
            result._events.length
        )

            // Deliver the events in response order
            new LoaderEvents(result);

        // Return result
        return result;

    }

    /**
     * Ger Json
     * 
     * @param result
     * @returns {void}
     */
    private getJson = (result:Response):void => {
        
        // Get json
        result.value = result.json()
    
    };

    /** Private Methods
     ******************************************************
     */

    /**
     * Prepare Url
     * 
     * @param url:string
     * @returns {string}
     */
    private prepareUrl = (url:string):string => {

        // Set result
        let result = url;

        // Return result
        return result;

    }

    /**
     * Get Key
     * 
     * Get Key from request
     * 
     * @param request:Request
     * @returns {string}
     */
    private getKey = (request:Request, body:any):string => {

        // Declare result
        let result:string;

        // Declare result
        let object = {
            request: request,
            body:body
        };

        // Prepare object to avoid type error inside object
        object = JSON.parse(JSON.stringify(object));

        // Hash object
        result = hash(object);

        // Return result
        return result;

    }

    /**
     * Prepare Given Options
     * 
     * @param options:CrazyFetchOption
     * @returns {void}
     */
    private prepareGivenOptions = (options:CrazyFetchOption):void => {

        // Copy default options in instance options
        this.options = {...this.defaultOptions};

        // Check options given isn't empty
        if(Object.keys(options).length > 0)

            // Iteration of options
            for(let option in options)

                // Push into instance options
                this.options[option] = options[option];

    }

    /**
     * Prepare Request Options
     * 
     * @param url:string
     * @returns {void}
     */
    private prepareRequestOptions = ():void => {

        // Check requestOptions
        if(this.requestOptions === undefined)

            // Switch to object
            this.requestOptions = {};

        // Set method
        this.requestOptions.method = this.options.method;

        // New header
        let headers = new Headers();

        // Set header
        if(this.options.header !== undefined && Object.keys(this.options.header).length > 0)

            // Iteration of header
            for(let key of Object.keys(this.options.header)){

                // Append to header
                headers.append(key, this.options.header[key]);


            }

        // Push header in options
        this.requestOptions.headers = headers;

        // Check mode
        if(this.options.from === "internal"){

            // Set mode
            this.requestOptions.mode = "same-origin";

            // Set credentials
            this.requestOptions.credentials = "same-origin";

        }else 
        if(this.options.from === "external"){

            // Set mode
            this.requestOptions.mode = "no-cors";

        }

        // Check cache
        if(this.options.cache == false){

            // Push pragma
            this.requestOptions.headers.set("Pragma", "no-cache");

            // Push Cache-Control
            // this.requestOptions.headers.set("Cache-Control", "no-cache");
            this.requestOptions.headers.set("Cache-Control", "no-store");

        }

        // Check responseType
        if(!this.requestOptions.headers.has("Accept") && typeof this.options.responseType === "string" && ["json", "msgpack"].includes(this.options.responseType))

            // Request MessagePack when selected, otherwise retain the mode-specific server default
            this.requestOptions.headers.set(
                "Accept",
                this.options.responseType === "msgpack" 
                    ? "application/msgpack, application/json;q=0.9" 
                    : "application/json, application/msgpack"
            );

        

    }

    /**
     * Push Body In Request Options
     * 
     * @param body body:BodyInit|undefined
     * @returns {void}
     */
    private pushBodyInRequestOptions = (body:Array<any>|Object|string|BodyInit|undefined):void => {

        // Check requestOptions
        if(this.requestOptions === undefined)

            // Stop function
            throw new Error('Request options have te be already set before push body content !');

        // Check if body already set
        if(this.requestOptions.body !== undefined) 

            // Reset body
            this.requestOptions.body = "";

        // Check body
        if(body !== undefined){

            // Check method get or head
            // if((this.requestOptions.method ?? "GET") in ["GET", "HEAD", "get", "head"]){
            if(["GET", "HEAD", "get", "head"].includes(this.requestOptions.method ?? "get")){

                // Check body is object
                if(typeof body === "object"){

                    // Convert result to URLSearchParams
                    var getParameters = Crazyrequest.toQueryString(body);

                    // Check get parameters 
                    if(this.getParameters)

                        // Append value
                        this.getParameters += `&${getParameters}`;

                    else

                        // Set value
                        this.getParameters = getParameters;

                }

            }else 
            // For post
            if(["POST", "post"].includes(this.requestOptions.method ?? "")){

                // Declare body content
                let bodyContent:FormData|Object|null = null;

                // Check if formdata
                if(body instanceof FormData){

                    // Fill body content
                    bodyContent = body;

                    /* // Check header is defined
                    if(!(this.requestOptions.headers instanceof Headers))

                        // Init headers
                        this.requestOptions.headers = new Headers();

                    // Fill headers
                    this.requestOptions.headers.append('Content-Type', 'multipart/form-data'); */

                }else
                // Push object
                if(typeof body === "object"){

                    // Check request type
                    if(this.options.requestType === "msgpack"){

                        // Fill body content
                        bodyContent = MessagePack.stringify(body);

                        // Check header is defined
                        if(!(this.requestOptions.headers instanceof Headers))

                            // Init headers
                            this.requestOptions.headers = new Headers();

                        // Fill headers
                        this.requestOptions.headers.set('Content-Type', 'application/msgpack');

                    // Else
                    }else{

                        // Fill body content
                        bodyContent = JSON.stringify(body);

                        // Check header is defined
                        if(!(this.requestOptions.headers instanceof Headers))

                            // Init headers
                            this.requestOptions.headers = new Headers();

                        // Fill headers
                        this.requestOptions.headers.set('Content-Type', 'application/json');

                    }

                }else
                // Check if text
                if(typeof body === "string"){

                    // Fill body content
                    bodyContent = body;

                    // Check header is defined
                    if(!(this.requestOptions.headers instanceof Headers))

                        // Init headers
                        this.requestOptions.headers = new Headers();

                    // Fill headers
                    this.requestOptions.headers.set('Content-Type', 'text/html');

                }
    
                // Check body content
                if(bodyContent !== null)

                    // Set body
                    // @ts-ignore
                    this.requestOptions.body = bodyContent;

            }else
            // For put
            if(["PUT", "put"].includes(this.requestOptions.method ?? "")){

                // Declare body content
                let bodyContent:FormData|Object|null = null;

                // Check if formdata
                if(body instanceof FormData){

                    // Fill body content
                    bodyContent = body;

                }else
                // Push object
                if(typeof body === "object"){

                    // Check request type
                    if(this.options.requestType === "msgpack"){

                        // Fill body content
                        bodyContent = MessagePack.stringify(body);

                        // Check header is defined
                        if(!(this.requestOptions.headers instanceof Headers))

                            // Init headers
                            this.requestOptions.headers = new Headers();

                        // Fill headers
                        this.requestOptions.headers.set('Content-Type', 'application/msgpack');

                    // Else
                    }else{

                        // Fill body content
                        bodyContent = JSON.stringify(body);

                        // Check header is defined
                        if(!(this.requestOptions.headers instanceof Headers))

                            // Init headers
                            this.requestOptions.headers = new Headers();

                        // Fill headers
                        this.requestOptions.headers.set('Content-Type', 'application/json');

                    }

                }else
                // Check if text
                if(typeof body === "string"){

                    // Fill body content
                    bodyContent = body;

                    // Check header is defined
                    if(!(this.requestOptions.headers instanceof Headers))

                        // Init headers
                        this.requestOptions.headers = new Headers();

                    // Fill headers
                    this.requestOptions.headers.set('Content-Type', 'text/html');

                }
    
                // Check body content
                if(bodyContent !== null)

                    // Set body
                    // @ts-ignore
                    this.requestOptions.body = bodyContent;

            // For other method
            }else{

                // Declare body content
                let bodyContent:string|null = null; 
    
                // Check body given is object or array
                if(Array.isArray(body) || typeof body === "object")
    
                    // Convert body to json
                    bodyContent = JSON.stringify(body);
    
                else
                // Check if is string
                if(typeof body === "string")
    
                    // Set body content
                    bodyContent = body;
    
                // Check body content
                if(bodyContent !== null)

                    // Set body
                    this.requestOptions.body = bodyContent;
            }

        }

    }

    /**
     * Get Url
     * 
     * Get Url of the current request
     * 
     * @param withQueryParameters:boolean Get Query Parameters with it
     * @returns {string}
     */
    private getUrl = (withQueryParameters:boolean = false):string => {

        // Set result
        var result:string;

        result = (this.getParameters && withQueryParameters)
            ? `${this.url}?${this.getParameters}`
            : this.url
        ;
        
        // Return result
        return result;

    }

    /** Public static Methods
     ******************************************************
     */

    /**
     * To Query String
     * 
     * Convert object to query string
     * 
     * @source https://stackoverflow.com/questions/26084733/convert-multidimensional-object-to-query-string
     * 
     * @param obj 
     * @param prefix 
     * @returns {string}
     */
    public static toQueryString(obj: any, prefix: string = ""):string {

        // Set string
        const str:string[] = [];

        // Iteration obj
        for(const p in obj){

            // Check
            if(!obj.hasOwnProperty(p)) 
                
                // Continue
                continue;

            // Set k
            let k: string;

            // Set v
            const v = obj[p];

            // Build key (preserve your bracket logic)
            if(p.indexOf('[') !== -1)

                // Set k
                k = prefix
                    ? prefix + "[" + p.substring(0, p.indexOf('[')) + "]" + p.substring(p.indexOf('['))
                    : p
                ;

            // Set
            else

                // Set k
                k = prefix ? `${prefix}[${p}]` : p;

            // Set temp
            let temp: string | null = null;

            // NULL handling (CRITICAL FIX)
            if (v === null)

                // Set temp
                temp = encodeURIComponent(k) + "=";

            else
            // Array handling
            if (Array.isArray(v)) {

                // Iteration v
                v.forEach((item, index) => {

                    // Set array key
                    const arrayKey = `${k}[${index}]`;

                    // Set item
                    if(item === null)

                        // Set push
                        str.push(encodeURIComponent(arrayKey) + "=");

                    else 
                    // Set nested    
                    if (typeof item === "object") {

                        // Set nested
                        const nested = this.toQueryString(item, arrayKey);

                        // Push in str
                        if(nested)
                            
                            // Set push
                            str.push(nested);

                    }else

                        // Set str
                        str.push(encodeURIComponent(arrayKey) + "=" + encodeURIComponent(item));

                });

                // Continue
                continue;

            } else
            // Object handling
            if(typeof v === "object") {

                // Set nested
                const nested = this.toQueryString(v, k);

                // Check nested
                if (nested) 
                    
                    // Set temp
                    temp = nested;
            } else
                
                // Primitive values
                temp = encodeURIComponent(k) + "=" + encodeURIComponent(v);

            // Avoid empty pushes (prevents &&)
            if (temp) 

                // Push
                str.push(temp);

        }

        // Return result
        return str.join("&");

    }

    /**
     * To Query String
     * 
     * Convert object to query string
     * 
     * @source https://stackoverflow.com/questions/26084733/convert-multidimensional-object-to-query-string
     * @deprecated Because "" / null value not parsed correctly
     * 
     * @param obj 
     * @param prefix 
     * @returns {string}
     */
    public static toQueryStringLegacy(obj:Object, prefix:string = ""):string {

        // Set variables
        var 
            str:Array<any> = [], 
            k:string, 
            v:Object
        ;

        // Iteration obj
        for(var p in obj) {

            // Check has not p
            if(!obj.hasOwnProperty(p))
                
                // skip things from the prototype
                continue; 

            // Check indox of [
            if(~p.indexOf('[')){

                // Set key - only put whatever is before the bracket into new brackets; append the rest
                // k = prefix ? prefix + "[" + p.substring(0, p.indexOf('[')) + "]" + p.substring(p.indexOf('[')) : p;
                k = prefix 
                    ? `${prefix}[${p.substring(0, p.indexOf('['))}]${p.substring(p.indexOf('['))}` 
                    : p
                ;

    
            // Else
            }else{

                // Set key
                k = prefix 
                    // ? prefix + "[" + p + "]" 
                    ? `${prefix}[${p}]`
                    : p
                ;

            }

            // Set value
            v = obj[p];

            // Set temp
            var temp:string = typeof v == "object"
                ? Crazyrequest.toQueryString(v, k) 
                : encodeURIComponent(k) + "=" + encodeURIComponent(v)
            ;

            // Push in str
            str.push(temp);
        }

        // Return result
        return str.join("&");

    }

}