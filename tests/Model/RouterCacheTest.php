<?php declare(strict_types=1);
/**
 * Router Cache Test
 *
 * Exercise named routes and middleware dispatch against an isolated file cache.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Core;

/**
 * Dependances
 */
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use CrazyPHP\Library\Router\Router as LibraryRouter;
use CrazyPHP\Library\Router\Adapter\FastRoute;
use Psr\Http\Message\ServerRequestInterface;
use CrazyPHP\Controller\ApiV2NewFrom;
use CrazyPHP\Core\Router as CoreRouter;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\Router\Middleware;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\Config;
use Nyholm\Psr7\ServerRequest;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Router\Create;
use CrazyPHP\Model\Context;
use CrazyPHP\Model\Env;
use CrazyPHP\Core\Core;
use RuntimeException;

/**
 * Router Cache Test
 *
 * Use fresh processes to isolate configuration globals and cache driver instances.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RouterCacheTest extends TestCase {

    /** Private Parameters
     ******************************************************
     */

    /** @var string $_root Disposable application directory */
    private string $_root;

    /** Test Environment
     ******************************************************
     */

    /**
     * Set Up
     *
     * @return void
     */
    protected function setUp():void {

        # Choose an isolated application root
        $this->_root = sys_get_temp_dir()."/crazy-router-".bin2hex(random_bytes(8));

        # Create the custom configuration directory
        mkdir($this->_root."/settings", 0700, true);

        # Select the real file cache and fixture configuration
        Env::set([
            "app_root"           =>  $this->_root,
            "crazyphp_root"      =>  dirname(__DIR__, 2),
            "config_location"    =>  $this->_root."/settings",
            "cache_driver"       =>  "Files"
        ]);

        # Provide a request method to the routing adapter
        $_SERVER["REQUEST_METHOD"] = "GET";

        # Configure one app route and enable the API route group
        file_put_contents($this->_root."/settings/Router.yml", <<<'YAML'
Router:
  app:
    - name: Page
      patterns: [/page]
      middleware: [first, second]
  api:
    - name: ApiBase
YAML
        );

        # Declare an API route with the reverse middleware order
        file_put_contents($this->_root."/settings/Api.yml", <<<'YAML'
Api:
  v2:
    enable: true
    prefix: v2
    routers:
      - name: Item
        patterns: [/item]
        middleware: [second, first]
YAML
        );

        # Configure callable middleware names for real discovery
        file_put_contents($this->_root."/settings/Middleware.yml", <<<'YAML'
Middleware:
  - name: first
    script: 'Tests\Core\RouterCacheTest::first'
  - name: second
    script: 'Tests\Core\RouterCacheTest::second'
YAML
        );

        # Disable watch mode for the core middleware
        file_put_contents($this->_root."/settings/Front.yml", "Front: {lastBuild: {watch: false}}");

        # Give all original fixtures settled timestamps before priming the cache
        foreach(glob($this->_root."/settings/*.yml") as $source)

            # Set an earlier modification second
            touch($source, time() - 60);

    }

    /**
     * Tear Down
     *
     * @return void
     */
    protected function tearDown():void {

        # Remove only this test's disposable application
        File::removeWithin(dirname($this->_root), basename($this->_root));

    }

    /** Public Methods | Tests
     ******************************************************
     */

    /**
     * Test Named Route Cache
     *
     * @return void
     */
    public function testNamedRouteCache():void {

        # Warm the collection from both configuration files
        self::assertSame(
            [
                "/page"
            ],
            LibraryRouter::getByName("Page")["patterns"]
        );

        # Change the request-local configuration without modifying its source
        $GLOBALS[Config::PREFIX]["Router"]["Router"]["app"][0]["patterns"] = ["/uncached"];

        # Verify the stored collection is reused
        self::assertSame(
            [
                "/page"
            ],
            LibraryRouter::getByName("Page")["patterns"]
        );

        # Change the route source independently
        $this->_replaceConfig("Router", "/page", "/changed-page");

        # Verify a fresh lookup reads the changed route
        self::assertSame(
            [
                "/changed-page"
            ],
            LibraryRouter::getByName("Page")["patterns"]
        );

        # Settle the router timestamp before testing the independent API dependency
        touch($this->_root."/settings/Router.yml", time() - 60);

        # Change only the API configuration
        $this->_replaceConfig("Api", "/item", "/changed-item");

        # Verify API metadata is rebuilt
        self::assertSame(
            [
                "/changed-item"
            ],
            LibraryRouter::getByName("Item")["patterns"]
        );

    }

    /**
     * Test Middleware Cache
     *
     * @return void
     */
    public function testMiddlewareCache():void {

        # Dispatch through freshly discovered middleware
        $this->_assertDispatch("12", "21");

        # Hide declarations from discovery without invalidating the stored descriptors
        $GLOBALS[Config::PREFIX]["Middleware"] = [
            "Middleware"    =>  []
        ];

        # Verify a new router registers the cached callbacks in order
        $this->_assertDispatch("12", "21");

        # Reassign the second middleware and invalidate its configuration
        $this->_replaceConfig("Middleware", "::second", "::first");

        # Verify both routes use the updated declaration
        $this->_assertDispatch("11", "11");

    }

    /** Public Static Methods | Middleware
     ******************************************************
     */

    /**
     * Apply First Middleware
     *
     * @param ServerRequestInterface $request Incoming request
     * @return ServerRequestInterface
     */
    public static function first(ServerRequestInterface $request):ServerRequestInterface {

        # Append the first marker to the execution trace
        $result = $request->withAttribute("trace", $request->getAttribute("trace", "")."1");

        # Return result
        return $result;

    }

    /**
     * Apply Second Middleware
     *
     * @param ServerRequestInterface $request Incoming request
     * @return ServerRequestInterface
     */
    public static function second(ServerRequestInterface $request):ServerRequestInterface {

        # Append the second marker to the execution trace
        $result = $request->withAttribute("trace", $request->getAttribute("trace", "")."2");

        # Return result
        return $result;

    }

    /** Private Methods | Fixtures
     ******************************************************
     */

    /**
     * Replace Configuration
     *
     * @param string $name Configuration name
     * @param string $before Original text
     * @param string $after Replacement text
     * @return void
     */
    private function _replaceConfig(string $name, string $before, string $after):void {

        # Locate the fixture
        $path = $this->_root."/settings/$name.yml";

        # Update its contents
        file_put_contents($path, str_replace($before, $after, file_get_contents($path)));

        # Exercise an edit in the current second, even immediately after a cache write
        touch($path);

        # Refresh filesystem metadata
        clearstatcache();

        # Simulate fresh configuration globals on the next request
        unset($GLOBALS[Config::PREFIX][$name]);

    }

    /**
     * Assert Dispatch
     *
     * @param string $app Expected application middleware trace
     * @param string $api Expected API middleware trace
     * @return void
     */
    private function _assertDispatch(string $app, string $api):void {

        # Create a fresh routing adapter for each request cycle
        $router = new CoreRouter(new FastRoute());

        # Read the final request produced by the middleware chain
        $controller = static fn(ServerRequestInterface $request):string => $request->getAttribute("trace", "");

        # Register the app route
        $router->addRoute("/page", $controller);

        # Register the API route
        $router->addRoute("/api/v2/item", $controller);

        # Install the discovered or cached middleware
        $router->pushMiddlewares();

        # Check the application execution order
        self::assertSame($app, $router->callRoute("/page"));

        # Check the API execution order
        self::assertSame($api, $router->callRoute("/api/v2/item"));

    }

    /**
     * Test Model Middleware Order
     *
     * @return void
     */
    public function testModelMiddlewareOrder():void {

        # Provide two models with different registry formats
        file_put_contents($this->_root."/settings/Model.yml", <<<'YAML'
Model:
  - name: Task
    middleware: [second, first]
  - name: Note
    middlewares: first
YAML);

        # Start from an immutable request
        $request = new ServerRequest("GET", "/api/v2/task");

        # Apply the declared order
        $task = Middleware::runModelMiddleware($request, "Task");

        # Resolve the entity before dispatch
        self::assertSame("Task", $task->getAttribute("model.entity"));

        # Preserve both changes in the configured order
        self::assertSame("21", $task->getAttribute("trace"));

        # Run the legacy single-name declaration
        $note = Middleware::runModelMiddleware($request, "Note");

        # Resolve the independent chain
        self::assertSame("1", $note->getAttribute("trace"));

        # Leave the original request unchanged
        self::assertNull($request->getAttribute("trace"));

    }

    /**
     * Test Invalid Model Middleware
     *
     * @param string $entity Requested resource
     * @param int $code Expected HTTP code
     * @return void
     */
    #[TestWith([
        "Missing",
        404
    ])]
    #[TestWith([
        "Closed",
        403
    ])]
    #[TestWith([
        "Invalid",
        500
    ])]
    #[TestWith([
        "Unregistered",
        500
    ])]
    #[TestWith([
        "WrongResult",
        500
    ])]
    public function testInvalidModelMiddleware(string $entity, int $code):void {

        # Provide isolated model declarations
        file_put_contents($this->_root."/settings/Model.yml", <<<'YAML'
Model:
  - name: Closed
    api: false
  - name: Invalid
    middleware: 7
  - name: Unregistered
    middleware: [first, unknown]
  - name: WrongResult
    middleware: wrong
YAML);

        # Register a callable returning an invalid response
        file_put_contents($this->_root."/settings/Middleware.yml", "\n  - name: wrong\n    script: get_debug_type\n", FILE_APPEND);

        # Reject the request through the framework exception type
        $this->expectException(CrazyException::class);

        # Distinguish missing resources from access and configuration errors
        $this->expectExceptionCode($code);

        # Dispatch a request against the configured model
        Middleware::runModelMiddleware(new ServerRequest("GET", "/"), $entity);

    }

    /**
     * Test Router Summary
     *
     * @return void
     */
    public function testRouterSummary():void {

        # Include the static asset group
        file_put_contents($this->_root."/settings/Router.yml", "\n  asset:\n    - name: Icon\n", FILE_APPEND);

        # Preserve the route group in both machine and human readable values
        self::assertSame([
            "app.Page"       =>  "(App) Page",
            "api.ApiBase"    =>  "(Api) ApiBase",
            "asset.Icon"     =>  "(Asset) Icon"
        ], LibraryRouter::getSummary());

        # Ignore absent definitions
        self::assertSame([], LibraryRouter::parseRouter(null));

        # Ignore unsupported methods
        self::assertSame([], LibraryRouter::parseRouter([
            "methods"     =>  "unsupported",
            "patterns"    =>  "/demo"
        ]));

        # Require a name before adding a route
        $this->expectException(CrazyException::class);

        # Explain the missing parameter
        $this->expectExceptionMessage("Name is missing");

        # Parse a route with no name
        LibraryRouter::parseRouter([
            "patterns"    =>  "/demo"
        ]);

    }

    /**
     * Route Context
     *
     * Select a named route and preserve request parameters through updates.
     *
     * @return void
     */
    public function testRouteContext():void {

        # Activate the configured route
        Context::setCurrentRoute("Page");

        # Confirm the name is present
        $this->assertTrue(Context::has("routes.current.name"));

        # Read a single attribute
        $this->assertSame("Page", Context::getCurrentRoute("name"));

        # Check the complete route
        $this->assertSame(["/page"], Context::getCurrentRoute()["patterns"]);

        # Read a named subset
        $this->assertSame(["name" => "Page"], Context::getCurrentRoute(["name"]));

        # Read an absent attribute
        $this->assertNull(Context::getCurrentRoute("missing"));

        # Set the request parameters
        Context::set(["id" => "42", "lang" => "en"], "routes.current.parameters");

        # Update one declared parameter
        Context::update(["lang" => "fr"], "routes.current.parameters");

        # Read the original parameter
        $this->assertSame("42", Context::getParameters("id"));

        # Check the merged parameters
        $this->assertSame(["id" => "42", "lang" => "fr"], Context::getParameters(["id", "lang"]));

        # Read all parameters without a selector
        $this->assertSame(["id" => "42", "lang" => "fr"], Context::getParameters());

        # Ignore undeclared paths during updates
        Context::update("unused", "routes.unknown");

        # Verify that the missing path was not created
        $this->assertFalse(Context::has("routes.unknown"));

    }

    /**
     * Unselected Route
     *
     * Require a route before reading request attributes.
     *
     * @return void
     */
    public function testUnselectedRoute():void {

        # Skip empty route selection
        Context::setCurrentRoute("");

        # Expect the context error
        $this->expectException(CrazyException::class);

        # Request an unselected route
        Context::getCurrentRoute();

    }

    /**
     * Controller Actions
     *
     * Discover camel-case actions and keep explicit GET and POST handlers separate.
     *
     * @return void
     */
    public function testControllerActions():void {

        # Create an isolated routing adapter
        $adapter = new FastRoute();

        # Register a GET action
        $adapter->addGetRoute("entry", $this, "actionReadItem");

        # Register a POST action
        $adapter->addPostRoute("entry", $this, "actionWriteItem");

        # Discover the controller actions
        $adapter->fetchActions($this, ["ReadItem" => "GET", "WriteItem" => "POST"]);

        # Check direct registration
        $this->assertSame("read", $adapter->callRoute("entry"));

        # Check action discovery
        $this->assertSame("read", $adapter->callRoute("read-item"));

        # Switch to a POST request
        $_SERVER["REQUEST_METHOD"] = "POST";

        # Check the POST action
        $this->assertSame("write", $adapter->callRoute("entry"));

        # Check the discovered action
        $this->assertSame("write", $adapter->callRoute("write-item"));

        # Wrap the adapter
        $router = new CoreRouter($adapter);

        # Check the default handler
        $this->assertIsCallable($router->getNoProcessorErrorHandler());

        # Require a routing error
        $this->expectException(RuntimeException::class);

        # Report an unknown route
        $router->noProcessorFoundErrorHandler("/missing");

    }

    /**
     * Generated Controllers
     *
     * Generate API and asset controllers in a disposable application.
     *
     * @return void
     */
    public function testGeneratedControllers():void {

        # Provide an empty collection for each controller type
        $GLOBALS[Config::PREFIX]["Router"]["Router"] = ["api" => [], "asset" => []];

        # Check both generation paths
        foreach(["api" => "Api/v1", "asset" => "Assets"] as $type => $folder){

            # Supply creation inputs
            $values = ["type" => $type, "name" => "Example", "prefix" => "", "methods" => "get"];

            # Prepare the generator fields
            $fields = [];

            # Process each form input
            foreach($values as $name => $value)

                # Bind a named input
                $fields[] = [
                    "name"     =>  $name,
                    "value"    =>  $value,
                    "type"     =>  "VARCHAR"
                ];

            # Create the router generator
            $generator = new Create(["router" => $fields]);

            # Prepare paths and method names
            $generator->runPrepareRouter();

            # Render a controller
            $generator->runCreateControllerFile();

            # Read its source
            $source = file_get_contents($this->_root."/app/Controller/".$folder."/Example.php");

            # Verify the namespace
            $this->assertStringContainsString("namespace App\\Controller\\".str_replace("/", "\\", $folder), $source);

            # Verify the class name
            $this->assertStringContainsString("class Example", $source);

        }

    }

    /**
     * Return the read action marker.
     *
     * @return string
     */
    public function actionReadItem():string {

        # Identify this action
        $result = "read";

        # Return result
        return $result;

    }

    /**
     * Return the write action marker.
     *
     * @return string
     */
    public function actionWriteItem():string {

        # Identify this action
        $result = "write";

        # Return result
        return $result;

    }

    /**
     * Kernel Dispatch
     *
     * Boot the generated kernel and resolve the current route without its query string.
     *
     * @return void
     */
    public function testKernelDispatch():void {

        # Load the application kernel template
        require_once dirname(__DIR__, 2)."/resources/Php/app/Core/Kernel.php";

        # Load a controller fixture
        require_once __DIR__."/Fixtures/Page.php";

        # Add a controller to the app route
        $this->_replaceConfig("Router", "name: Page", "name: Page\n      controller: 'Tests\\Core\\Page'");

        # Provide a controller for the API route
        $this->_replaceConfig("Api", "name: Item", "name: Item\n        controller: 'Tests\\Core\\Page'");

        # Select the request URL
        $_SERVER["REQUEST_URI"] = "/page?lang=fr";

        # Choose a routing adapter
        $this->_replaceConfig("Router", "Router:", "Router:\n  vendor: fast-route\n  prefix: {api: api}\n  type: []");

        # Load the configured application
        $core = new Core();

        # Supply application defaults
        $core->setEnv(["locale" => "fr"]);

        # Check application initialization
        $this->assertSame("fr", Env::get("locale"));

        # Prepare routes
        $core->runRoutersPreparation();

        # Prepare middleware
        $core->runMiddlewaresPreparation();

        # Dispatch the current URI
        $core->runRouterRedirection();

        # Read the current route
        $this->assertSame("Page", Context::getCurrentRoute("name"));

        # Check the controller execution
        $this->assertSame("dispatched", Context::get("marker"));

    }

    /**
     * Malformed Route
     *
     * Reject incomplete route definitions before compiling them.
     *
     * @return void
     */
    public function testMalformedRoute():void {

        # Skip empty route groups
        $this->assertSame([], LibraryRouter::parseRouter([]));

        # Expect a missing controller
        $this->expectExceptionMessage("Controller class is missing");

        # Try a single pattern and HTTP method
        LibraryRouter::parseRouter(["patterns" => "page", "name" => "Page", "methods" => "GET"]);

    }

    /**
     * Unavailable Router
     *
     * Report the missing router at each dispatch stage.
     *
     * @param string $stage Kernel method
     * @return void
     */
    #[TestWith([
        "runRoutersPreparation"
    ])]
    #[TestWith([
        "runMiddlewaresPreparation"
    ])]
    #[TestWith([
        "runRouterRedirection"
    ])]
    public function testUnavailableRouter(string $stage):void {

        # Load the generated kernel
        require_once dirname(__DIR__, 2)."/resources/Php/app/Core/Kernel.php";

        # Create the kernel
        $core = new Core();

        # Simulate incomplete initialization
        $core->instance = null;

        # Require a framework exception
        $this->expectException(CrazyException::class);

        # Check the diagnostic
        $this->expectExceptionMessage("router instance");

        # Execute the requested stage
        $core->{$stage}();

    }

    /**
     * Invalid Cache Request
     *
     * Distinguish empty cache keys from missing route collections.
     *
     * @param string $operation Cache method
     * @param string $key Requested key
     * @param string $message Expected diagnostic
     * @return void
     */
    #[TestWith([
        "dumpOnCache",
        "",
        "Key of the cache"
    ])]
    #[TestWith([
        "loadFromCache",
        "",
        "Key of the cache"
    ])]
    #[TestWith([
        "loadFromCache",
        "not-present",
        "Cached router collection"
    ])]
    public function testInvalidCacheRequest(string $operation, string $key, string $message):void {

        # Prepare the adapter
        $router = new CoreRouter(new FastRoute());

        # Use the isolated file cache
        $router->cache = new \CrazyPHP\Library\Cache\Cache();

        # Require the public exception
        $this->expectException(CrazyException::class);

        # Check the diagnostic
        $this->expectExceptionMessage($message);

        # Run the cache operation
        $router->{$operation}($key);

    }

    /**
     * Duplicate Route Names
     *
     * Detect collisions within and across route groups.
     *
     * @param string $source Configuration file
     * @param string $name Existing route name
     * @return void
     */
    #[TestWith([
        "Router",
        "ApiBase"
    ])]
    #[TestWith([
        "Api",
        "Item"
    ])]
    public function testDuplicateRouteNames(string $source, string $name):void {

        # Reuse an existing page name
        $this->_replaceConfig($source, "name: ".$name, "name: Page");

        # Reject ambiguous names
        $this->expectException(CrazyException::class);

        # Explain the duplicate
        $this->expectExceptionMessage("already exists");

        # Build the shared collection
        LibraryRouter::dumpOnCache();

    }

    /**
     * Unknown Route
     *
     * Report an unregistered route without silently using a fallback.
     *
     * @return void
     */
    public function testUnknownRoute():void {

        # Require a routing error
        $this->expectException(CrazyException::class);

        # Identify the missing page
        $this->expectExceptionMessage("Absent");

        # Resolve the page
        LibraryRouter::getByName("Absent");

    }

    /**
     * Empty Collection
     *
     * Reject an empty external route file.
     *
     * @return void
     */
    public function testEmptyCollection():void {

        # Create a separate configuration
        $path = $this->_root."/settings/Other.yml";

        # Declare no pages
        file_put_contents($path, "Router: {}\n");

        # Initialize a routing adapter
        $router = new CoreRouter(new FastRoute());

        # Require a routing error
        $this->expectException(CrazyException::class);

        # Check the diagnostic
        $this->expectExceptionMessage("No page is declared");

        # Load the empty file
        $router->pushCollection($path);

    }

    /**
     * Controller Registration
     *
     * Forward route registration and action discovery through the core router.
     *
     * @return void
     */
    public function testControllerRegistration():void {

        # Prepare the core router
        $router = new CoreRouter(new FastRoute());

        # Add the read action
        $router->addGetRoute("entry", $this, "actionReadItem");

        # Add the write action
        $router->addPostRoute("entry", $this, "actionWriteItem");

        # Discover the controller actions
        $router->fetchActions($this, [
            "ReadItem"     =>  "GET",
            "WriteItem"    =>  "POST"
        ]);

        # Dispatch the explicit read route
        $this->assertSame("read", $router->callRoute("entry"));

        # Switch to POST
        $_SERVER["REQUEST_METHOD"] = "POST";

        # Dispatch the explicit write route
        $this->assertSame("write", $router->callRoute("entry"));

        # Dispatch the discovered action
        $this->assertSame("write", $router->callRoute("write-item"));

    }

    /**
     * Test New From Route
     *
     * Dispatch the packaged GET route and verify its two path parameters.
     *
     * @return void
     */
    public function testNewFromRoute():void {

        # Read the API routes shipped with the framework
        $api = File::open("@crazyphp_root/resources/Yml/Api.yml")["Api"]["v2"];

        # Index the packaged routes by name
        $routes = array_column($api["routers"], null, "name");

        # Parse only the GET action
        $actions = LibraryRouter::parseRouter(
            $routes["ApiV2NewFrom"],
            "api/".$api["prefix"],
            [
                "GET"
            ]
        );

        # Require a single matching action
        $this->assertCount(1, $actions);

        # Resolve the selected action
        $action = $actions[0];

        # Register the configured callback
        $adapter = new FastRoute();

        # Add the route through the application adapter
        $adapter->addRoute($action["pattern"], $action["controller"], $action["method"]);

        # Request records after a calendar date
        $path = "/api/v2/Task/new/from/2026-01-15";

        # Identify the intended controller
        $this->assertSame(ApiV2NewFrom::class."::get", $adapter->getCallback($path));

        # Dispatch the request through the registered handler
        $adapter->callRoute($path);

        # Check the resolved entity
        $this->assertSame("Task", $adapter->getParam("entity"));

        # Preserve the date as supplied
        $this->assertSame("2026-01-15", $adapter->getParam("date"));

    }

}
