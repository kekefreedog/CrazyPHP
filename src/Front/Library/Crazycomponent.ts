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
 * Crazycomponenet
 *
 * Usefull functions / classes / const for manipulate Web Component
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
export default abstract class Crazycomponent extends HTMLElement {
    
    /** Attributes
     ******************************************************
     */

    /** @var properties Propoerties of the current component */
    public properties:Record<string,CrazycomponentProperty>;

    /** @var crazy Crazy methods for Web Component */
    private crazy:CrazycomponentAction;

    /** @var options:CrazycomponentOptions Default options */
    private options:CrazycomponentOptions;

    /** @var ?observer:MutationObserver */
    private observer:MutationObserver|null = null;

    /**
     * Constructor 
     */
    constructor(
        options:CrazycomponentOptions = {
            allowChildNodes: false,
        }
    ){

        // Parent constructor
        super();

        // Ingest Options
        this.ingestOptions(options);

        // Set crazy root
        this.crazy = new CrazycomponentAction(this.properties);

    }

    /** Methods | Events
     ******************************************************
     */

    /**
     * Post Render
     * 
     * Event executed post render
     * 
     * @return void
     */
    public postRender():void {};

    /** Methods
     ******************************************************
     */

    /**
     * Render
     * 
     * Render current template
     * 
     * @return string
     */
    public render():string {

        // Declare result
        let result:string = "";

        // Get content
        let content:string|Function = this.crazy.getContent();

        // Get style
        const style = this.crazy.getStyle();

        // Prepare collection
        let collection:object = this.prepareCollectionForRender();

        // Check if content is callable
        if(typeof content === "function"){

            // Set content in result
            result += content(collection).replace(/\s+/g, ' ').trim();

        }else
        // String
        if(typeof content === "string" && content){

            // Set content in result
            result += content.replace(/\s+/g, ' ').trim();

        }

        // Evaluate dynamic CSS against the same attributes as the markup
        const css = typeof style === "function" ? style(collection) : style;

        // Wrap nonempty styles once
        if(css)

            // Append the stylesheet after the markup
            result += `<style>${css.replace(/\s+/g, " ").trim()}</style>`;

        // Check child node
        if(this.options.allowChildNodes){

            // Declare id
            var id:number;

            // Convert string to dom
            const resultDom = new DOMParser().parseFromString(result, 'text/html');

            // Iteration of first elements
            let els = resultDom.body.children;

            // Check children
            if(els.length){

                // Iteration of els
                for (var i = 0; i < els.length; i++) {

                    // Get timestamp
                    id = Date.now()

                    // Add component-id
                    els[i].setAttribute("component-id", id.toString());

                }

                // Convert dom to string
                result = resultDom.body.innerHTML;

            }

        }

        // Return content
        return result;

    }

    /**
     * Set Default Properties
     * 
     * @param properties:Object
     * @return
     */
    public setDefaultProperties(properties:Object):void {

        // Set attributes by default
        this.crazy.setAttributes(properties, true);

    }

    /**
     * Set Properties
     * 
     * @param node:node
     * @return
     */
    public setProperties():void {

        // Check properties
        if(Object.keys(this.properties).length > 0)

            // Iteration of properties
            for(let propertie in this.properties){

                // let value
                let value:CrazycomponentProperty["value"] = this.properties[propertie].value ?? "";

                // Check if value exists in attributes
                if(this.hasAttribute(propertie)){

                    // Attribute value
                    let attributeValue = this.getAttribute(propertie);

                    // Boolean attributes arrive from the DOM as strings
                    const type = this.properties[propertie].type;

                    // Accept explicit boolean tokens alongside matching primitive types
                    if(attributeValue !== null && (typeof attributeValue === type || type === "bool" || type === "boolean")){

                        // Check if select
                        if("select" in this.properties && typeof this.properties.select === "object" && this.properties.select !== null){

                            // Check in select
                            if(attributeValue in this.properties.select)

                                // Push value
                                value = attributeValue;
                            
                        // Push directly value
                        }else

                            // Push value
                            value = attributeValue;
                        
                    }

                }

                // Set current attribute
                this.crazy.setAttribute(propertie, value, this.properties);

            }

    }

    /**
     * Has Current Attribute
     * 
     * Check if current component has attribute
     * 
     * @return boolean
     */
    public hasCurrentAttribute(name:string):boolean {

        // Declare result
        let result = this.crazy.hasAttribute(name);

        // Return result
        return result;

    }

    /**
     * Get Current Attribute
     * 
     * Check if current component has attribute
     * 
     * @return string|boolean|null
     */
    public getCurrentAttribute(name:string):string|boolean|number|null {

        // Declare result
        let result = this.crazy.getAttribute(name);

        // Return result
        return result;

    }

    /**
     * Set Html And Css
     * 
     * @param html:Function|string Html or callable html generator
     * @param css:Function|string|CrazyelementStyle Css or callable css generator
     * @return void
     */
    public setHtmlAndCss(html:Function|string, css:Function|string|CrazyelementStyle):void {

        // Check html
        if(html)

            // Set content
            this.crazy.setContent(html);

        // Check css
        if(css)

            // Set css
            this.crazy.setStyle(css);

    }

    /**
     * Ingest Default Options
     * 
     * @param options:CrazycomponentOptions
     * @return void
     */
    private ingestOptions(options:CrazycomponentOptions):void {

        // Set options
        this.options = options;

    }

    /**
     * Prepare Collection
     * 
     * Prepare collection for render
     * 
     * @return Object
     */
    private prepareCollectionForRender():Object {

        // Declare result
        let result = {
            attributes: {},
            name: this.tagName.toLowerCase(),
        };

        /// Attributes
        
        // Prepare attributes
        let attributeNames = this.crazy.getAttributesName();

        // Check attributes
        if(attributeNames.length)

            // Iteration of attributes
            for(let attributeName of attributeNames)

                // Get attribute
                result.attributes[attributeName] = this.crazy.getAttribute(attributeName);

        // Return result
        return result;

    }

    /**
     * Move Children
     * 
     * Move givent children <=> nodes that doesn't contain component-id
     * 
     * @return void
     */
    private moveChildren():void {
        
        // Observer
        var observer = new MutationObserver((mutations) => {

            // Iteration mutations
            mutations.forEach((mutation:MutationRecord) => {

                //Detect <img> insertion
                if (mutation.addedNodes.length){   

                    // Check child node
                    if(this.options.allowChildNodes){     
                        
                        // Get children
                        let childrenEls = this.querySelectorAll(":scope > :not([component-id])");
                
                        // Get slote
                        let slotEl = this.querySelector("slot");
                
                        // Delete children
                        if(childrenEls.length && slotEl === null){
                
                            // Iteration children
                            for(var i = 0; i < childrenEls.length; i++) {
                                
                                // Remove children
                                childrenEls[i].remove();
                
                            }
                
                        }else
                        // Replace slote by children
                        if(childrenEls.length && slotEl !== null){
                
                            // Iteration children
                            for(var i = 0; i < childrenEls.length; i++) {
                
                                // Move children before slot
                                slotEl.parentNode?.insertBefore(
                                    childrenEls[i], 
                                    slotEl.previousSibling
                                );
                
                            }
                
                        }

                    }

                }

            })

        });
    
        // Lauch observer
        observer.observe(this, { childList: true });

    }

    /** Methods | Callbacks
     ******************************************************
     */

    /**
     * Connected Callback
     */
    public connectedCallback() {

        // Set Move Children
        this.moveChildren();

        // Set attributes by default
        this.setProperties();

        // Set html content
        this.innerHTML = this.render();

        // Execute post render 
        this.postRender();

    };

    /**
     * Disconnected Callback
     */
    public disconnectedCallback() {


    };

    /**
     * Attribute Changed Callback
     * 
     * @param name Name of the attribute
     * @param string oldValue Old value
     * @param string newValue New value
     */
    public attributeChangedCallback(name:string, oldValue:string, newValue:string):void {

        // Check new value isn't the old value
        if(newValue != oldValue && this.isConnected){

            // Update attribute collection
            this.crazy.updateAttribute(name, newValue);

            // Set html content
            this.innerHTML = this.render();
    
            // Execute post render 
            this.postRender();
            
        }

    };

    /**
     * Adopted Callback
     */
    public adoptedCallback() {



    };

}

/**
 * CrazycomponenetAction
 *
 * Usefull functions / classes / const for manipulate Web Component
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class CrazycomponentAction {

    /** Attributes
     ******************************************************
     */

    /** @var properties Propoerties of the current component */
    private properties:Record<string,CrazycomponentProperty>;

    /** @var attributesByDefault Collection Default */
    private attributesByDefault:Object = {};

    /** @var attributesCurrent Current attribute */
    private attributesCurrent:Object = {};

    /** @var htmlTemplate Callable function to generate content */
    private htmlTemplate:Function|null;

    /** @var htmlContent Content html */
    private htmlContent:string|null;

    /** @var cssTemplate Callable function to generate content */
    private cssTemplate:Function|null;

    /** @var cssContent Content html */
    private cssContent:string|null;

    // Style Content
    styleContent: string|null;

    /**
     * Constructor 
     */
    constructor(properties:Record<string,CrazycomponentProperty> = {}){

        // Set properties
        this.properties = properties;

    }

    /** Methods | Attributes
     ******************************************************
     */

    /**
     * Set Attributes
     * 
     * Set multiple attributes
     * 
     * @param attributes Attributes object
     * @param setAsDefault Set given attributes as default attributes
     * @return void
     */
    public setAttributes(attributes:Object, setAsDefault:boolean = false):void {

        // Check attributes
        if(Object.keys(attributes).length > 0){

            // Iteration of attributes
            for(let attributeName in attributes)

                // Set attribute
                this.setAttribute(attributeName, attributes[attributeName]);

            // Check setAsDefault
            if(setAsDefault)

                // Fill Attributes By Default
                this.attributesByDefault = attributes;

        }

    }

    /**
     * Set Attribute
     * 
     * Set Attribute on current element
     * 
     * @param name 
     * @param value 
     * @return
     */
    public setAttribute(name:string = "", value:string|number|boolean|Object = "", properties:Object|null = null):void {

        // Check name
        if(!name)

            // Stop
            return;

        // Declare Current Value
        let currentValue:CrazycomponentProperty = {
            name:name,
            value:"",
            type:"string",    
        };

        // Get name in properties
        if(properties && name in properties){

            // Set current schema
            let currentSchema:CrazycomponentProperty = properties[name];

            // Check type is string
            if(currentSchema.type == "string")
                
                // Set current value
                currentValue.value = !value && currentSchema.value
                    ? currentSchema.value
                    : value
                ;

            else
            // Check type is number
            if(currentSchema.type == "number")
                
                // Set current value
                currentValue.value = !value && currentSchema.value
                    ? currentSchema.value
                    : (
                        typeof value == "number"
                            ? value
                            : Number(value)
                    )
                ;

            else
            // Keep both boolean schema names readable on later updates
            if(currentSchema.type === "bool" || currentSchema.type === "boolean"){

                // Remember the declared type
                currentValue.type = currentSchema.type;

                // Retain the native value or its HTML representation
                currentValue.value = value;

            }

        }else{

            // Chack value is type string
            if(typeof value === "string")

                // Set current value
                currentValue.value = value;

            else
            // Chack value is type string
            if(typeof value === "number")

                // Set current value
                currentValue.value = value;

            else
            // Check if value is type boolean
            if(typeof value === "boolean")

                // Set value
                currentValue.value = value ? "true" : "false";

            // Check if object
            if(typeof value === "object" && Object.keys(value).length > 0)

                // Iteration of object
                for(let key in value)

                    // Check if key in current value
                    if(key in currentValue){

                        // Declare v
                        let v = value[key];

                        // Check if value is type boolean
                        if(typeof v === "boolean")
                
                            // Set value
                            v = v ? "true" : "false";

                        // Set current value
                        currentValue[key] = v;

                    }

        }

        // Push value in current attributes
        this.attributesCurrent[name] = currentValue;

    }
    
    /**
     * Attribute Changed Callback
     * 
     * Update attribute on current element event
     * 
     * @param name
     * @param value
     * @return Check if update is a success
     */
    attributeChangedCallback = (name:string, oldValue:string, newValue:string) => {

        // Update attribute
        this.updateAttribute(name, newValue);

    }
    
    /**
    * Update Attribute
    * 
    * Update attribute on current element
    * 
    * @param name
    * @param value
    * @return Check if update is a success
    */
    public updateAttribute(name:string = "", value:string|boolean|Object = ""):boolean {

        // Report whether the value was accepted
        let result = false;

        // Resolve only registered properties
        const attribute = name && this.attributesCurrent[name];

        // Handle primitive updates and matching property descriptors
        if(attribute){

            // Identify boolean properties by either spelling
            const isBoolean = attribute.type === "bool" || attribute.type === "boolean";

            // Use explicit boolean tokens for both typed values and DOM strings
            if(isBoolean){

                // Read the value from a matching property descriptor when present
                const input = typeof value === "object" && value && "type" in value && "value" in value &&
                    (value.type === "bool" || value.type === "boolean") ? value.value : value;

                // Ignore unsupported values
                if(typeof input === "boolean" || (typeof input === "string" && ["true", "1", "TRUE", "false", "0", "FALSE"].includes(input))){

                    // Preserve the supplied representation until read
                    attribute.value = input;

                    // Confirm the update
                    result = true;

                }

            }else
            // Accept the primitive text and number values
            if(typeof value === "string" || typeof value === "number"){

                // Retain the property's primitive type
                attribute.value = attribute.type === "number" ? Number(value) : String(value);

                // Confirm the update
                result = true;

            }else
            // Handle an existing non-boolean descriptor
            if(value && typeof value === "object" && "type" in value && "value" in value && value.type === attribute.type){

                // Preserve existing string descriptor handling
                if(value.type === "string")

                    // Store the descriptor
                    attribute.value = value;

                // Confirm the matching descriptor
                result = true;

            }

        }

        // Return result
        return result;

    }

    /**
     * Get Attributes Name
     * 
     * @return string[]
     */
    public getAttributesName():string[]{

        // Declare result
        let result = Object.keys(this.attributesCurrent);

        // Return result
        return result;

    }

    /**
     * Has Attribute
     * 
     * Check if current component has attribute
     * 
     * @return boolean
     */
    public hasAttribute(name:string):boolean {

        // Declare result
        let result:boolean = true;

        // Check name
        if(!name || !(name in this.attributesCurrent))

            // Set value
            result = false;

        // Return result
        return result;

    }

    /**
     * Get Attribute
     * 
     * @param name Name of the attribute to return
     */
    public getAttribute(name:string):string|boolean|number|null{

        // Declare result
        let result:string|boolean|number|null = null;

        // Look up the current property
        const attribute = name && this.attributesCurrent[name];

        // Convert HTML strings and native defaults consistently
        if(attribute){

            // Read native and encoded boolean values
            if(attribute.type === "boolean" || attribute.type === "bool")

                // Accept the same true tokens as the attribute setter
                result = attribute.value === true || ["true", "1", "TRUE"].includes(attribute.value);

            else

                // Preserve numeric and text properties
                result = attribute.type === "number" ? Number(attribute.value) : attribute.value;

        }

        // Return result
        return result;

    }

    /** Methods | Content
     ******************************************************
     */

    /**
     * Set Content
     * 
     * Set Content string or contect callable
     * 
     * @param content Content to put inside webcomponenet
     * @return void
     */
    public setContent(content:string|Function):void {

        // Check content
        if(typeof content === "function"){

            // Fill callable
            this.htmlTemplate = content;

            // Set html as null
            this.htmlContent = null;

        }else
        // If string
        if(typeof content === "string"){

            // Fill html content
            this.htmlContent = content;

            // Set callable as null
            this.htmlTemplate = null;

        }

    }

    /**
     * Get Content
     * 
     * Get Content string of content callable
     * @return string|Function
     */
    public getContent():string|Function {

        // Declare result
        let result:Function|string = "";

        // Get content
        if(this.htmlTemplate !== null)

            // Fill result
            result = this.htmlTemplate;

        else
        // Check is content
        if(this.htmlContent !== null)

            // Fill result
            result = this.htmlContent;

        // Return result
        return result;

    }

    /**
     * Set Style
     * 
     * Set Style string or content callable
     * 
     * @param content Content to put inside webcomponenet
     */
    public setStyle(content:string|Function|CrazyelementStyle):void {

        // Checj CrazyelementStyle
        if(typeof content === "object" && "default" in content){

            // Set css content
            this.cssContent = content.default.toString();

            // Set callable as null
            this.cssTemplate = null;

        }else
        // Check content
        if(typeof content === "function"){

            // Fill callable
            this.cssTemplate = content;

            // Set html as null
            this.cssContent = null;

        }else
        // If string
        if(typeof content === "string"){

            // Fill html content
            this.cssContent = content;

            // Set callable as null
            this.cssTemplate = null;

        }

    }

    /**
     * Get Style
     * 
     * Get Style string of content callable
     * @return string|Function
     */
    public getStyle():string|Function {

        // Keep callable styles intact until the render data is ready
        const result = this.cssTemplate ?? this.cssContent ?? "";

        // Return result
        return result;

    }

};
