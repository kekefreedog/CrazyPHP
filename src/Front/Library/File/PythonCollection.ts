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
 * Python Collection
 *
 * Methods for parse Python Collection
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
export default class PythonCollection {

    /** Methods | Global
     ******************************************************
     */

    /**
     * check
     * 
     * Check if input is python collection
     * @returns {boolean}
     */
    public static check = (input:string):boolean => {

        // Set result
        let result:boolean = false;

        // Trim any leading or trailing whitespace
        const trimmedInput = input.trim();

        // Check for a dictionary (e.g., {'key': 'value'})
        const isDict = trimmedInput.startsWith("{") && trimmedInput.endsWith("}");

        // Check for a list (e.g., ['value1', 'value2'])
        const isList = trimmedInput.startsWith("[") && trimmedInput.endsWith("]");

        // A valid Python collection should also contain at least one colon (for dict) or comma (for both)
        const hasDictColon = isDict && trimmedInput.includes(":");
        const hasListComma = isList && trimmedInput.includes(",");

        // Ensure the string is not empty inside the braces
        const isNotEmpty = trimmedInput.length > 2;

        // Return true if it is either a dictionary or a list
        result = (isDict && hasDictColon && isNotEmpty) || (isList && hasListComma && isNotEmpty);

        // Return result
        return result;

    }

    /**
     * Encode
     * 
     * @param input 
     * @returns 
     */
    public static encode = (input:any):string => {

        // Set result
        let result = "";

        // Check input is null
        if(input === null)

            // Set result
            result = "None";

        else
        // Check input is bool
        if(typeof input === "boolean")

            // Set result
            result = input ? "True" : "False";
    
        else
        // Encode numbers without quoting them
        if(typeof input === "number")

            // Serialize the supplied value, including zero
            result = JSON.stringify(input);
    
        else
        // If is string
        if(typeof input === "string"){

            // Escape single quotes and backslashes within strings
            const escapedStr = input
                // Escape backslashes
                .replace(/\\/g, '\\\\')
                // Escape single quotes
                .replace(/'/g, "\\'")
            ;  

            // Set result
            result = `'${escapedStr}'`;

        }else
        // If array given
        if(Array.isArray(input)) {

            // Set elements
            const elements = input.map(element => PythonCollection.encode(element));

            // Set result
            result = `[${elements.join(", ")}]`;
        
        }else
        // Object given
        if(typeof input === "object"){

            // Map entries
            const entries = Object.entries(input)
                .map(([key, value]) => {
                    
                    // Ensure keys are properly formatted and escaped
                    const escapedKey = key
                        // Escape backslashes in keys
                        .replace(/\\/g, '\\\\')
                        // Escape single quotes in keys
                        .replace(/'/g, "\\'");

                    // Set python key
                    const pythonKey = typeof escapedKey === "string" 
                        ? `'${escapedKey}'` 
                        : escapedKey
                    ;

                    // Set python value
                    const pythonValue = PythonCollection.encode(value);

                    // Return result
                    return `${pythonKey}: ${pythonValue}`;

                });
            
            // Set result
            result = `{${entries.join(", ")}}`;

        }
    
        // Return result
        return result;

    }

    /**
     * Decode
     * 
     * @param input 
     * @returns 
     */
    public static decode = (input:string):any => {

        // Set result
        let result = "";

        // Check if python collection
        if(PythonCollection.check(input)){

            // Track the active quote independently of the output format
            let quote = "";

            // Build JSON without rewriting text inside strings
            let json = "";

            // Read each input character once
            for(let index = 0; index < input.length; index++){

                // Read the next character
                const character = input[index];

                // Handle quoted content
                if(quote){

                    // Consume an escape together with its following character
                    if(character === "\\"){

                        // Read the escaped character
                        const escaped = input[++index];

                        // Keep JSON escapes and decode Python apostrophes
                        json += escaped === "'" ? "'" : "\\" + escaped;

                    }else if(character === quote){

                        // End the JSON string
                        json += '"';

                        // Resume reading collection tokens
                        quote = "";

                    }else{

                        // Escape embedded double quotes
                        json += character === '"' ? '\\"' : character;

                    }

                }else if(character === "'" || character === '"'){

                    // Remember the opening delimiter
                    quote = character;

                    // Start a JSON string
                    json += '"';

                }else if(input.startsWith("True", index) || input.startsWith("None", index)){

                    // Translate bare four-character literals
                    json += character === "T" ? "true" : "null";

                    // Skip the rest of the literal
                    index += 3;

                }else if(input.startsWith("False", index)){

                    // Translate a bare false literal
                    json += "false";

                    // Skip the rest of the literal
                    index += 4;

                }else{

                    // Preserve JSON numbers, punctuation and whitespace
                    json += character;

                }

            }

            // Reject incomplete strings
            if(quote)

                // Signal malformed collection syntax
                throw new SyntaxError("Unterminated collection string");

            // Validate and decode the converted collection
            result = JSON.parse(json);

        }

        // Return result
        return result;

    }

}
