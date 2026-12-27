<?php declare(strict_types=1);
/**
 * State
 *
 * Classes for manipulate state
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace CrazyPHP\Library\State;

/**
 * Dependances
 */
use CrazyPHP\Library\Exception\HttpStatusCode;
use CrazyPHP\Library\State\Components\Form;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\Form\Validate;
use CrazyPHP\Library\Form\Process;
use CrazyPHP\Exception\CatchState;
use CrazyPHP\Library\Array\Arrays;
use CrazyPHP\Library\String\Color;
use CrazyPHP\Library\Cache\Cache;
use CrazyPHP\Library\File\Config;
use CrazyPHP\Library\String\Url;
use CrazyPHP\Library\Form\Query;
use CrazyPHP\Library\File\File;
use CrazyPHP\Core\ApiResponse;
use CrazyPHP\Core\Controller;
use CrazyPHP\Model\Context;
use CrazyPHP\Model\Env;
use Exception;

/**
 * Page
 *
 * Class for manage page state
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class Page {

    /** Private parameters
     ******************************************************
     */

    /** @var array $options */
    private $options = [];

    /** @var mixed $result */
    private mixed $result = [];

    /** @var int $status_code code */
    private int $status_code = 200;

    /** @var array $errors */
    private $errors = [];

    /** @var array $ui */
    private $ui = [];

    /** @var array $api */
    private $api = [];

    /** @var array $events */
    private $events = [];

    /**
     * Constructor
     * 
     * Construct
     * 
     * @param array $options
     * @return self
     */
    public function __construct(array $options = []){

        # Check If Catch State With Uuid
        $this->checkIfCatchStateWithUuid();

        # Fill options
        $this->_fillOptions($options);

    }

    /** Public methods
     ******************************************************
     */

    /**
     * Push Color Schema
     * 
     * @source https://github.com/leonardorafael/material-dynamic-colors
     * @param string $source
     * @return self
     */
    public function pushColorSchema(string $source = ""):Page {

        # Get color source
        $appSource = Config::getValue("Style.materialDynamicColors.source");

        # Check source
        if(!$source){

            # Get url parameter
            $source = $appSource;

        }else
        # Check source
        if($source && Color::isValid($source)){

            # Set language in response
            $this->pushUiContent("materialDynamicColors.source", $source);

        }

        # Return self
        return $this;

    }

    /**
     * Push Title
     * 
     * @param string $title
     * @return self
     */
    public function pushTitle(string $title = ""):Page {

        # Set language in response
        $this->pushUiContent("title", $title);

        # Return self
        return $this;

    }

    /**
     * Push UI Content
     * 
     * @param string $key
     * @param mixed $value
     * @param bool $createIfNotExists Replace content is already exists
     * @return Page
     */
    public function pushUiContent(string $key, mixed $value, bool $createIfNotExists = true):Page {

        # Set content
        $result = Arrays::setKey($this->ui, $key, $value, $createIfNotExists);

        # Check
        if(!$result)
        
            # New Exception
            throw new CrazyException(
                "Key \"$key\" do not exists in UI content of the current page state. Switch parameter to \"createIfNotExists\" for fixing it.", 
                500,
                [
                    "custom_code"    =>  "state-page-001",
                ]
            );

        # Return self
        return $this;

    }

    /**
     * Push Api Content
     * 
     * @param string $key
     * @param mixed $value
     * @param bool $createIfNotExists Replace content is already exists
     * @return Page
     */
    public function pushApiContent(string $key, mixed $value, bool $createIfNotExists = true):Page {

        # Set content
        $result = Arrays::setKey($this->api, $key, $value, $createIfNotExists);

        # Check
        if(!$result)
        
            # New Exception
            throw new CrazyException(
                "Key \"$key\" do not exists in UI content of the current page state. Switch parameter to \"createIfNotExists\" for fixing it.", 
                500,
                [
                    "custom_code"    =>  "state-page-001",
                ]
            );

        # Return self
        return $this;

    }

    /**
     * Push Results
     * 
     * Push results in content
     * 
     * @param mixed $result
     * @param ?string $entity
     * @return Page
     */
    public function pushResults(mixed $result = [], ?string $entity = null):Page {

        # Declare result
        $resultTemp = [];

        # Check entity
        if($entity !== null && $entity)

            # Push result
            $resultTemp[$entity] = $result;

        # If no entity
        else

            # Push result
            $resultTemp = $result;

        # Merge to result
        $this->result = is_array($resultTemp)
            ? Arrays::mergeMultidimensionalArraysBis(true, $this->result, $resultTemp)
            : $resultTemp
        ;

        # Return self
        return $this;

    }

    /**
     * Push Results
     * 
     * Push results in content
     * 
     * @param string $key
     * @param mixed $result
     * @return Page
     */
    public function pushResultsWithKey(string $key, mixed $result = []):Page {

        # Set value
        Arrays::setKey($this->result, $key, $result);

        # Return self
        return $this;

    }

    /**
     * Get Results
     * 
     * @param string $key
     * @return mixed
     */
    public function getResults(string $key = "*"):mixed {

        # Check key
        if($key === "*" || !$key)

            # Set result
            $result = $this->result;

        else

            # Set result
            $result = Arrays::getKey($this->result, $key);

        # Return result
        return $result;

    }

    /**
     * Push Form
     * 
     * Push form in content
     * 
     * @param array $form Form parameters
     * @return Page
     */
    public function pushForm(array $form = []):self {

        # Form
        $form = new Form($form);

        # Get result
        $formRender = $form->render();

        # Get id
        $formId = $form->getId();

        # Assign an available key to anonymous forms
        if($formId === "")

            # Keep any explicitly named forms
            $formId = $this->_nextUiKey($this->ui["forms"] ?? []);

        # Push in ui
        $this->pushUiContent("forms.$formId", $formRender);

        # Check if filter
        if($form->isFilter()){

            # Set result
            $result = [
                "id"        =>  $form->getId(),
                "values"    =>  []
            ];
            
            # Get items
            foreach($form->getItems() as $item){

                # Get name
                $name = $item["name"];

                # Is Multiple
                $isMultiple = Process::bool($item["multiple"] ?? false);

                # Check name
                if($name ?? false){

                    # Check if value stored in get
                    if(
                        (
                            $isMultiple && 
                            isset($_GET["filters"][$result["id"]][$name.($isMultiple ? "[]" : "")])
                        ) || 
                        isset($_GET["filters"][$result["id"]][$name])
                    ){

                        # Get value
                        $value = $_GET["filters"][$result["id"]][$name."[]"] ?? $_GET["filters"][$result["id"]][$name] ?? null;

                        # Keep explicit zero filters when rebuilding the page from the query
                        if($value || $value === "0" || $value === 0){

                            # Set values
                            $result["values"][$name] = $form->processItem($value, $item);

                        }

                    }

                }
                

            }

            # Push value into state
            $this->pushUiContent("partials.forms.".$result["id"], $result);

        }

        # Return self
        return $this;

    }

    /**
     * Push Partial State
     * 
     * Push partial state in content
     * 
     * @param string $partialId Partial id
     * @param mixed $data
     * @return Page
     */
    public function pushPartialState(string $partialId = "", mixed $data = []):self {

        # Assign an available key to anonymous partials
        if($partialId === "")

            # Preserve named partials
            $partialId = $this->_nextUiKey($this->ui["partials"] ?? []);

        # Push in ui
        $this->pushUiContent("partials.$partialId", $data);

        # Return self
        return $this;

    }

    /**
     * Push Redirection
     * 
     * Push event of type redirection
     * @param string $nameOrUrl
     * @param bool $openInNewTab Open into a new page
     * @param ?array $arguments Arguments
     * @return self
     */
    public function pushRedirection(string $nameOrUrl, bool $openInNewTab = false, ?array $arguments = null):self {

        # Set temp
        $temp = null;

        # Check url
        if($nameOrUrl){

            # If is external
            if(Url::isExternal($nameOrUrl))

                # Set url
                $temp["url"] = $nameOrUrl;

            # If is internal
            else{

                # Check if "/"
                (str_starts_with($nameOrUrl, "/"))

                    # Set url
                    ? ($temp["url"] = $nameOrUrl)

                    # Set name
                    : $temp["name"] = $nameOrUrl
                    
                ;

                # Check parameters
                if(is_array($arguments) && !empty($arguments)){

                    # Set arguments
                    $temp["arguments"] = $arguments;

                }

            }

            # Check openInNewTab
            if($openInNewTab)

                # Set target
                $temp["target"] = "_blank";

        }

        # Push event
        $this->pushEvent([
            "type"    =>  "redirect",
        ] + $temp);

        # Return self
        return $this;

    }

    /**
     * Push Event
     * 
     * Push event in state
     * @param array $eventInput
     * @return self
     */
    public function pushEvent(array $eventInput = []):self {

        # Check event input
        if(!empty($eventInput)){

            # Push into event
            $this->events[] = $eventInput;

        }

        # Return self
        return $this;
    }

    /**
     * Push Context
     * 
     * Push config in state
     * 
     * @param bool $trigger
     * @return Page
     */
    public function pushContext(bool $trigger = true):self {

        # Swith value in options
        $this->options["context"] = $trigger;

        # Return self
        return $this;

    }

    /**
     * Push Cookie
     * 
     * Push cookie in state
     * 
     * @param bool $trigger
     * @return Page
     */
    public function pushCookie(bool $trigger = true):self {

        # Swith value in options
        $this->options["cookie"] = $trigger;

        # Return self
        return $this;

    }

    /**
     * Push Config
     * 
     * Push config in state
     * 
     * @param bool|string|array $configs
     * @return Page
     */
    public function pushConfig(bool|string|array $configs = true):self {

        # Check if string
        if(is_string($configs))

            # Convert to array
            $configs = [
                $configs
            ];

        # Push config
        $this->options["config"] = $configs;

        # Return self
        return $this;

    }

    /**
     * Set Status Code
     * 
     * @param int $status_code
     * @return Page
     */
    public function setStatusCode(int $status_code = 200, $errorOption = []):self {

        # Check status code
        if(Validate::isValidHttpStatusCode($status_code)){

            # Set status code
            $this->status_code = $status_code;

            # Check code is error
            if($this->status_code >= 400 && $this->status_code <= 599){

                # Check error option
                if(empty($errorOption)){

                    # Check if option is empty
                    $file = File::open("@crazyphp_root/resources/Yml/HttpStatusCode.yml");

                    # Get default
                    $errorOption = $file["HttpStatusCode"]["default"] ?? [];

                }

                # Push code in error options
                $errorOption["code"] = $status_code;

                # Push error
                $this->pushError($errorOption);

            }

        }

        # Return self
        return $this;

    }

    /**
     * Push Error
     * 
     * @param array $options = [
     *      "code",
     *      "type",
     *      "detail",
     *      "_status_code",
     * ]
     * @return Page
     */
    public function pushError(array $options = []):self {

        # Check code
        if(isset($options["code"]) ?? false){

            # Check code is string
            if(is_string($options["code"]) || $options["code"] == 0)

                # Set code as int
                $options["code"] = 500;

            # Get error
            $errorContent = HttpStatusCode::get($options["code"], $options);

            # Check error content
            if(!empty($errorContent))

                # Push in error
                $this->errors[] = $errorContent;

        }

        # Return self
        return $this;

    }

    /**
     * Push Exception
     * 
     * @param Exception $exception
     * @return Page
     */
    public function pushException(Exception $exception):self {

        # Prepare option
        $options = [
            "code"      =>  $exception->getCode(),
            "detail"    =>  $exception->getMessage(),
        ];

        # Push error in state
        $this->pushError($options);

        # Return self
        return $this;

    }

    /**
     * Push Errors
     * 
     * @param array $errors
     * @return Page
     */
    public function pushErrors(array $errors = []):self {

        # Check $errors
        if(!empty($errors))

            # Iteration errors
            foreach($errors as $error)

                # Check error
                if(is_array($errors))

                    # Push error
                    $this->pushError($error);

        # Return self
        return $this;

    }

    /**
     * Get Status Code
     * 
     * @return int
     */
    public function getStatusCode():int {

        # Set result
        $result = $this->status_code;

        # Return result
        return $result;

    }

    /**
     * Render
     * 
     * Get result
     * 
     * @return mixed
     */
    public function render():mixed {

        # Set result
        $result = $this->result;

        # Check error
        if(!empty($this->errors))

            # Push errors
            $result["errors"] = $this->errors;

        # Check if context
        if($this->options["context"] ?? false)
        
            # Push context
            $result["_context"] = Context::get();

        # Check if cookie
        if($this->options["cookie"] ?? false)
        
            # Push context
            $result["_cookies"] = $_COOKIE;

        # Check if configs
        if($this->options["config"] ?? false)

            # Push config
            $result["_config"] = $this->_getConfigs(
                $this->options["config"] === true
                    ? []
                    : ( is_array($this->options["config"])
                            ? $this->options["config"] 
                            :[
                                $this->options["config"]
                            ]
                    )
            );

        # Check ui
        if(!empty($this->ui))

            # Push ui
            $result["_ui"] = $this->ui;

        # Check api
        if(!empty($this->api))

            # Push ui
            $result["_api"] = $this->api;

        # Check events
        if(!empty($this->events))

            # Push errors
            $result["_events"] = $this->events;

        # Check if catch state enable
        $this->_catchState($result);

        # Return result
        return $result;

    }

    /** Private methods
     ******************************************************
     */

    /**
     * Fill Options
     * 
     * Fill options given
     * 
     * @param array $options
     * @return void
     */
    public function _fillOptions(array $options):void {

        // Check options
        $this->options = self::DEFAULT_OPTIONS;

        // Check options given
        if(!empty($options))

            # Iteration options
            foreach($options as $k => $v)

                # Check k in options
                if(array_key_exists($k, $this->options))

                    # Set value in option
                    $this->options[$k] = $v;

    }

    /**
     * Get Configs
     * 
     * Return configs
     * 
     * @param array $configs 
     * @return array
     */
    public function _getConfigs(array $configs):array {

        # Set result
        $result = [];

        # Get config
        $result = Config::get($configs);

        # Return result
        return $result;

    }

    /**
     * Catch State
     * 
     * Check catch state
     * 
     * @param mixed $result of the page state
     * @return void
     */
    private function _catchState(mixed $result = []):void {

        # Check env
        if(
            Env::has(static::ENV_CATCH_STATE) && 
            Env::get(static::ENV_CATCH_STATE)
        ){

            # New exception
            throw new CatchState("", 0, $result);

        }else
        # Return state if env ?catch_state=true
        if(
            isset($_GET["catch_state"]) && 
            $_GET["catch_state"]
        ){

            # Set response
            /** @disregard P1119 */
            (new ApiResponse())
                ->setStatusCode(200)
                ->pushContent("", $result)
                ->pushContext()
                ->send();

            # Stop script
            exit;

        }

    }

    /**
     * Check If Catch State With Uuid
     * 
     * @return void
     */
    private function checkIfCatchStateWithUuid():void {

        # Check for an initial page state request
        if(($_COOKIE[Page::COOKIE_UUID_STATE] ?? null) && Process::bool($_GET[static::ENV_CATCH_STATE] ?? false)){

            # Open the state cache
            $cacheInstance = new Cache();

            # Read the browser state identifier
            $uuid = $_COOKIE[Page::COOKIE_UUID_STATE];

            # Restrict the lookup to the requested route
            $cacheKey = static::getCacheKey($uuid);

            # Read the matching page state
            $result = $cacheInstance->get($cacheKey, null);

            # Ignore missing or differently scoped state
            if(is_array($result)){

                # Consume the state once even if another response restores the cookie
                $cacheInstance->delete($cacheKey);

                # Identify the consumed state
                $result["_uuid"] = $uuid;

                # Send the matching page state and clear its cookie
                /** @disregard P1119 */
                (new ApiResponse())
                    ->setStatusCode(200)
                    ->pushContent("", $result)
                    ->addCookie(Page::COOKIE_UUID_STATE, "")
                    ->send();

                # Finish the state response
                exit;

            }

        }

    }

    /** Public static methods
     ******************************************************
     */

    /**
     * Get Cache Key
     *
     * Bind an initial HTML state to its route and resolved path.
     *
     * @param string $uuid Browser state identifier
     * @return string Route-specific state cache key
     */
    public static function getCacheKey(string $uuid):string {

        # Prepare a key shared by HTML rendering and state retrieval
        $result = $uuid."_".hash("sha256", serialize([
            Context::getCurrentRoute("name"),
            Context::getCurrentRoute("route"),
            Context::getCurrentRoute("parameters"),
        ]));

        # Return result
        return $result;

    }

    /**
     * Get State
     * 
     * Get State for Router Api
     * 
     * @param array $options Option
     * @return array
     */
    public static function getState(array $options = [], array $currentItems = []):array {

        # Set result
        $result = [];

        # Class name
        $classname = Query::get()["filters"]["name"] ?? false;

        # Check controller in options
        if(
            $classname &&
            method_exists("App\Controller\App\\".$classname, "get")
        ){

            # Preserve the enclosing request during nested page rendering
            $previous = [
                static::ENV_CATCH_STATE      =>  Env::get(static::ENV_CATCH_STATE, true),
                "parameters_url_override"    =>  Env::get("parameters_url_override", true)
            ];

            # Render with the requested arguments
            try{

                # Current request data
                $currentRequestData = Controller::getHttpRequestData();
 
                # Set env to catch state
                Env::set([
                    static::ENV_CATCH_STATE      =>  true,
                    # "http_request_data_override"    =>  $currentRequestData["options"]["arguments"] ?? []
                    "parameters_url_override"    =>  $currentRequestData["options"]["arguments"] ?? []
                ]);

                # Prepare method string
                $method = "App\Controller\App\\$classname::get";

                # Execute method
                $method([]);

            }catch(CatchState $e){

                # Capture the state returned by the rendered page
                $result = $e->getState();

            }finally{

                # Restore both settings even when a controller fails
                foreach($previous as $key => $value){

                    # Remove settings introduced for this request
                    if($value === null)

                        # Restore an absent setting
                        Env::remove($key);

                    else

                        # Restore the previous value
                        Env::set([$key => $value]);

                }

            }

        }

        # Return result
        return $result;

    }

    /** Public constants
     ******************************************************
     */

    public const DEFAULT_OPTIONS = [
        // HTML Template
        "template"    =>  [
            "path"       =>  null,
            "content"    =>  null,
        ],
        // Have context
        "context"     =>  false,
        // Cookie
        "cookie"      =>  false,
        // Config => ["app", "router"...]
        "config"      =>  false
    ];

    /** @var string ENV_CATCH_STATE  */
    public const ENV_CATCH_STATE = "catch_state";

    /** @var string COOKIE_UUID_STATE  */
    public const COOKIE_UUID_STATE = "crazy_state_uuid";

    /**
     * Next UI Key
     *
     * Select the first unused alphabetical key for an anonymous entry.
     *
     * @param array $entries Existing entries
     * @return string
     */
    private function _nextUiKey(array $entries):string {

        # Start with the first anonymous key
        $result = "A";

        # Skip keys already assigned to named or anonymous entries
        while(array_key_exists($result, $entries))

            # Advance from Z to AA when needed
            $result = str_increment($result);

        # Return result
        return $result;

    }

}
