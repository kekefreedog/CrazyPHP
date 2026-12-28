<?php declare(strict_types=1);
/**
 * Core
 *
 * Critical function of your crazy application
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace CrazyPHP\Core;

/**
 * Dependances
 */
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;
use Psr\Http\Message\ServerRequestInterface;
use Nyholm\Psr7\Response as Psr17Response;
use Psr\Http\Message\ResponseInterface;
use CrazyPHP\Exception\CrazyException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\StreamInterface;
use CrazyPHP\Library\File\Composer;
use CrazyPHP\Library\Time\DateTime;
use CrazyPHP\Library\Html\Cookie;
use CrazyPHP\Library\File\Config;
use CrazyPHP\Library\State\Page;
use CrazyPHP\Library\File\File;
use CrazyPHP\Library\File\Json;
use CrazyPHP\Model\Context;

/**
 * Response
 *
 * Class for manage your http response...
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class Response {

    /** Public parameters
     ******************************************************
     */

    /** @var ?Psr17Factory $instance */
    public $instance = null;

    /** @var ?StreamInterface $content */
    public $content = null;

    /** @var ?int $statutCode */
    public $statutCode = 200;

    /** @var ?ResponseInterface $response */
    public $response = null;

    /** @var ?ServerRequestInterface $request */
    public ?ServerRequestInterface $request = null;

    /** @var array */
    public $header = [];

    /** Public parameters
     ******************************************************
     */

    /** @var array $_cookies */
    private array $_cookies = [
        "delete"    =>  [],
        "add"       =>  [],
    ];

    /** @var array */
    private array $postResponseCollection = [];

    /**
     * Constructor
     * 
     * @param mixed $request
     * @return self
     */
    public function __construct(mixed $request = null){

        # Check no blocker
        $this->checkBlocker();

        # Set request
        if($request instanceof ServerRequestInterface) $this->request = $request;

        # New instance
        $this->instance = new Psr17Factory();

        # Extra Infos In Header
        $this->extraInfoInHeader();

        # Check Post Response (onTerminate) 
        $this->checkPostResponse();
        
    }

    /** Public methods
     ******************************************************
     */

    /**
     * Set content
     * 
     * Set content of response
     * 
     * @param mixed $body
     * @return self
     */
    public function setContent(mixed $body = ""):self {

        # Check if array
        if(is_array($body))

            # Check if know format
            if(isset(File::MIMTYPE_TO_CLASS[self::getContentType()])){

                # Get instance
                $instance = File::MIMTYPE_TO_CLASS[self::getContentType()];

                # Encode body
                $body = $instance::encode($body);
            
            }

        # Get type object
        if(gettype($body) == "object" && method_exists($body, "getPath")){
            
            # Set Stream
            $stream = $this->instance->createStreamFromFile($body->getPath());

            # Set content type
            $this->setContentType($body->getMimeType());

        }else
        # Get type object
        if(is_resource($body))
            
            # Set Stream
            $stream = $this->instance->createStreamFromResource($body);
            
        else
        # Create stream
        if($body instanceof StreamInterface)

            # Set stream
            $stream = $body;
            
        else
        # If String
        if(is_string($body))
        
            # Set Stream
            $stream = $this->instance->createStream($body);

        else
        # Check array
        if(is_array($body))

            # Encode
            $stream = $this->instance->createStream(Json::encode($body));
                
        else

            # New error
            throw new CrazyException(
                "Body given is not valid type", 
                500,
                [
                    "custom_code"    =>  "core-001",
                ]
            );

        # Set content
        $this->content = $stream;

        # Return self
        return $this;

    }

    /**
     * Set content type
     * 
     * Set content type of the response
     * 
     * @param string $name Type of content
     * @param string|null $charset Character settings of the content type
     * @return self
     */
    public function setContentType(string $name = "html", string|null $charset = "UTF-8"):self {

        # Check name
        if(!$name)

            # Return self
            return $this;

        # Check name is in extenson to mimetype
        if(array_key_exists(strtolower($name), File::EXTENSION_TO_MIMETYPE))

            # Set name
            $name = File::EXTENSION_TO_MIMETYPE[$name];

        else

            # Set name
            $name = $name;

        # Check charset
        if($charset !== null)

            $name .= "; charset=$charset";

        # Push name in header
        $this->header["content-type"] = $name;

        # Return self
        return $this;

    }

    /**
     * Get content type
     * 
     * Get content type of response
     * 
     * @param bool $hideCharset
     * @return string
     */
    public function getContentType(bool $hideCharset = true):string {

        # Set result
        $result = "";

        # Check content-type is set
        if(isset($this->header["content-type"]))
        
            # Set result
            $result = $this->header["content-type"];

        # Check withCharset
        if($hideCharset)

            $result = explode("; ", $result, 2)[0];

        # Return result
        return $result;

    }

    /**
     * Add Header
     *
     * Preserve the concrete response type when chaining subclass methods.
     *
     * @param string $name Name of the header
     * @param string|bool|null $value Value of the header
     * @return static Current response instance
     */
    public function addHeader(string $name = "", string|bool|null $value = ""):static {

        # Prepare result
        $result = $this;

        # Set the header on the current response
        $this->header[$name] = $value;

        # Return result
        return $result;

    }

    /**
     * Add Last Modified
     * 
     * Add Last Modified date in header
     * @param DateTime|\DateTime|null $datetime Date time of the last modification on current content
     * @return self
     */
    public function addLastModified(DateTime|\DateTime|null $datetime = null):self {

        # Check time
        if($datetime === null)

            # Return self
            return $this;

        # Set value on header as an HTTP date, converted to GMT as RFC 7231 requires
        $this->addHeader(
            "Last-Modified",
            \DateTimeImmutable::createFromInterface($datetime)
                ->setTimezone(new \DateTimeZone("UTC"))
                ->format("D, d M Y H:i:s \\G\\M\\T")
        );

        # Return self
        return $this;

    }

    /**
     * Allow Cache
     * 
     * Allow Content to be cached by client
     * 
     * @param string $directive Directive of cache (public, private)
     * @param int $maxAge Max age of cache
     * @param bool $noTransform Not allow client to modify content
     * @return self
     */
    public function allowCache(string $directive = "public", int $maxAge = 604800, bool $noTransform = false):self {

        # Declare value
        $value = "";

        # Check directive
        if($directive)

            # Append directive in value
            $value .= $directive;

        # Check max age
        if($maxAge)

            # Append max age
            $value .= ($value ? ", " : "")."max-age=$maxAge";

        # Check no transform
        if($noTransform)

            # Append no tranform
            $value .= ($value ? ", " : "")."no-transform";

        # Check value
        if($value)

            # Push on header
            $this->addHeader("Cache-Control", $value);

        # Return self
        return $this;

    }

    /**
     * Set Status Code
     *
     * Preserve the concrete response type when chaining subclass methods.
     *
     * @param int $statutCode HTTP response status
     * @return static Current response instance
     */
    public function setStatusCode(int $statutCode = 200):static {

        # Prepare result
        $result = $this;

        # Set status code
        $this->statutCode = $statutCode;

        # Return result
        return $result;

    }

    /**
     * Add Cookie
     * 
     * @param string $name
     * @param array $options
     * @return self
     */
    public function addCookie(string $name, string $value, array $options = []):self {

        # Check if already in delete
        if($name){

            # Append
            $this->_cookies["add"][$name] = [
                "value"      =>  $value,
                "options"    =>  $options
            ];

        }

        # Return self
        return $this;

    }

    /**
     * Delete Cookie
     * 
     * @param string $name
     * @param array $options
     * @return self
     */
    public function deleteCookie(string $name, array $options = []):self {

        # Check if already in delete
        if($name){

            # Append
            $this->_cookies["delete"][$name] = $options;

        }

        # Return self
        return $this;

    }

    /**
     * Prepare
     * 
     * Prepare response
     * 
     * @return void
     */
    public function prepare():void {

        # Create response
        $this->response = new Psr17Response(
            $this->statutCode, 
            $this->header, 
            $this->content
        );

    }

    /**
     * Just for hide errors in VSCODE
     */
    public function pushContent():self {

        # Return self
        return $this;

    }
    public function pushContext():self {

        # Return self
        return $this;
        
    }

    /**
     * Send
     * 
     * Send response
     * 
     * @return void
     */
    public function send():void {

        # Check response
        if($this->response === null)

            # Prepare response
            $this->prepare();

        # Prepare cookie
        $this->_prepareCookie();

        # Emit result
        (new SapiEmitter())->emit($this->response);

        # Run post response
        $this->runPostResponse();

    }

    /** Private methods
     ******************************************************
     */

    /**
     * Extra Info In Header
     * 
     * Add extra info in headers like :
     * - Crazy-Version
     * - Crazy-Hash
     */
    private function extraInfoInHeader():void {

        # Add crazy version
        $this->header["Crazy-Version"] = Composer::get("version", "@crazyphp_root/composer.json");

        # Add crazy hash
        $this->header["Crazy-Hash"] = Config::getValue("Front.lastBuild.hash");

    }

    /**
     * Check Post Response
     * 
     * Check if post response event (onTerminate)
     * 
     * @return void
     */
    private function checkPostResponse():void {

        # Get on terminates
        $onTerminates = Context::getCurrentRoute("onterminate");

        # Iteration on terminates
        if($onTerminates) foreach($onTerminates as $onTerminate) if($onTerminate && is_callable($onTerminate))

            # Push into collection
            $this->postResponseCollection[] = $onTerminate;
        

    }

    /**
     * Run Post Response
     * 
     * Run post response stored in collection
     * 
     * @return void
     */
    private function runPostResponse():void {

        # Iteration post response
        if(!empty($this->postResponseCollection)) foreach($this->postResponseCollection as $onTerminate){

            # Call callable event
            $result = $onTerminate($this->response);

            # Check result
            if($result !== null)

                # Update response
                $this->response = $result;

        }

    }

    /**
     * Check blocker
     * 
     * Check if blocker
     * 
     * @return void
     */
    private function checkBlocker():void {

    }

    /**
     * Prepare cookie
     * 
     * @return void
     */
    private function _prepareCookie():void {

        # Set cookie instance
        $cookieInstance = new Cookie($this->response, $this->request);

        # Check page state
        if(($_COOKIE[Page::COOKIE_UUID_STATE] ?? false) /* Maybe problematic ?? */ && !($_GET["catch_state"] ?? false) /* Maybe problematic ?? */){

            # Clean conflict
            $cookieInstance->delete(Page::COOKIE_UUID_STATE);

            # Push cookie
            $cookieInstance->add(Page::COOKIE_UUID_STATE, $_COOKIE[Page::COOKIE_UUID_STATE]);

        }else{

            # Clean conflict
            $cookieInstance->delete(Page::COOKIE_UUID_STATE);

            # Push cookie
            $cookieInstance->add(Page::COOKIE_UUID_STATE, "");

        }

        # Iteration cookies to add
        if(!empty($this->_cookies["add"] ?? [])) foreach($this->_cookies["add"] as $name => $param){

            # Delete cookie
            $cookieInstance->add($name, $param["value"], $param["options"]);

        }

        # Iteration cookies to delete
        if(!empty($this->_cookies["delete"] ?? [])) foreach($this->_cookies["delete"] as $name => $param){

            # Delete cookie
            $cookieInstance->delete($name, $param);

        }

        # Set response
        $this->response = $cookieInstance->getResponse();

    }

}
