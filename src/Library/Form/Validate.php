<?php declare(strict_types=1);
/**
 * Form
 *
 * Useful class for manipulate form
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace CrazyPHP\Library\Form;

/**
 * Dependances
 */
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\Form\Process;
use CrazyPHP\Library\Array\Arrays;
use CrazyPHP\Library\File\File;
use CrazyPHP\Library\File\Json;
use ReflectionMethod;
use Exception;

/**
 * Validate form values
 *
 * Check form values respect rules and return error / log message for client
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class Validate {

    /** Variables
     ******************************************************
     */

    /** 
     * Input (form results)
     */
    private array $values = [];

    /**
     * Only One Input
     */
    private bool $oneItemOnly = false;

    /**
     * Dispatch of action
     */
    private array $dispatch = [
        "INT"        =>  [
            "isValidHttpStatusCode",
            "isMobilePhone"
        ],
        "DECIMAL"    =>  [

        ],
        "VARCHAR"    =>  [
            "isEmail",
            "isIpAddress",
            "isValidUrl",
            "isSemanticVersioning",
            "isMobilePhone",
            "isValidStaticCallable"
        ],
        "ARRAY"      =>  [
        ],
        "BOOL"       =>  [
        ],
        "FILE"       =>  [
            "isValidFile"
        ],
        "JSON"       =>  [
        ]
    ];

    /**
     * Logs
     */
    private array $log = [];

    /**
     * Constructor
     * 
     * Ingest data
     * 
     * @param array $formResult Collection of value to process
     * @return self
     */
    public function __construct(array $formResult = []){

        # Preserve the return shape for callers submitting a single field
        $this->oneItemOnly = !empty($formResult["name"]) || !empty($formResult["type"]);

        # Process both input shapes as a collection
        $this->values = $this->oneItemOnly ? [
            $formResult
        ] : $formResult;

        # Validate every field regardless of its position in the form
        foreach($this->values as &$input){

            # Keep length-qualified types such as VARCHAR(255) supported
            $type = strtoupper(trim($input["type"]));

            # Dispatch to the validator for the declared type
            if(str_starts_with($type, "INT")){

                # Check integer input
                $this->_actionInt($input);

            }elseif(str_starts_with($type, "DECIMAL")){

                # Check decimal input
                $this->_actionDecimal($input);

            }elseif(str_starts_with($type, "BOOL")){

                # Check boolean input
                $this->_actionBool($input);

            }elseif(str_starts_with($type, "FILE")){

                # Check uploaded files
                $this->_actionFile($input);

            }elseif(str_starts_with($type, "ARRAY")){

                # Check collection input
                $this->_actionArray($input);

            }elseif(str_starts_with($type, "VARCHAR")){

                # Check text input
                $this->_actionVarchar($input);

            }elseif(str_starts_with($type, "JSON")){

                # Check JSON input
                $this->_actionJson($input);

            }

        }

    }

    /** Private Methods
     ******************************************************
     */

    /**
     * Validate Integer
     *
     * @param array $input Field definition and submitted value
     * @return void
     */
    private function _actionInt(array &$input = []):void {

        # Leave missing values for the default resolution step
        $value = $input["value"] ?? null;

        # Accept native integers and digit strings for both optional and required fields
        if($value !== null && !is_int($value) && !(is_string($value) && ctype_digit($value))){

            # Identify the invalid field without exposing its contents
            throw new CrazyException(
                "Invalid integer for field \"".($input["name"] ?? "")."\".",
                500,
                [
                    "custom_code"    =>  "validate-010"
                ]
            );

        }

    }

    /**
     * Validate Decimal
     *
     * @param array $input Field definition and submitted value
     * @return void
     */
    private function _actionDecimal(array &$input = []):void {

        # Preserve the input representation until compilation
        $value = $input["value"] ?? null;

        # Match decimal notation without accepting whitespace or scientific notation
        $decimal = is_string($value) && preg_match('/^[+-]?\d+(?:\.\d+)?$/D', $value);

        # Require a finite value for both submitted strings and processed numbers
        $valid = (is_int($value) || is_float($value) || $decimal) && is_finite((float)$value);

        # Leave missing values for the default resolution step
        if($value !== null && !$valid){

            # Identify the invalid field without exposing its contents
            throw new CrazyException(
                "Invalid decimal for field \"".($input["name"] ?? "")."\".",
                500,
                [
                    "custom_code"    =>  "validate-010"
                ]
            );

        }

    }

    /**
     * Action for varchar
     * 
     * @return void
     */
    private function _actionVarchar(array &$input = []):void {

        # Check value is same type
        if(!is_string($input['value']) && !is_numeric($input['value']))

            # New Exception
            throw new CrazyException(
                "Value of \”".$input["name"]."\” isn't a string of characters...",
                500,
                [
                    "custom_code"    =>  "validate-020",
                ]
            );

        # Run configured validators on nonempty values
        if($input["value"] !== "" && !empty($input["process"]))

            # Handle only known rules with a field validator
            foreach($input["process"] as $process){

                # Skip processing callbacks
                if(!in_array($process, $this->dispatch["VARCHAR"], true))

                    # Continue with the next rule
                    continue;

                # Resolve the validator name without repeating the is prefix
                $methodName = "_".$process;

                # Check that the field validator is available
                if(method_exists($this, $methodName))

                    # Preserve the value on successful validation
                    $this->{$methodName}($input);

            }

        # Check if required
        if( ( $input["required"] ?? false ) && !$input['value'])

            # If default value
            if($input['default'] ?? false)

                # Set default value
                $input['value'] = Process::setDefault($input["default"]);

    }

    /**
     * Action for array
     * 
     * @return array
     */
    private function _actionArray(array &$input = []){

        # Check value is same type
        if(!is_array($input['value']))

            # New Exception
            throw new CrazyException(
                "Value of \”".$input["name"]."\” isn't an array...",
                500,
                [
                    "custom_code"    =>  "validate-030",
                ]
            );

        # Check if required
        if( ( $input["required"] ?? false ) && !$input['value'])

            # If default value
            if($input['default'] ?? false)

                # Set default value
                $input['value'] = Process::setDefault($input["default"]);

    }

    /**
     * Action for boolean
     * 
     * @return void
     */
    private function _actionBool(array &$input = []):void {

        # Resolve absent input before validation
        $this->_applyRequiredDefault($input);

        # Distinguish invalid boolean strings from explicit false values
        if(filter_var($input["value"] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === null)

            # New Exception
            throw new CrazyException(
                "Invalid boolean for field \"".$input["name"]."\".",
                500,
                [
                    "custom_code"    =>  "validate-040",
                ]
            );

    }

    /**
     * Apply Required Default
     *
     * @param array $input Field definition and submitted value
     * @return void
     */
    private function _applyRequiredDefault(array &$input):void {

        # Treat zero and false as explicit input
        $missing = !isset($input["value"]) || $input["value"] === "";

        # Apply a configured default only when required
        if($missing && ($input["required"] ?? false) && isset($input["default"]))

            # Keep false and zero defaults
            $input["value"] = Process::setDefault($input["default"]);

    }

    /**
     * Action for File
     * 
     * @return array
     */
    private function _actionFile(array &$input = []){

        # Check input value
        if(!$input["value"] || empty($input["value"])){

            # If default value
            if($input['default'] ?? false)

                # Set default value
                $input['value'] = Process::setDefault($input["default"]);

        }

        # Check if required
        if(($input["required"] ?? false ) && !$input['value'] && !empty($input['value']))

            # If default value
            if($input['default'] ?? false)

                # Set default value
                $input['value'] = Process::setDefault($input["default"]);

        # Check if array file
        if(is_array($input["value"]) && File::isFileArray($input["value"])){

            # Check file is valid
            self::isValidFile($input["value"], true);

            # Set ext first time
            $ext = null;

            # Check if extension allowed
            if(isset($input["extAllow"]) && !empty($input["extAllow"]) && $input["extAllow"]){

                # set ext allow
                $extAllow = $input["extAllow"];

                # Check extAllow is array
                if(!is_array($extAllow))

                    # Convert to array
                    $extAllow = [
                        $extAllow
                    ];

                # Guess the mime type of the file
                $mimeType = File::guessMime($input["value"]["tmp_name"]);

                # Set mimetype exploded
                $mimeTypeExploded = explode("/", $mimeType);

                # Set ext
                $ext = array_search($extAllow, File::EXTENSION_TO_MIMETYPE) 
                    ? array_search($extAllow, File::EXTENSION_TO_MIMETYPE)
                    : @end($mimeTypeExploded)
                ;
                
                # Check mime type is in the extAllow
                if(!in_array(strtolower($ext), array_map("strtolower", $extAllow)))

                    # New Exception
                    throw new CrazyException(
                        "Extension \"$ext\" of the file \"".$input["value"]["name"]."\" given isn't allowed... Here the file extension allowed : ".implode(", ", $extAllow),
                        500,
                        [
                            "custom_code"    =>  "validate-050",
                        ]
                    );

            }

            # Check if omit extension
            if(isset($input["extOmit"]) && !empty($input["extOmit"]) && $input["extOmit"]){

                # set ext allow
                $extOmit = $input["extOmit"];

                # Check extOmit is array
                if(!is_array($extOmit))

                    # Convert to array
                    $extOmit = [
                        $extOmit
                    ];

                # check if ext already set
                if($ext === null){

                    # Guess the mime type of the file
                    $mimeType = File::guessMime($input["value"]["tmp_name"]);

                    # Set mimetype exploded
                    $mimeTypeExploded = explode("/", $mimeType);
        
                    # Set ext
                    $ext = array_search($extOmit, File::EXTENSION_TO_MIMETYPE) 
                        ? array_search($extOmit, File::EXTENSION_TO_MIMETYPE)
                        : @end($mimeTypeExploded)
                    ;

                }
            
                # Check mime type is in the extAllow
                if(in_array(strtolower($ext), array_map("strtolower", $extOmit)))

                    # New Exception
                    throw new CrazyException(
                        "Extension \"$ext\" of the file \"".$input["value"]["name"]."\" given is omited... Here the other file extension not allowed : ".implode(", ", $extOmit),
                        500,
                        [
                            "custom_code"    =>  "validate-060",
                        ]
                    );

            }

        }

    }

    /**
     * Action for json
     * 
     * @return void
     */
    private function _actionJson(array &$input = []):void {

        # Resolve absent input before checking the JSON text
        $this->_applyRequiredDefault($input);

        # Preserve already decoded values and optional empty fields
        if(is_string($input["value"] ?? null) && $input["value"] !== "" && !Json::check($input["value"]))

            # Report malformed JSON without echoing the payload
            throw new CrazyException(
                "Invalid JSON for field \"".$input["name"]."\".",
                500,
                [
                    "custom_code"    =>  "validate-020",
                ]
            );

        # Check process
        if(!empty($input['process'] ?? null))

            # Iteration process
            foreach($input['process'] as $process){

                # Prepare method name
                $methodName = "_is".ucfirst($process);

                # Check methods exists
                if(
                    method_exists($this, $methodName) && 
                    in_array($process, $this->dispatch['JSON'])
                )

                    # Process value
                    $input['value'] = $this->{$methodName}($input);

            }

    }

    /** Public Methods
     ******************************************************
     */

    /**
     * Get Result
     * 
     * Return result
     * 
     * @return array
     */
    public function getResult():array {

        # Return value
        return $this->oneItemOnly ?
            $this->values[array_key_first($this->values)] :
                $this->values;

    }

    /** Public Static Methods
     ******************************************************
     */

    /** 
     * Get Result Summary
     * 
     * Return a result summary as {<parameter>:<value>}
     * 
     * @param array $inputs
     * @param bool $upperCaseOnName Define if name will be process with upper case
     * @param bool $rawName Keep name as is
     * @return array
     */
    public static function getResultSummary(array $inputs = [], bool $upperCaseOnName = true, bool $rawName = false):array {

        # Declare result
        $result = [];

        # Check empty
        if(empty($inputs))

            # Return result
            return $result;

        # Iteration of input
        foreach($inputs as $input)

            # Check name of input
            if($input['name'] ?? false){

                # Check raw name
                if($rawName)

                    # Set name
                    $name = $input["name"];

                # Beautify the name
                else{

                    # Prepare name
                    $name = str_replace(
                        "_",
                        " ",
                        Process::camelToSnake($input['name'])
                    );

                    # Check upper case
                    if($upperCaseOnName)

                        # Uppper cas on name
                        $name = ucwords($name);

                }

                # Check value is a password
                if($input['type'] === "PASSWORD")
                    
                    # Transform 
                    $value = $input['value'] ?
                        "*****" :
                            null;

                else
                # Check value is a password
                if($input['type'] === "ARRAY"){

                    # Check raw
                    if($input["raw"] ?? false)

                        # Set value
                        $value = $input['value'];

                    # Else encode in json
                    else
                    
                        # Transform 
                        $value = json_encode($input['value']);

                # Process value
                }else
                    
                    # Check value
                    $value = $input['value'] ?
                        $input['value'] :
                            null;

                # Add current input in result collection
                $result[$name] = $value;

            }

        # Return result
        return $result;

    }

    /**
     * Is Items In
     *  
     * Check items is in conditions collection
     * Check also if required value isn't missing
     * 
     * @param array $inputs Input to check
     * @param array $conditions Collection of data to compare with
     * @return bool
     */
    public static function isItemsIn(array $inputs = [], array $conditions = []):bool {

        # Declare Result & inputMissing & inputExtra
        $result = true;

        # Check inputs and conditions
        if(empty($inputs) || empty($conditions))
            return $result;

        # Check if only one value
        if( ( $inputs['name'] ?? false ) || ( $inputs['type'] ?? false ))

            # Put input in an array
            $inputs = [
                $inputs
            ];

        # Iteration of input
        foreach($inputs as $kInput => $input){
        
            # Get corresponding condition
            $condition = Arrays::filterByKey($conditions, "name", $input["name"]);
            
            # Check condition
            if(!empty($condition)){

                # Iteration des condition
                foreach($condition as $k => $v)

                    # Unset value
                    unset($conditions[$k]);

                # Unset current input
                unset($inputs[$kInput]);

            }

        }

        # Check inputs
        if(!empty($inputs))

            $result = false;

        # Check required conditions
        elseif(!empty($conditions))

            # Iteration des conditions
            foreach($conditions as $condition)

                # Check required
                if($condition["required"] ?? false)

                    # Update result
                    $result = false;

        # Return result
        return $result;

    }

    /** Public Static Methods
     ******************************************************
     */

    /**
     * Is Valid Http Status Code
     * 
     * Check int is valid http status code
     * 
     * @param int $code
     * @return bool
     */
    public static function isValidHttpStatusCode(int $code = 200):bool {

        # Set result
        $result = false;

        # Check code
        if($code && $code >= 100 && $code <= 599)

            # Set result
            $result = true;

        # Return result
        return $result;

    }

    /**
     * Is Email
     * 
     * Check string is email
     * 
     * @param string $input String to check
     * @return bool
     */
    public static function isEmail(string $input = ""):bool {

        return filter_var($input, FILTER_VALIDATE_EMAIL) ? true : false;

    }

    /**
     * Is Ip Adress
     * 
     * Check string is ip adress
     * 
     * @param string $input String to check
     * @return bool
     */
    public static function isIpAddress(string $input = ""):bool {

        return filter_var($input, FILTER_VALIDATE_IP) ? true : false;

    }

    /** Private Methods | is...
     ******************************************************
     */

    /**
     * Is Email
     * 
     * Check string is email
     * 
     * @param array $input Input to validate
     * @return void
     */
    private function _isEmail(array &$input = []):void {

        # Verify the submitted address
        if(!filter_var($input["value"], FILTER_VALIDATE_EMAIL))

            # Identify the field without exposing personal data
            throw new CrazyException(
                "Invalid email for field \"".$input["name"]."\".",
                500,
                [
                    "custom_code"    =>  "validate-070",
                ]
            );

    }

    /**
     * Validate HTTP URL
     *
     * @param string $input Absolute URL without embedded credentials
     * @return bool
     */
    public static function isHttp(string $input = ""):bool {

        # Check the URL and its scheme
        $result = self::_webUrl($input, "http");

        # Return result
        return $result;

    }

    /**
     * Validate HTTPS URL
     *
     * @param string $input Absolute URL without embedded credentials
     * @return bool
     */
    public static function isHttps(string $input = ""):bool {

        # Check the URL and its scheme
        $result = self::_webUrl($input, "https");

        # Return result
        return $result;

    }

    /**
     * Validate URL
     *
     * @param array $input Form field with a URL value
     * @return bool
     */
    public static function isValidUrl(array $input = []):bool {

        # Prepare result
        $result = false;

        # Read the optional field value
        $value = $input["value"] ?? null;

        # Preserve support for non-web schemes
        $result = is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false;

        # Check the submitted value
        if(!$result)

            # Avoid disclosing submitted URLs in exceptions
            throw new CrazyException(
                "Expected a valid URL.",
                400,
                [
                    "custom_code"    =>  "validate-070",
                ]
            );

        # Return result
        return $result;

    }

    /**
     * Check Simple Text
     *
     * Accept Unicode letters, combining marks, numbers and ordinary spaces.
     * Escape the value separately for its output context.
     *
     * @param string $input Text to check
     * @return bool
     */
    public static function isClean(string $input = ""):bool {

        # Require at least one letter or number and reject invalid UTF-8
        $result = preg_match('/\A *[\p{L}\p{N}][\p{L}\p{M}\p{N} ]*\z/u', $input) === 1;

        # Return result
        return $result;

    }

    /**
     * Is Valid File
     * 
     * Check if the file is a valid file
     * 
     * @param array $file give content from file $_FILE
     * @param bool $exception
     * @return bool
     */
    public static function isValidFile(array $file = [], bool $exception = false):bool {

        # Set result
        $result = true;

        try {
    
            // Undefined | Multiple Files | $_FILES Corruption Attack
            // If this request falls under any of them, treat it invalid.
            if (
                !isset($file['error']) ||
                is_array($file['error'])
            ) {
                throw new Exception('File contains errors');
            }
        
            // Check $file['error'] value.
            switch ($file['error']) {
                case UPLOAD_ERR_OK:
                    break;
                case UPLOAD_ERR_NO_FILE:
                    throw new Exception('No file sent');
                case UPLOAD_ERR_INI_SIZE:
                case UPLOAD_ERR_FORM_SIZE:
                    throw new Exception('Exceeded filesize limit');
                default:
                    throw new Exception('Unknown errors');
            }
        
            // You should also check filesize here. 
            if ($file['size'] > 1000000) {
                throw new Exception('Exceeded filesize limit');
            }
        
            // DO NOT TRUST $file['mime'] VALUE !!
            // Check MIME Type by yourself.
            /* $finfo = new finfo(FILEINFO_MIME_TYPE);
            if (false === $ext = array_search(
                $finfo->file($file['tmp_name']),
                array(
                    'jpg' => 'image/jpeg',
                    'png' => 'image/png',
                    'gif' => 'image/gif',
                ),
                true
            )) {
                throw new Exception('Invalid file format');
            } */
        
            // You should name it uniquely.
            // DO NOT USE $file['name'] WITHOUT ANY VALIDATION !!
            // On this example, obtain safe unique name from its binary data.
            /* if (!move_uploaded_file(
                $file['tmp_name'],
                sprintf('./uploads/%s.%s',
                    sha1_file($file['tmp_name']),
                    $ext
                )
            )) {
                throw new Exception('Failed to move uploaded file.');
            } */
        
        } catch (Exception $e) {
        
            # Check Exception
            if($exception)
            
                # Set result
                throw new CrazyException($e->getMessage(), 500);

            else

                # Set result
                $result = false;
        
        }
        
        # Return result
        return $result;

    }

    /**
     * Is Regex
     * 
     * Check if string given is regex
     * 
     * @param string $pattern
     * @return bool
     */
    public static function isRegex(string $pattern):bool {

        # Set result
        $result = false;

        # Check pattern
        if($pattern){

            # Test the pattern by using it in preg_match
            $result = @preg_match($pattern, '') !== false;

        }
    
        # Return result
        return $result;

    }

    /**
     * Is Semantic Versioning
     * 
     * @param string $version
     * @return bool
     */
    public static function isSemanticVersioning(string $version):bool {

        # Set result
        $result = false;

        # Set regex
        $regex = 
            '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)' .
            '(?:-((?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?' .
            '(?:\+([0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*))?$/'
        ;

        # Check regex 
        if(preg_match($regex, $version) > 0)

            # Set result
            $result = true;

        # Return regex
        return $result;

    }

    /**
     * Is Mobile Phone
     * 
     * @source https://stackoverflow.com/questions/22378736/regex-for-mobile-number-validation
     * 
     * @param string|int $input
     * @return bool
     */
    public static function isMobilePhone(string|int $input):bool {

        # Set result
        $result = false;

        # Check input
        if($input){

            # Set pattern
            $pattern = '/^(\+\d{1,3}[- ]?)?\d{10}$/';

            # Regex test
            if(preg_match($pattern,(string)$input))

                # Set result
                $result = true;

        }

        # Return result
        return $result;
           
    }

    /**
     * isStaticMethod
     * 
     * @param string $input
     */
    public static function isStaticMethod(string $input):bool {

        # Set result
        $result = true;

        # Must contain ::
        if(!str_contains($input, '::'))

            # Set result
            $result = false;

        else{

            # Explode input
            [$class, $method] = explode('::', $input, 2);

            # Validate class
            if(!class_exists($class))

                # Set result
                $result = false;

            else
            # Validate method
            if(!method_exists($class, $method))

                # Set result
                $result = false;

            # Else
            else{

                # Ensure method is static
                $reflection = new ReflectionMethod($class, $method);

                # Set result
                $result = $reflection->isStatic();

            }

        }

        # Return result
        return $result;

    }

    /** Private Static Methods
     ******************************************************
     */

    /**
     * Check Web URL
     *
     * @param string $input Submitted URL
     * @param string $scheme Required lowercase scheme
     * @return bool
     */
    private static function _webUrl(string $input, string $scheme):bool {

        # Check absolute URLs and exclude ambiguous authority syntax
        $result = str_starts_with(strtolower($input), $scheme."://")
            && !str_contains($input, "\\")
            && filter_var($input, FILTER_VALIDATE_URL) !== false
            && parse_url($input, PHP_URL_USER) === null
        ;

        # Return result
        return $result;

    }

}
