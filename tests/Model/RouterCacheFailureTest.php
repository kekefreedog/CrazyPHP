<?php declare(strict_types=1);
/**
 * Router Cache Failure Test
 *
 * Exercise compiled route publication failures, remote cache restoration and
 * router collection edge cases against an isolated file cache.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Model;

/**
 * Dependances
 */
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use CrazyPHP\Library\Router\Router as LibraryRouter;
use CrazyPHP\Library\Router\Adapter\FastRoute;
use Psr\Http\Message\ServerRequestInterface;
use CrazyPHP\Core\Router as CoreRouter;
use CrazyPHP\Library\Cache\Cache;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;
use RuntimeException;

/**
 * Router Cache Failure Test
 *
 * Use fresh processes to isolate configuration globals and cache driver instances.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RouterCacheFailureTest extends TestCase {

    /** Private Parameters
     ******************************************************
     */

    /** @var string $_root Disposable application directory */
    private string $_root;

    /** @var array $_warnings Filesystem diagnostics raised by the code under test */
    private array $_warnings = [];

    /** Public method | Preparation
     ******************************************************
     */

    /**
     * Set Up
     *
     * @return void
     */
    protected function setUp():void {

        # Choose an isolated application root
        $this->_root = sys_get_temp_dir()."/crazy-router-failure-".bin2hex(random_bytes(8));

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

        # Configure one app route using the local middleware
        file_put_contents($this->_root."/settings/Router.yml", <<<'YAML'
Router:
  app:
    - name: Page
      patterns: [/page]
      middleware: [mark]
YAML
        );

        # Disable the API route group
        file_put_contents($this->_root."/settings/Api.yml", "Api: {}\n");

        # Declare the marking middleware
        file_put_contents($this->_root."/settings/Middleware.yml", <<<'YAML'
Middleware:
  - name: mark
    script: 'Tests\Model\RouterCacheFailureTest::mark'
YAML
        );

        # Disable watch mode for the core middleware
        file_put_contents($this->_root."/settings/Front.yml", "Front: {lastBuild: {watch: false}}");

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

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Empty Compiled Routes
     *
     * Keep the cache untouched when the adapter produces no route table.
     *
     * @return void
     */
    public function testEmptyCompiledRoutes():void {

        # Use an adapter whose serialization writes nothing
        $router = new CoreRouter(new class extends FastRoute {

            /**
             * Dump On Disk
             *
             * @param string $filePath Staging file
             * @return void
             */
            public function dumpOnDisk(string $filePath = "./cache/cache.php"):void {

                # Truncate the staging file
                file_put_contents($filePath, "");

            }

        });

        # Use the isolated file cache
        $router->cache = new Cache();

        # Read the local pool
        $directory = $router->cache->getFileCacheDirectory();

        # Capture the failure
        $exception = $this->_catch(static fn() => $router->dumpOnCache("empty-routes"));

        # Report the empty table
        $this->assertSame("Unable to read compiled routes.", $exception?->getMessage());

        # Leave no cache entry behind
        $this->assertFalse($router->cache->has("empty-routes"));

        # Remove the staging file
        $this->assertSame([], glob($directory."/routerDump*"));

    }

    /**
     * Test Blocked Publication On Dump
     *
     * Refuse to cache a route table whose immutable file cannot be published.
     *
     * @return void
     */
    public function testBlockedPublicationOnDump():void {

        # Prepare a router with a serializable route
        $router = $this->_router(new Cache());

        # Occupy the content-addressed file name with a directory
        $path = $this->_occupyRouteFile($router->cache->getFileCacheDirectory());

        # Capture the failure
        $exception = $this->_catch(static fn() => $router->dumpOnCache("blocked-dump"));

        # Report the failed rename
        $this->assertSame("Unable to publish compiled routes.", $exception?->getMessage());

        # Surface the rename diagnostic
        $this->assertStringStartsWith("rename(", $this->_warnings[0] ?? "");

        # Keep the cache free of an unpublished generation
        $this->assertFalse($router->cache->has("blocked-dump"));

        # Leave the blocking entry untouched
        $this->assertDirectoryExists($path);

        # Remove the staging file
        $this->assertSame([], glob(dirname($path)."/routerDump*"));

    }

    /**
     * Test Blocked Publication On Load
     *
     * Report a recovered table that cannot be republished in the local pool.
     *
     * @return void
     */
    public function testBlockedPublicationOnLoad():void {

        # Open the isolated cache
        $cache = new Cache();

        # Store a compiled table without its local file
        $cache->set("blocked-load", $this->_compiledRoutes());

        # Occupy the content-addressed file name with a directory
        $path = $this->_occupyRouteFile($cache->getFileCacheDirectory());

        # Prepare an empty router
        $router = new CoreRouter(new FastRoute());

        # Share the populated cache
        $router->cache = $cache;

        # Capture the failure
        $exception = $this->_catch(static fn() => $router->loadFromCache("blocked-load"));

        # Report the failed rename
        $this->assertSame("Unable to publish compiled routes.", $exception?->getMessage());

        # Leave the route unregistered
        $this->assertFalse($router->routeExists("/page"));

        # Remove the staging file
        $this->assertSame([], glob(dirname($path)."/routerDump*"));

    }

    /**
     * Test Unusable Cache Directory
     *
     * Reject the system temporary fallback for a missing file pool.
     *
     * @return void
     */
    public function testUnusableCacheDirectory():void {

        # Point the pool at a directory that does not exist
        $router = $this->_router($this->_cache($this->_root."/absent-pool"));

        # Capture the failure
        $exception = $this->_catch(static fn() => $router->dumpOnCache("unusable"));

        # Report the cross-filesystem staging problem
        $this->assertSame("Unable to stage compiled routes in the file cache.", $exception?->getMessage());

        # Surface the fallback notice
        $this->assertStringStartsWith("tempnam(", $this->_warnings[0] ?? "");

        # Leave the cache entry absent
        $this->assertFalse($router->cache->has("unusable"));

    }

    /**
     * Test Remote Cache Round Trip
     *
     * Restore routes through a temporary file when the pool has no local directory.
     *
     * @return void
     */
    public function testRemoteCacheRoundTrip():void {

        # Use a cache without filesystem storage
        $cache = $this->_cache(null);

        # Store the compiled table
        $this->_router($cache)->dumpOnCache("remote");

        # Keep a portable payload
        $this->assertSame($this->_compiledRoutes(), $cache->get("remote"));

        # Prepare an empty router
        $router = new CoreRouter(new FastRoute());

        # Share the remote cache
        $router->cache = $cache;

        # Restore the cached table
        $router->loadFromCache("remote");

        # Resolve the restored controller
        $this->assertSame(self::class."::mark", $router->getCallback("/page"));

        # Leave no file in the local pool
        $this->assertSame([], glob($this->_root."/.cache/app/*/routes-*.php") ?: []);

    }

    /**
     * Test Collection Middlewares
     *
     * Scope middleware discovery to a named collection file.
     *
     * @return void
     */
    public function testCollectionMiddlewares():void {

        # Create the named collection
        $collection = $this->_root."/settings/Extra.yml";

        # Declare its content
        file_put_contents($collection, "Router: {}\n");

        # Prepare the router
        $router = new CoreRouter(new FastRoute());

        # Register the configured route
        $router->addRoute("/page", static fn(ServerRequestInterface $request):string => $request->getAttribute("trace", ""));

        # Install the middleware for the named collection
        $router->pushMiddlewares($collection);

        # Run the configured middleware
        $this->assertSame("1", $router->callRoute("/page"));

        # Store discovery under the collection name
        $this->assertTrue($router->cache->has(Cache::getKeyWithCacheName(
            CoreRouter::class,
            ".MiddlewareCollectionCached.Extra.".FastRoute::class
        )));

    }

    /**
     * Test Unwritable Adapter Cache
     *
     * Report an adapter dump into a missing directory.
     *
     * @return void
     */
    public function testUnwritableAdapterCache():void {

        # Select an unwritable destination
        $path = $this->_root."/missing/routes.php";

        # Capture the failure
        $exception = $this->_catch(static fn() => (new FastRoute())->dumpOnDisk($path));

        # Identify the failed destination
        $this->assertSame("Unable to write router cache: ".$path, $exception?->getMessage());

        # Create no partial file
        $this->assertFileDoesNotExist($path);

    }

    /**
     * Test Default Action Methods
     *
     * Register discovered actions for GET and POST without an explicit map.
     *
     * @return void
     */
    public function testDefaultActionMethods():void {

        # Prepare the adapter
        $adapter = new FastRoute();

        # Discover the controller actions
        $adapter->fetchActions($this);

        # Dispatch a GET request
        $this->assertSame("shown", $adapter->callRoute("show-item"));

        # Switch to POST
        $_SERVER["REQUEST_METHOD"] = "POST";

        # Dispatch the same action
        $this->assertSame("shown", $adapter->callRoute("show-item"));

        # Switch to an unregistered method
        $_SERVER["REQUEST_METHOD"] = "DELETE";

        # Require a routing error
        $this->expectException(\Throwable::class);

        # Dispatch an unsupported method
        $adapter->callRoute("show-item");

    }

    /**
     * Test Unnamed Routes
     *
     * Ignore unnamed app and API declarations in the named collection.
     *
     * @return void
     */
    public function testUnnamedRoutes():void {

        # Add an unnamed app route and an API group
        file_put_contents($this->_root."/settings/Router.yml", <<<'YAML'
Router:
  app:
    - patterns: [/anonymous]
    - name: Page
      patterns: [/page]
  api:
    - patterns: [/anonymous-api]
    - name: ApiBase
YAML
        );

        # Add unnamed and named API routes
        file_put_contents($this->_root."/settings/Api.yml", <<<'YAML'
Api:
  v2:
    enable: true
    prefix: v2
    routers:
      - patterns: [/ignored]
      - name: Item
        patterns: [/item]
YAML
        );

        # Resolve the named app route
        $this->assertSame([
            "/page"
        ], LibraryRouter::getByName("Page")["patterns"]);

        # Resolve the named API route
        $this->assertSame("api", LibraryRouter::getByName("Item")["group"]);

        # Keep unnamed declarations out of the summary
        $this->assertSame([
            "app.Page"       =>  "(App) Page",
            "api.ApiBase"    =>  "(Api) ApiBase"
        ], LibraryRouter::getSummary());

    }

    /** Public Static Methods | Fixtures
     ******************************************************
     */

    /**
     * Mark
     *
     * @param ServerRequestInterface $request Incoming request
     * @return ServerRequestInterface
     */
    public static function mark(ServerRequestInterface $request):ServerRequestInterface {

        # Append the marker to the execution trace
        $result = $request->withAttribute("trace", $request->getAttribute("trace", "")."1");

        # Return result
        return $result;

    }

    /**
     * Action Show Item
     *
     * @return string
     */
    public function actionShowItem():string {

        # Identify this action
        $result = "shown";

        # Return result
        return $result;

    }

    /** Private Methods | Fixtures
     ******************************************************
     */

    /**
     * Router
     *
     * @param Cache $cache Cache shared by the router
     * @return CoreRouter
     */
    private function _router(Cache $cache):CoreRouter {

        # Prepare the router
        $result = new CoreRouter(new FastRoute());

        # Register a serializable controller
        $result->addRoute("/page", self::class."::mark");

        # Attach the cache
        $result->cache = $cache;

        # Return result
        return $result;

    }

    /**
     * Compiled Routes
     *
     * @return string
     */
    private function _compiledRoutes():string {

        # Select a scratch file
        $path = $this->_root."/compiled.php";

        # Serialize an identical router
        $this->_router(new Cache())->dumpOnDisk($path);

        # Read the compiled table
        $result = (string) file_get_contents($path);

        # Return result
        return $result;

    }

    /**
     * Occupy Route File
     *
     * @param string|null $directory Local file pool
     * @return string
     */
    private function _occupyRouteFile(?string $directory):string {

        # Derive the published file name
        $result = $directory."/routes-".hash("sha256", $this->_compiledRoutes()).".php";

        # Block the destination with a directory
        mkdir($result, 0700, true);

        # Return result
        return $result;

    }

    /**
     * Cache
     *
     * @param string|null $directory Reported file pool
     * @return Cache
     */
    private function _cache(?string $directory):Cache {

        # Override the file pool location
        $result = new class($directory) extends Cache {

            /**
             * Constructor
             *
             * @param string|null $_directory Reported file pool
             */
            public function __construct(private ?string $_directory){

                # Open the configured pool
                parent::__construct();

            }

            /**
             * Get File Cache Directory
             *
             * @return string|null
             */
            public function getFileCacheDirectory():?string {

                # Report the fixture directory
                $result = $this->_directory;

                # Return result
                return $result;

            }

        };

        # Return result
        return $result;

    }

    /**
     * Catch
     *
     * @param callable $callback Operation expected to fail
     * @return RuntimeException|null
     */
    private function _catch(callable $callback):?RuntimeException {

        # Prepare result
        $result = null;

        # Limit the handler to the filesystem operation expected to fail
        set_error_handler(function(int $level, string $message):bool {

            # Capture only the native diagnostics from cache staging and publication
            $result = preg_match("/^(?:rename|file_put_contents|tempnam)\\(/", $message) === 1;

            # Distinguish the expected warning from unrelated diagnostics
            if($result){

                # Preserve the reason for the assertion
                $this->_warnings[] = $message;

            }else{

                # Fail on unrelated warnings during the operation
                throw new \ErrorException($message, 0, $level);

            }

            # Return result
            return $result;

        }, E_WARNING | E_NOTICE);

        # Run the operation
        try{

            # Execute the callback
            $callback();

        }catch(RuntimeException $exception){

            # Keep the failure
            $result = $exception;

        }finally{

            # Restore the normal handler before assertions and cleanup
            restore_error_handler();

        }

        # Return result
        return $result;

    }

}
