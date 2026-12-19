<?php declare(strict_types=1);
/**
 * Test State
 *
 * Test State Classes
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace Tests\Library\File;

/**
 * Dependances
 */
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Exception\CatchState;
use CrazyPHP\Library\File\Config;
use CrazyPHP\Library\State\Page;
use CrazyPHP\Library\State\Api;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;
use RuntimeException;

/**
 * Page Test
 *
 * Methods for test page state
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class PageTest extends TestCase{
    
    /** Public constants
     ******************************************************
     */

    /** @var array INPUT */
    public const INPUT = [
        "context"    =>  true,
        "cookie"     =>  true,
        "config"     =>  [
            "Middleware"
        ]
    ];

    /** @var array RESULT */
    public const RESULT = [];

    /** Public method | Preparation
     ******************************************************
     */

    /**
     * Set Up Before Class
     * 
     * This method is called before the first test of this test class is run.
     * 
     * @return void
     */
    public static function setUpBeforeClass():void {

        # Setup env
        Env::set([
            # App root for composer class
            "crazyphp_root"      =>  getcwd(),
            "phpunit_test"       =>  true,
            "config_location"    =>  "@crazyphp_root/resources/Yml"
        ]);

    }


    /**
     * Tear Down After Class
     * 
     * This method is called after the last test of this test class is run.
     * 
     * @return void
     */
    public static function tearDownAfterClass():void {

        # Reset env variables
        Env::reset();

    }

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Page State
     * 
     * Test envAndConfigValues function
     * 
     * @return void
     */
    public function testPageState():void {

        # Set page state instance
        $pageState = new Page(static::INPUT);

        # Get result
        $result = $pageState->render();

        # Prepare result await
        $resultAwait = [
            "_context"    =>  [],
            "_cookies"    =>  [],
            "_config"     =>  Config::get(static::INPUT["config"])
        ];

        # Assert
        $this->assertEquals($result, $resultAwait);

    }

    /**
     * Keep nested data, UI fields and API fields in separate namespaces.
     */
    public function testRenderPageSections():void {

        # Compose the data used by the page
        $page = (new Page())
            ->pushResults([
                "id"    =>  7
            ], "project")
            ->pushResultsWithKey("project.name", "Studio")
            ->pushTitle("Overview")
            ->pushColorSchema("#123456")
            ->pushPartialState("menu", [
                "expanded"    =>  false
            ])
            ->pushApiContent("project.page", 1)
            ->pushApiContent("project.page", 2, false)
        ;

        # Read an individual result without the UI metadata
        $this->assertSame("Studio", $page->getResults("project.name"));

        # Render the full response
        $result = $page->render();

        # Preserve the original entity while setting the nested key
        $this->assertSame(7, $result["project"]["id"]);

        # Keep the UI independent from the entity
        $this->assertSame("Overview", $result["_ui"]["title"]);

        # Keep the requested theme source
        $this->assertSame("#123456", $result["_ui"]["materialDynamicColors"]["source"]);

        # Preserve a false flag on the partial
        $this->assertFalse($result["_ui"]["partials"]["menu"]["expanded"]);

        # Update existing API keys in place
        $this->assertSame(2, $result["_api"]["project"]["page"]);

        # Keep rendered metadata out of the original results
        $this->assertSame([
            "project"    =>  $result["project"]
        ], $page->getResults());

    }

    /**
     * Reject a missing UI key in update-only mode.
     */
    public function testMissingUiKey():void {

        # Require a framework exception
        $this->expectException(CrazyException::class);

        # Deny creation of this field
        (new Page())->pushUiContent("unknown", "value", false);

    }

    /**
     * Reject a missing API key in update-only mode.
     */
    public function testMissingApiKey():void {

        # Require a framework exception
        $this->expectException(CrazyException::class);

        # Deny creation of this field
        (new Page())->pushApiContent("unknown", "value", false);

    }

    /**
     * Preserve redirect order and pass arguments only to local routes.
     */
    public function testRedirectEvents():void {

        # Prepare route parameters
        $arguments = [
            "id"    =>  42
        ];

        # Preserve the surrounding request
        $server = $_SERVER;

        # Supply the current host used to distinguish local routes
        try{

            # Simulate the web environment
            $_SERVER["HTTP_HOST"] = "app.example.com";

            # Queue a notification followed by three redirect formats
            $result = (new Page())
                ->pushEvent()
                ->pushEvent([
                    "type"    =>  "saved"
                ])
                ->pushRedirection("Project", false, $arguments)
                ->pushRedirection("/projects")
                ->pushRedirection("https://example.org/help", true, $arguments)
                ->render()
            ;

        }finally{

            # Restore the original server data
            $_SERVER = $server;

        }

        # Verify the exact client payload and omission of the empty event
        $this->assertSame([
            [
                "type"    =>  "saved"
            ],
            [
                "type"         =>  "redirect",
                "name"         =>  "Project",
                "arguments"    =>  $arguments
            ],
            [
                "type"    =>  "redirect",
                "url"     =>  "/projects"
            ],
            [
                "type"      =>  "redirect",
                "url"       =>  "https://example.org/help",
                "target"    =>  "_blank"
            ]
        ], $result["_events"]);

    }

    /**
     * Report exceptions and additional errors without replacing the response status.
     */
    public function testPageErrors():void {

        # Start with a successful response
        $page = new Page();

        # Ignore an out-of-range status
        $this->assertSame(200, $page->setStatusCode(999)->getStatusCode());

        # Attach a status error, an exception and a secondary failure
        $result = $page
            ->setStatusCode(404, [
                "detail"    =>  "Unknown project"
            ])
            ->pushException(new RuntimeException("Lookup failed"))
            ->pushErrors([
                [
                    "code"    =>  403
                ],
                []
            ])
            ->render()
        ;

        # Keep the HTTP response independent of additional errors
        $this->assertSame(404, $page->getStatusCode());

        # Normalize the uncoded exception to a server error
        $this->assertSame([
            404,
            500,
            403
        ], array_column($result["errors"], "code"));

        # Preserve the public description
        $this->assertSame("Unknown project", $result["errors"][0]["detail"]);

        # Preserve exception details
        $this->assertSame("Lookup failed", $result["errors"][1]["detail"]);

    }

    /**
     * Include request metadata only when explicitly selected.
     */
    public function testOptionalMetadata():void {

        # Preserve the surrounding request
        $cookies = $_COOKIE;

        # Scope the fixture to this test
        try{

            # Use synthetic cookie data
            $_COOKIE = [
                "language"    =>  "fr"
            ];

            # Start without metadata
            $page = new Page();

            # Exclude cookies and configuration by default
            $this->assertSame([], $page->render());

            # Request a single configuration section
            $result = $page->pushCookie()->pushConfig("Middleware")->pushContext()->render();

            # Include the cookie on request
            $this->assertSame($_COOKIE, $result["_cookies"]);

            # Normalize a single section name
            $this->assertSame(Config::get(static::INPUT["config"]), $result["_config"]);

            # Include the context
            $this->assertArrayHasKey("_context", $result);

            # Remove metadata when the options are disabled
            $this->assertSame([], $page->pushCookie(false)->pushContext(false)->pushConfig(false)->render());

        }finally{

            # Restore the original cookies
            $_COOKIE = $cookies;

        }

    }

    /**
     * Restore only declared filter fields for the selected form.
     */
    public function testFormFilters():void {

        # Preserve the original query
        $query = $_GET;

        # Restore the filters from a simulated request
        try{

            # Supply multiple values, a zero and an undeclared parameter
            $_GET["filters"] = [
                "projects"    =>  [
                    "status"     =>  "0",
                    "search"     =>  "",
                    "tags[]"     =>  [
                        "green",
                        "blue"
                    ],
                    "unknown"    =>  "skip"
                ]
            ];

            # Render the filter and an independent form
            $result = (new Page())
                ->pushForm([
                    "id"        =>  "projects",
                    "filter"    =>  true,
                    "items"     =>  [
                        [
                            "name"    =>  "status",
                            "type"    =>  "text"
                        ],
                        [
                            "name"    =>  "search",
                            "type"    =>  "text"
                        ],
                        [
                            "name"        =>  "tags",
                            "type"        =>  "select",
                            "multiple"    =>  true
                        ]
                    ]
                ])
                ->pushForm([
                    "id"    =>  "edit"
                ])
                ->render()
            ;

            # Keep both form definitions
            $this->assertArrayHasKey("edit", $result["_ui"]["forms"]);

            # Restore only the filter values for declared fields
            $this->assertSame([
                "projects"    =>  [
                    "id"        =>  "projects",
                    "values"    =>  [
                        "status"    =>  "0",
                        "tags"      =>  [
                            "green",
                            "blue"
                        ]
                    ]
                ]
            ], $result["_ui"]["partials"]["forms"]);

        }finally{

            # Restore the original query
            $_GET = $query;

        }

    }

    /**
     * Capture the same payload that a direct render returns.
     */
    public function testCatchRenderedState():void {

        # Prepare a normal response
        $page = (new Page())->pushTitle("Dashboard")->pushResultsWithKey("count", 0);

        # Save the expected representation
        $expected = $page->render();

        # Enable state capture for this render
        Env::set([
            Page::ENV_CATCH_STATE    =>  true
        ]);

        # Exercise the controller handoff
        try{

            # Request the state
            $page->render();

            # Require interception
            $this->fail("Expected page state capture");

        }catch(CatchState $exception){

            # Verify the complete payload
            $this->assertSame($expected, $exception->getState());

        }finally{

            # Resume normal rendering
            Env::remove(Page::ENV_CATCH_STATE);

        }

    }

    /**
     * Test API Output
     *
     * @return void
     */
    public function testApiOutput():void {

        # Prepare independent public and diagnostic output
        $result = [
            "total"    =>  0
        ];

        # Keep metadata private by default
        $this->assertSame($result, (new Api())->pushResults($result)->render());

        # Preserve the surrounding cookies
        $cookies = $_COOKIE;

        # Limit the opt-in diagnostic context to the fixture
        try{

            # Supply a test preference
            $_COOKIE = [
                "theme"    =>  "dark"
            ];

            # Combine grouped results, errors and requested metadata
            $data = (new Api([
                "cookie"    =>  true,
                "config"    =>  "Middleware"
            ]))
                ->pushResults($result, "reports")
                ->pushContext()
                ->pushErrors([
                    [
                        "code"    =>  403
                    ],
                    []
                ])
                ->pushException(new RuntimeException("Report missing", 404))
                ->render()
            ;

            # Keep the named result
            $this->assertSame($result, $data["reports"]);

            # Retain the order of valid errors
            $this->assertSame([
                403,
                404
            ], array_column($data["errors"], "code"));

            # Preserve the exception message
            $this->assertSame("Report missing", $data["errors"][1]["detail"]);

            # Add the requested context
            $this->assertArrayHasKey("_context", $data);

            # Include only the selected configuration
            $this->assertSame(Config::get("Middleware"), $data["_config"]);

            # Capture the cookie snapshot
            $this->assertSame($_COOKIE, $data["_cookies"]);

        }finally{

            # Restore caller state
            $_COOKIE = $cookies;

        }

    }

    /**
     * Anonymous Sections
     *
     * Keep each anonymous form and partial without overwriting explicit entries.
     *
     * @return void
     */
    public function testAnonymousSections():void {

        # Start an empty page
        $page = new Page();

        # Reserve a named partial
        $page->pushPartialState("B", "reserved");

        # Append two unnamed parts
        $page->pushPartialState("", "first")->pushPartialState("", "second");

        # Add two independent anonymous forms
        $page->pushForm([])->pushForm([]);

        # Render the interface
        $ui = $page->render()["_ui"];

        # Preserve explicit and generated sections
        $this->assertSame(["B" => "reserved", "A" => "first", "C" => "second"], $ui["partials"]);

        # Allocate distinct form keys
        $this->assertSame(["A", "B"], array_keys($ui["forms"]));

    }

    /**
     * Nested Page
     *
     * Isolate nested request arguments and restore the outer rendering mode.
     *
     * @return void
     */
    public function testNestedPage():void {

        # Load the test controller
        require_once __DIR__."/Fixtures/StatePreview.php";

        # Save the request data
        $previous = [$_SERVER, $_GET, $GLOBALS[Env::PREFIX]];

        try{

            # Prepare an outer page
            Env::set(["parameters_url_override" => ["id" => 1]]);

            # Request a nested page
            $_SERVER["REQUEST_METHOD"] = "GET";

            # Supply nested arguments
            $_GET = ["filters" => ["name" => "StatePreview"], "options" => ["arguments" => ["id" => 2]]];

            # Capture the requested state
            $state = Page::getState();

            # Check nested arguments
            $this->assertSame(["id" => 2], $state["arguments"]);

            # Restore the previous arguments
            $this->assertSame(["id" => 1], Env::get("parameters_url_override"));

            # Render the next page normally
            $this->assertSame([], (new Page())->render());

        }finally{

            # Restore the original environment
            [$_SERVER, $_GET, $GLOBALS[Env::PREFIX]] = $previous;

        }

    }

    /**
     * Test Default Error State
     *
     * Load default status details when no custom error payload is supplied.
     *
     * @return void
     */
    public function testDefaultErrorState():void {

        # Prepare a plain page
        $page = new Page();

        # Use the default error definition
        $data = $page->setStatusCode(404)->render();

        # Check status propagation
        $this->assertSame(404, $data["errors"][0]["code"]);

    }

    /**
     * Test Config Selection
     *
     * Support boolean and explicit configuration selection in rendered state.
     *
     * @return void
     */
    public function testConfigSelection():void {

        # Resolve the default page selection
        $page = new Page([
            "config"    =>  true
        ]);

        # Resolve the default API selection
        $api = new Api([
            "config"    =>  true
        ]);

        # Compare default selections
        $this->assertSame($page->render()["_config"], $api->render()["_config"]);

        # Select a single section by list
        $specific = new Api([
            "config"    =>  [
                "Middleware"
            ]
        ]);

        # Check only the requested section
        $this->assertSame(Config::get(static::INPUT["config"]), $specific->render()["_config"]);

    }

    /**
     * Test Named And Anonymous Results
     *
     * Read a result map without specifying an entity.
     *
     * @return void
     */
    public function testNamedAndAnonymousResults():void {

        # Supply an anonymous result
        $page = (new Page())->pushResults([
            "total"    =>  7
        ]);

        # Read the named value
        $this->assertSame(7, $page->getResults("total"));

    }

}
