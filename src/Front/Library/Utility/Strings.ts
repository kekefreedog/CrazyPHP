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

/**
 * Arrays
 *
 * Methods for manage arrays
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
export default class Strings {

    /** Public static methods
     ******************************************************
     */

    /**
     * Remove duplicate lines from a string.
     * 
     * @param input - The input string.
     * @returns A string with duplicate lines removed.
     */
    public static removeDuplicateLines = (input: string):string => {

        // Split the input string into an array of lines
        const lines = input.split('\n');

        // Use a Set to filter out duplicate lines
        const uniqueLines = Array.from(new Set(lines));

        // Join the unique lines back into a single string
        return uniqueLines.join('\n');

    }

    /**
     * UCFirst
     * 
     * Capitalize the first character of a string.
     * 
     * @param str - The input string.
     * @returns The string with the first character capitalized.
     */
    public static ucfirst = (str:string):string => {

        // Check string given
        if(!str) 

            // Stop method
            return str;
        
        // Return result
        return str.charAt(0).toUpperCase() + str.slice(1);
    
    }

    /**
     * UCWords
     * 
     * Capitalize the first character of each word in a string.
     * 
     * @param str - The input string.
     * @returns The string with the first character of each word capitalized.
     */
    public static ucwords = (str:string):string => {

        // Check string given
        if(!str) 

            // Stop method
            return str;

        // Return result
        return str
            .split(' ')
            .map(word => word.charAt(0).toUpperCase() + word.slice(1))
            .join(' ')
        ;
    }
    
    /**
     * Snake to Camel
     *
     * hello_tout_le_monde:
     * - helloToutLeMonde
     * - HelloToutLeMonde (capitalize)
     *
     * @param input Input string
     * @param capitalizeFirstCharacter Whether to capitalize the first character
     * @returns CamelCase string
     */
    public static snakeToCamel(input:string = '', capitalizeFirstCharacter:boolean = false):string {

        // Set result
        let result = input;

        // Check result
        if(result){

            // Replace spaces with underscores
            result = result.replace(/ /g, '_');

            // Capitalize words
            result = this.ucwords(result);

            // Remove underscores
            result = result.replace(/_/g, '');

            // Lowercase first character if required
            if(!capitalizeFirstCharacter)

                // Set uc
                result =`${result.charAt(0).toLowerCase()}${result.slice(1)}`;

        }
        
        // Return result
        return result;

    }

    /**
     * Convert snake_case to camelCase or PascalCase.
     *
     * Examples:
     * - hello_tout_le_monde → helloToutLeMonde
     * - hello_tout_le_monde → HelloToutLeMonde (capitalize)
     *
     * @param input Input string
     * @param capitalizeFirstCharacter Whether to capitalize the first character
     * @returns CamelCase string
     */
    public static snakeToCamel2(input:string = '', capitalizeFirstCharacter:boolean = false):string {

        // Replace spaces with underscores
        let result = input.replace(/ /g, '_');

        // Convert underscore + character to uppercase character
        result = result.replace(/_+(.)/g, (_, char:string) => char.toUpperCase());

        // Set first character
        if(result)

            // Set result
            result = `${capitalizeFirstCharacter 
                ? result.charAt(0).toUpperCase() 
                : result.charAt(0).toLowerCase()}${result.slice(1)}`
            ;

        // Return result
        return result;

    }

    /**
     * kebabToCamel
     * 
     * Convert a kebab-case string to PascalCase or camelCase
     * @param input - The kebab-case string to convert
     * @param capitalizeFirst - If true, the first letter will be uppercase (PascalCase), otherwise lowercase (camelCase)
     * @returns The converted string
     */
    public static kebabToCamel = (input:string, capitalizeFirst:boolean = false):string => input
        ? input
            .split('-') // Split by hyphen
            .map((word, index) => {
                if (index === 0 && !capitalizeFirst) {
                    // For camelCase, first word should be lowercase
                    return word.toLowerCase();
                }
                // Capitalize the first letter of each word
                return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
            })
            .join('') // Join the parts together
        : input
    ;

    /**
     * Is Json
     * 
     * Check if string given is json
     * @param input
     * @returns {boolean}
     */
    public static isJson = (input:string):boolean => {

        // Set result
        let result = false;

        // Check input
        if(input){

            // Validate the entire input
            try{

                // Require a complete JSON document
                JSON.parse(input);

                // Accept the input only after successful parsing
                result = true;

            }catch{

                // Keep invalid widget configuration out of JSON consumers
                result = false;

            }

        }

        // Return result
        return result;

    }

    /**
     * Decode Html
     * 
     * HTML Entity Decoder
     * 
     * @param html
     * @returns {string}
     */
    public static decodeHTML = (html:string):string => {

        // Set dom parser
        const parser = new DOMParser();

        // Parse from string
        const dom = parser.parseFromString(html, 'text/html');

        // Return text result
        return dom.documentElement.textContent ?? "";

    }

    /**
     * Get Data Attriute Name
     * 
     * @param input
     * @returns {string}
     */
    public static getDataAttributeName = (input:string):string => {

        // Set result
        let result = "";

        // Check input
        if(input.startsWith("data-")){

            // Set result
            result = input
                // Remove "data-" prefix
                .replace(/^data-/, '')
                // Process oher value
                .replace(/-([a-z])/g, (_, letter) => letter.toUpperCase())
            ;

        }

        // Return result
        return result;

    }

    /**
     * Clean
     * 
     * Clean a string by replacing accents, punctuation, spaces, etc.
     * Equivalent of the PHP version using preg_replace.
     * 
     * @param input The string to clean
     * @returns A cleaned, lowercase version of the input
     */
    public static clean = (input: string = ''):string => {

        // Set rules
        const rules: [RegExp, string][] = [
            [/[áàâãªä]/gu, 'a'],
            [/[ÁÀÂÃÄ]/gu, 'a'],
            [/[íìîï]/gu, 'i'],
            [/[ÍÌÎÏ]/gu, 'i'],
            [/[éèêë]/gu, 'e'],
            [/[ÉÈÊË]/gu, 'e'],
            [/[óòôõºö]/gu, 'o'],
            [/[ÓÒÔÕÖ]/gu, 'o'],
            [/[úùûü]/gu, 'u'],
            [/[ÚÙÛÜ]/gu, 'u'],
            [/ç/gu, 'c'],
            [/Ç/gu, 'c'],
            [/ñ/gu, 'n'],
            [/Ñ/gu, 'n'],
            [/\s+/g, '_'],
            [/–/g, '-'],                    // UTF-8 hyphen to ASCII hyphen
            [/[’‘‹›‚]/gu, ' '],             // Single quotes variations to space
            [/[“”«»„]/gu, ' '],             // Double quotes variations to space
            [/[']/gu, ''],                  // Apostrophes to nothing
            [/["“”‘’„«»]/gu, ''],           // Quotes to nothing
            [/[()]/g, ''],                  // Remove round brackets
            [/(_-_)/g, '_'],                // Normalize special underscores
        ];
    
        // Set result
        let result = input;
    
        // Iteration utiles
        for (const [pattern, replacement] of rules) {

            // Replace result
            result = result.replace(pattern, replacement);

        }
    
        // Return result
        return result.toLowerCase();
        
    }

    /**
     * Increment Character
     *
     * @param input Character to advance by one UTF-16 code unit
     * @returns {string} Next character or an empty string for empty input
     */
    public static incrementCharacter = (input:string):string => {

        // Calculate the next character
        const result = input ? String.fromCharCode(input.charCodeAt(0) + 1) : "";

        // Return result
        return result;

    }

    /**
     * Trim
     * 
     * @param str 
     * @param stringToRemove 
     * @returns {string}
     */
    public static trim = (str:string, stringToRemove:string = ""):string => {

        // Set result
        let result:string = str;

        // Check string to remove
        if(stringToRemove){

            // Set excaped
            const escaped = stringToRemove.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); // Escape special regex characters

            // Set regex
            const regex = new RegExp(`^(${escaped})+|(${escaped})+$`, 'g');

            // Replace regex
            result = result.replace(regex, '');

        }else
        // Remove space
        {

            // Trim result
            result = result.trim();

        }

        // Return result
        return result;

    }

    /**
     * Extract Hash
     * 
     * @param url 
     * @returns {string|null}
     */
    public static extractHash = (url:string):string|null => {

        // Let result
        let result:string|null = null;

        // Check url
        if(url){

            // Set match
            const match = url.match(/\.([a-f0-9]{6,})\.js$/);

            // Set match
            result = match ? match[1] : null;

        }

        // Return result
        return result;

    }

    /**
     * Is Numeric
     * 
     * @param value 
     * @returns {boolean}
     */
    public static isNumeric = (value:unknown):boolean => {

        // Set result
        return typeof value === "number"
            ? !isNaN(value) && isFinite(value)
            : typeof value === "string"
                ? value.trim() !== "" && !isNaN(Number(value))
                : false
        ;

    }

    /**
     * Break Long Hyphen Words
     * 
     * @param input 
     * @param maxLength 
     * @returns 
     */
    public static breakLongHyphenWords = (input:string, maxLength:number=16):string => {
        
        // Return result
        return input
            // Split but keep separators (space or newline)
            .split(/(\s+)/)
            .map(part => {
                // Ignore separators
                if (/^\s+$/.test(part)) {
                    return part;
                }

                // If word is too long, replace "-" by "-\n"
                if (part.length > maxLength) {
                    return part.replace(/-/g, '-\n');
                }

                return part;
            })
            .join('');
    };

    /**
     * Truncate
     * 
     * Truncate string
     * > Exemple : alignement > align...
     * 
     * @param input 
     * @param maxLength 
     * @param emphasis 
     * @param middle
     * @returns {string}
     */
    public static truncate = (input:string, maxLength:number = 8, emphasis:string = "...", middle:boolean = false):string => {

        // Set result
        let result = input;

        // Check length
        if(input && input.length > maxLength){ 

            // End truncate
            if(!middle)

                // Set result
                result = `${input.slice(0, maxLength)}${emphasis}`;

            // Middle truncate
            else{

                // Set keep
                const keep = maxLength;

                // Set start
                const start = Math.ceil(keep / 2);
                
                // Set end
                const end = Math.floor(keep / 2);
                
                // Set result
                result = `${input.slice(0, start)}${emphasis}${input.slice(input.length - end)}`;

            }

        }

        // Return input
        return result;

    }

    /**
     * Increment
     * 
     * Increment Character String (like Excel columns: A, B, ..., Z, AA, AB, ...)
     * 
     * @param value 
     * @returns {string}
     */
    public static increment = (value:string):string => {

        // Set length
        const len = value.length;
        
        // Set result
        let result = '';
        
        // Set carry
        let carry = true;

        // Iteration
        for (let i = len - 1; i >= 0; i--) {

            // Get code
            let code = value.charCodeAt(i);

            // Check
            if(carry){

                // Check code
                if (code === 90)

                    // Set result
                    result = 'A' + result;

                else{

                    // Set result
                    result = String.fromCharCode(code + 1) + result;
                    
                    // Set carry
                    carry = false;

                }

            }else

                // Set result
                result = value[i] + result;

        }

        // Return carry
        return carry ? 'A' + result : result;
            
    }

    /**
     * Increment Character (multi dimension)
     * 
     * Increment Character String (like Excel columns: A, B, ..., Z, AA, AB, ...)
     *
     * @param input
     * @returns {string}
     */
    public static incrementCharacterMd = (input: string): string => Strings.increment(input);

}
