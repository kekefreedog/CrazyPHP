<?php declare(strict_types=1);
/**
 * HTTP Security Fixture
 *
 * Exercise the framework emitters with fixed local responses.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Security;

/**
 * Dependances
 */
use CrazyPHP\Library\Exception\ExceptionResponse;
use CrazyPHP\Library\Internet\Firewall;
use CrazyPHP\Library\File\Config;
use CrazyPHP\Core\Middleware as CoreMiddleware;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\Cache\Cache;
use CrazyPHP\Library\State\Page;
use CrazyPHP\Library\File\Header;
use CrazyPHP\Library\String\Language;
use CrazyPHP\Core\Core;
use CrazyPHP\Library\String\Url;
use CrazyPHP\Core\ApiResponse;
use CrazyPHP\Core\Controller as CoreController;
use Nyholm\Psr7\ServerRequest;
use CrazyPHP\Core\Response;
use CrazyPHP\Core\Router;
use CrazyPHP\Controller;
use CrazyPHP\Model\Context;
use CrazyPHP\Model\Env;
use RuntimeException;

# Restrict the fixture to the local PHP development server
if(PHP_SAPI !== "cli-server" || ($_SERVER["REMOTE_ADDR"] ?? "") !== "127.0.0.1"){

    # Refuse other entry points
    http_response_code(404);

    # Stop before loading the framework
    exit;

}

# Only instrument requests launched by the coverage test
if(getenv("CRAZY_CLI_REPORT")){

    # Collect the loopback request in the same format as CLI commands
    require dirname(__DIR__, 2)."/Library/Cli/collect.php";

}

# Load the application
require dirname(__DIR__, 3)."/vendor/autoload.php";

# Resolve response metadata against the isolated fixture
Env::set([
    "app_root"           =>  __DIR__,
    "crazyphp_root"      =>  dirname(__DIR__, 3),
    "config_location"    =>  __DIR__."/config"
]);

# Supply an empty route without application callbacks
$GLOBALS[Context::PREFIX] = [
    "ROUTES"    =>  [
        "CURRENT"    =>  []
    ]
];

# Dispatch only the fixed test cases
$path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);

# Exercise the normal cookie emitter
if($path === "/cookie"){

    # Request a host-only cookie using the framework's default HttpOnly setting
    (new Response())
        ->setContentType("text/plain")
        ->addCookie("__Host-session", "fixture", [
            "secure"      =>  true,
            "samesite"    =>  "Strict"
        ])
        ->setContent("ok")
        ->send()
    ;

}else if($path === "/firewall"){

    # This fixture accepts only a documentation address, outside loopback
    $GLOBALS[Config::PREFIX]["Firewall"] = [
        "Firewall" => ["host" => ["allowed" => ["192.0.2.7"], "excluded" => []]]
    ];

    try{
        Firewall::check(new ServerRequest("GET", $path, [], null, "1.1", $_SERVER));
    }catch(CrazyException $exception){
        new ExceptionResponse($exception);
    }

}else if($path === "/metadata"){

    # Return selected non-sensitive request metadata only
    (new ApiResponse())->setContent([
        "origin"    =>  Url::getCurrent(),
        "accept"    =>  Header::getValue("Accept"),
        "type"      =>  Header::getAllValues()["Content-Type"] ?? null,
        "absent"    =>  Header::getValue("X-Missing"),
        "short"     =>  Language::get(),
        "locale"    =>  Language::get(false)
    ])->send();

}else if(str_starts_with($path, "/browser/") && getenv("CRAZY_HTTP_ROOT")){

    # Use a writable project owned by this test process
    $root = getenv("CRAZY_HTTP_ROOT");

    # Switch to an isolated cache and application configuration
    Env::set([
        "app_root"           =>  $root,
        "cache_driver"       =>  "Files",
        "config_location"    =>  $root."/config"
    ]);

    # Resolve a stale script URL against the current build
    if($path === "/browser/dist/page/app/Board.old.js" || $path === "/browser/dist/page/app/Unavailable.old.js"){

        # Load the generated application kernel
        require_once dirname(__DIR__, 3)."/resources/Php/app/Core/Kernel.php";

        # Work only in this request's temporary directory
        chdir($root);

        # Prepare the compiled pages
        mkdir("dist/page/app", 0700, true);

        # Supply an unrelated page
        file_put_contents("dist/page/app/Other.new.js", "other();");

        # Supply the current build
        file_put_contents("dist/page/app/Board.new.js", "board();");

        # Exercise the read failure after successful bundle discovery
        if($path === "/browser/dist/page/app/Unavailable.old.js"){

            # Supply a candidate file
            file_put_contents("dist/page/app/Unavailable.new.js", "unavailable();");

            # Simulate a failed read for the request
            require __DIR__."/FilesystemFailure.php";

        }

        # Dispatch the requested script through the application kernel
        new Core();

    }

    # Create the application configuration
    mkdir($root."/config", 0700);

    # Define a real named route for HTML redirects
    file_put_contents($root."/config/Router.yml", <<<'YAML'
Router:
  vendor: fast-route
  parameters: {api: {format: json}}
  type: []
  prefix: {api: api}
  app:
    - name: Help
      controller: 'App\Controller\App\Help'
      patterns: [/help]
YAML
    );

    # No extra API routes are needed by this application
    file_put_contents($root."/config/Api.yml", "Api: {}\n");

    # Provide an empty middleware collection
    file_put_contents($root."/config/Middleware.yml", "Middleware: []\n");

    # Provide a production manifest
    file_put_contents($root."/config/Front.yml", "Front: {lastBuild: {watch: false, mode: production, hash: rev, files: [index.rev.js]}}\n");

    # Test cache restoration against isolated filesystem failures
    if(in_array($path, [
        "/browser/cache-allocation",
        "/browser/cache-write",
        "/browser/cache-permissions"
    ], true)){

        # Store a valid empty route table without its compiled file
        $router = new Router();

        # Select the isolated file pool
        $router->cache = new Cache();

        # Store the cached bytes
        $router->cache->set("staging", "<?php return [];");

        # Resolve the pool for cleanup verification
        $pool = $router->cache->getFileCacheDirectory();

        # Limit the injected failure to this server process
        require __DIR__."/FilesystemFailure.php";

        # Attempt to restore the missing table
        try{

            # Exercise the public cache loader
            $router->loadFromCache("staging");

        }catch(RuntimeException $exception){

            # Report the failure and any leaked or published files
            (new ApiResponse())->setContent([
                "error"        =>  $exception->getMessage(),
                "staged"       =>  glob($pool."/routerDump*"),
                "published"    =>  glob($pool."/routes-*.php")
            ])->send();

        }

        # Stop after the staging attempt
        exit;

    }

    # Redirect without carrying query parameters
    if($path === "/browser/plain-redirect")

        # Leave the query unspecified
        Router::redirectTo("Help");

    # Resolve HTML navigation through a named route
    if($path === "/browser/redirect")

        # Look up the route and attach the requested query
        Router::redirectTo("Help", [], [
            "mode"    =>  "compact"
        ]);

    # Provide the document head
    file_put_contents($root."/config/Head.yml", "Head: {main: []}\n");

    # Set a stable default color
    file_put_contents($root."/config/Style.yml", "Style: {materialDynamicColors: {source: '#123456'}}\n");

    # Prepare the recorded bundle
    mkdir($root."/public/dist", 0700, true);

    # Make the asset available
    touch($root."/public/dist/index.rev.js");

    # Refresh the build manifest through the request middleware
    if($path === "/browser/watch"){

        # Start from an outdated development manifest
        file_put_contents($root."/config/Front.yml", "Front: {lastBuild: {watch: true, hash: previous}}\n");

        # Select the public folder
        file_put_contents($root."/config/App.yml", "App: {public: public}\n");

        # Resolve the current build
        CoreMiddleware::UpdateFrontConfigIfWatchMode("Help");

        # Return the persisted values for verification
        (new ApiResponse())->setContent(CoreController::getConfig("Front")["Front"]["lastBuild"])->send();

        # Skip the error fixture
        exit;

    }

    # Prepare the error template
    mkdir($root."/app/Environment/Page/Error", 0700, true);

    # Expose only the public detail
    file_put_contents($root."/app/Environment/Page/Error/template.hbs", "<main>Public error {{errors.0.detail}}</main>");

    # Render the HTML exception response
    new ExceptionResponse(new RuntimeException("PRIVATE_FIXTURE_DIAGNOSTIC", 403));

}else if($path === "/payload"){

    # Exercise the controller's actual PHP request body reader
    try{

        # Return the parsed fields without persisting user data
        (new ApiResponse())->setContent([
            "fields"    =>  CoreController::getHttpRequestData()
        ])->send();

    }catch(CrazyException $exception){

        # Use the normal public error response
        new ExceptionResponse($exception);

    }

}else if($path === "/controller-state"){

    # Request a response without pre-rendered state
    CoreController::Response()->setContent("Unexpected page body")->send();

}else if($path === "/state"){

    # Provide an ordinary page state with request context
    $page = (new Page())->pushResultsWithKey("count", 0);

    # Return the state through either supported rendering path
    (new ApiResponse())->pushState($page)->pushContext()->send();

}else if($path === "/cached-state" && getenv("CRAZY_HTTP_ROOT")){

    # Prepare a temporary file cache for this one request
    Env::set([
        "app_root"        =>  getenv("CRAZY_HTTP_ROOT"),
        "cache_driver"    =>  "Files"
    ]);

    # Stage a previously rendered page
    $uuid = "test-state";

    # Prepare the page state cache
    (new Cache())->set(Page::getCacheKey($uuid), [
        "title"    =>  "Cached page"
    ]);

    # Simulate the browser's page identifier
    $_COOKIE[Page::COOKIE_UUID_STATE] = $uuid;

    # Consume the stored state using the page constructor
    new Page();

}else if($path === "/redirect"){

    # Exercise the JSON redirect event
    Router::redirectTo("Help", [], [
        "mode"    =>  "compact"
    ]);

}else if(str_starts_with($path, "/model/")){

    # Provide the parameters normally assigned by the route matcher
    $GLOBALS[Context::PREFIX]["ROUTES"]["CURRENT"]["PARAMETERS"] = [
        "entity"    =>  "Router",
        "count"     =>  "1",
        "id"        =>  "Home"
    ];

    # Record writes locally while retaining the standard configuration driver for reads
    if(in_array($path, [
        "/model/id",
        "/model/create",
        "/model/update",
        "/model/delete",
        "/model/batch"
    ], true)){

        # Use the model with a recording driver
        $GLOBALS[Context::PREFIX]["ROUTES"]["CURRENT"]["PARAMETERS"]["entity"] = "Note";

        # Load the test application driver
        require __DIR__."/RequestLog.php";

    }

    # Use a PSR request for middleware
    $request = new ServerRequest($_SERVER["REQUEST_METHOD"], $path);

    # Restrict dispatch to the fixture's configuration driver
    try{

        # Run the actual API controller
        match($path){
            "/model/id"        =>  Controller\ApiV2Id::get($request),
            "/model/all"       =>  Controller\ApiV2All::get($request),
            "/model/last"      =>  Controller\ApiV2Last::get($request),
            "/model/list"      =>  Controller\ApiV2List::get($request),
            "/model/count"     =>  Controller\ApiV2Count::get($request),
            "/model/fields"    =>  Controller\ApiV2Fields::get($request),
            "/model/filter"    =>  Controller\ApiV2Filter::get($request),
            "/model/create"    =>  Controller\ApiV2Create::post($request),
            "/model/update"    =>  Controller\ApiV2Update::put($request),
            "/model/delete"    =>  Controller\ApiV2Delete::delete($request),
            "/model/batch"     =>  Controller\ApiV2Batch::post($request),
            default            =>  http_response_code(404)
        };

    }catch(CrazyException $exception){

        # Render the public exception response
        new ExceptionResponse($exception);

    }

}else if($path === "/exception/exit" || $path === "/exception/continue"){

    # Keep the original diagnostic private
    $exception = new CrazyException("PRIVATE_FIXTURE_DIAGNOSTIC", 403);

    # Exercise the default termination behavior
    if($path === "/exception/exit"){

        # End the request after sending the public response
        $exception->render();

    }else{

        # Allow the caller to continue
        $exception->render(false);

    }

    # Identify requests that returned to the caller
    echo "|continued";

}else if($path === "/error" || $path === "/forbidden"){

    # Send a controlled error through the real exception renderer
    new ExceptionResponse(new RuntimeException("PRIVATE_FIXTURE_DIAGNOSTIC", $path === "/forbidden" ? 403 : 0));

}else{

    # Never serve files from the checkout
    http_response_code(404);

}
