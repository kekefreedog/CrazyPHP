<?php declare(strict_types=1);
/**
 * OWASP HTTP Regression Tests
 *
 * Check emitted HTTP responses against selected OWASP recommendations.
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
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\File\MessagePack;
use CrazyPHP\Library\String\Url;
use CrazyPHP\Library\File\File;
use PHPUnit\Runner\CodeCoverage;
use Symfony\Component\Yaml\Yaml;
use PHPUnit\Framework\TestCase;

/**
 * OWASP HTTP Test
 *
 * Verify the final headers and bodies after PHP emits them.
 */
final class OwaspHttpTest extends TestCase {

    /** Public Methods | HTTP contracts
     ******************************************************
     */

    /**
     * Keep exception details private in API, SPA and fallback responses.
     *
     * @param string $path Local fixture path
     * @param string $accept Requested representation
     * @param string $type Expected media type
     * @param int $status Expected HTTP status
     * @return void
     */
    #[TestWith([
        "/error",
        "application/json",
        "application/json",
        500
    ], "JSON error")]
    #[TestWith([
        "/forbidden",
        "application/json",
        "application/json",
        403
    ], "HTTP status preservation")]
    #[TestWith([
        "/firewall",
        "application/json",
        "application/json",
        403
    ], "Host policy refusal")]
    #[TestWith([
        "/error?catch_state=1",
        "text/html",
        "application/json",
        500
    ], "SPA state error")]
    #[TestWith([
        "/browser/error?lang=fr&catch_state=1",
        "text/html",
        "application/json",
        403
    ], "Forbidden page state")]
    #[TestWith([
        "/error",
        "text/yaml",
        "text/yaml",
        500
    ], "YAML error")]
    #[TestWith([
        "/error",
        "application/msgpack",
        "application/msgpack",
        500
    ], "MessagePack error")]
    #[TestWith([
        "/error",
        "application/octet-stream",
        "text/plain",
        500
    ], "Unsupported representation")]
    public function testPublicErrors(string $path, string $accept, string $type, int $status):void {

        # Read the error over HTTP
        $response = $this->_request($path, $accept);

        # Preserve the expected error status
        self::assertSame($status, $response["status"]);

        # Require the declared media type to match the body
        self::assertSame($type, $response["type"]);

        # Prevent caching of error responses
        self::assertMatchesRegularExpression('/^Cache-Control:\s*private, no-store\r?$/mi', $response["headers"]);

        # Prevent MIME sniffing
        self::assertMatchesRegularExpression('/^X-Content-Type-Options:\s*nosniff\r?$/mi', $response["headers"]);

        # Keep server diagnostics out of headers and bodies
        self::assertStringNotContainsString("PRIVATE_FIXTURE_DIAGNOSTIC", $response["headers"].$response["body"]);

        # Decode the returned representation
        $actual = match($type){
            "application/json"       =>  json_decode($response["body"], true, 512, JSON_THROW_ON_ERROR),
            "application/msgpack"    =>  MessagePack::decode($response["body"]),
            "text/yaml"              =>  Yaml::parse($response["body"]),
            "text/plain"             =>  $response["body"]
        };

        # Select the public message independently of the exception renderer
        $detail = $status === 403 ? "Forbidden" : "Internal server error";

        # Reject any additional fields such as paths, exception classes or stack traces
        self::assertSame($type === "text/plain" ? $detail : [
            "errors"    =>  [
                [
                    "code"      =>  $status,
                    "type"      =>  "error",
                    "detail"    =>  $detail
                ]
            ]
        ], $actual);

    }

    /**
     * Verify the attributes on the same host-only cookie.
     *
     * @return void
     */
    public function testCookieAttributes():void {

        # Read the cookie response
        $response = $this->_request("/cookie", "text/plain");

        # Require a successful fixture request
        self::assertSame(200, $response["status"]);

        # Isolate the test cookie from the framework's other cookies
        $count = preg_match_all('/^(?i:Set-Cookie):[ \t]*__Host-session=([^\r\n]*)/m', $response["headers"], $matches);

        # Reject missing or duplicate session cookies
        self::assertSame(1, $count);

        # Check the value and complete attribute set without relying on order
        self::assertEqualsCanonicalizing([
            "fixture",
            "Path=/",
            "Secure",
            "HttpOnly",
            "SameSite=Strict"
        ], array_map("trim", explode(";", $matches[1][0])));

    }

    /**
     * Model Responses
     *
     * Exercise model queries and pass each request body through the real HTTP parser.
     *
     * @param string $path Controller fixture
     * @param string $method Request verb
     * @param string|null $body Encoded payload
     * @param string $expected Expected results as JSON
     * @param string $type Request media type
     * @param callable|null $probe Additional checks against the server
     * @param string $language Preferred response languages
     * @param callable|null $probe Additional checks on the active loopback server
     * @return void
     */
    #[TestWith([
        "all",
        "GET",
        null,
        '[{"name":"Home","path":"/"},{"name":"Help","path":"/help"}]'
    ])]
    #[TestWith([
        "last",
        "GET",
        null,
        '[{"name":"Help","path":"/help"}]'
    ])]
    #[TestWith([
        "fields",
        "GET",
        null,
        '{"name":"VARCHAR","path":"VARCHAR"}'
    ])]
    #[TestWith([
        "filter",
        "GET",
        null,
        '[{"name":"Home","path":"/"},{"name":"Help","path":"/help"}]'
    ])]
    #[TestWith([
        "count",
        "GET",
        null,
        "2"
    ])]
    #[TestWith([
        "id",
        "GET",
        null,
        '{"id":"Home"}'
    ])]
    #[TestWith([
        "create",
        "POST",
        '{"name":"Sample"}',
        '{"data":{"name":"Sample"}}'
    ])]
    #[TestWith([
        "create",
        "POST",
        '{"name":"Sample"}',
        '{"data":{"name":"Sample"}}',
        "application/json; charset=utf-8"
    ])]
    #[TestWith([
        "update",
        "PUT",
        '{"name":"Sample"}',
        '{"id":"Home","data":{"name":"Sample"}}'
    ])]
    #[TestWith([
        "update",
        "PUT",
        "name=Sample",
        '{"id":"Home","data":{"name":"Sample"}}',
        "application/x-www-form-urlencoded"
    ])]
    #[TestWith([
        "update",
        "PUT",
        "--sample\r\nContent-Disposition: form-data; name=\"name\"\r\n\r\nSample\r\n--sample--\r\n",
        '{"id":"Home","data":{"name":"Sample"}}',
        "multipart/form-data; boundary=sample"
    ])]
    #[TestWith([
        "delete",
        "DELETE",
        null,
        '{"id":"Home","delete":true}'
    ])]
    #[TestWith([
        "batch",
        "POST",
        '[{"type":"create","entity":"Note","body":{"name":"Sample"}},{"type":"update","entity":"Note","id":4,"body":{"name":"Edited"}},{"type":"delete","entity":"Note","id":"abc"}]',
        '{"Note":[{"data":{"name":"Sample"}},{"id":4,"data":{"name":"Edited"}},{"id":"abc","delete":true}]}'
    ])]
    public function testModelResponses(
        string $path,
        string $method,
        ?string $body,
        string $expected,
        string $type = "application/json"
    ):void {

        # Request the selected model operation
        $response = $this->_request("/model/".$path, "application/json", $method, $body, $type);

        # Require a successful HTTP status
        self::assertSame(200, $response["status"], $response["body"]);

        # Verify the negotiated media type
        self::assertSame("application/json", $response["type"], $response["body"]);

        # Check the response envelope and the arguments passed to the model
        self::assertJsonStringEqualsJsonString('{"results":'.$expected.'}', $response["body"]);

    }

    /**
     * Rejected Batches
     *
     * Reject invalid requests before returning any successful results.
     *
     * @param string $body JSON batch
     * @param int $status Expected status
     * @return void
     */
    #[TestWith([
        "{",
        400
    ])]
    #[TestWith([
        "[]",
        400
    ])]
    #[TestWith([
        '[{"type":"invalid","entity":"Note"}]',
        400
    ])]
    #[TestWith([
        '[{"type":"update","entity":"Note","body":{"name":"Sample"}}]',
        400
    ])]
    #[TestWith([
        '[{"type":"create","entity":"Note","body":{"name":"Sample"}},{"type":"delete","entity":"Private","id":3}]',
        403
    ])]
    #[TestWith([
        '[{"type":"delete","entity":"Missing","id":3}]',
        404
    ])]
    public function testRejectedBatches(string $body, int $status):void {

        # Send a batch with invalid content or an inaccessible model
        $response = $this->_request("/model/batch", "application/json", "POST", $body);

        # Check the error status
        self::assertSame($status, $response["status"], $response["body"]);

        # Decode the public error
        $payload = json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR);

        # Return the matching error code
        self::assertSame($status, $payload["errors"][0]["code"]);

        # Never return partial results from an unauthorized batch
        self::assertArrayNotHasKey("results", $payload);

    }

    /**
     * Model Visibility
     *
     * Ensure discovery omits models disabled for API use.
     *
     * @return void
     */
    public function testModelVisibility():void {

        # List public models
        $response = $this->_request("/model/list", "application/json");

        # Decode the response
        $payload = json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR);

        # Keep private models out of discovery
        self::assertSame([
            "Router",
            "Note"
        ], array_column($payload["results"], "name"));

    }

    /**
     * Redirect Event
     *
     * Keep the SPA redirect target and query together.
     *
     * @return void
     */
    public function testRedirectEvent():void {

        # Request a redirect event
        $response = $this->_request("/redirect", "application/json");

        # Verify the event payload
        self::assertJsonStringEqualsJsonString(
            '{"results":null,"_events":[{"type":"redirect","name":"Help","arguments":[],"query":{"mode":"compact"}}]}',
            $response["body"]
        );

    }

    /**
     * Invalid Model Input
     *
     * Reject scalar payloads without exposing a server error.
     *
     * @param string $path API operation
     * @param string $method Request verb
     * @param string $body Serialized input
     * @return void
     */
    #[TestWith([
        "create",
        "POST",
        '"sample"'
    ])]
    #[TestWith([
        "update",
        "PUT",
        '"sample"'
    ])]
    #[TestWith([
        "update",
        "PUT",
        "null"
    ])]
    #[TestWith([
        "update",
        "PUT",
        "{"
    ])]
    public function testInvalidModelInput(string $path, string $method, string $body):void {

        # Send a scalar or invalid JSON document
        $response = $this->_request("/model/".$path, "application/json", $method, $body);

        # Reject the payload as a client error
        self::assertSame(400, $response["status"], $response["body"]);

        # Keep server details out of the response
        self::assertStringNotContainsString("TypeError", $response["body"]);

    }

    /** Private Methods | Loopback server
     ******************************************************
     */

    /**
     * Give each test an isolated PHP process and an OS-assigned port.
     *
     * @param string $path Local fixture path
     * @param string $accept Requested representation
     * @param string $method HTTP verb
     * @param string|null $body Serialized request body
     * @param string $type Request media type
     * @return array HTTP status, media type, headers and body
     */
    private function _request(string $path, string $accept, string $method = "GET", ?string $body = null, string $type = "application/json", ?callable $probe = null, string $language = ""):array {

        # Prepare result
        $result = [];

        # Keep the server environment separate from application settings
        $environment = [];

        # Scope the file cache to one server
        if(str_starts_with($path, "/cached-state") || str_starts_with($path, "/browser/")){

            # Select an isolated directory
            $environment["CRAZY_HTTP_ROOT"] = sys_get_temp_dir()."/crazy-http-".bin2hex(random_bytes(6));

            # Create an empty application root
            mkdir($environment["CRAZY_HTTP_ROOT"], 0700);

        }

        # Start with the same PHP binary as the parent
        $command = [
            PHP_BINARY
        ];

        # Determine whether the suite is collecting PCOV data
        $runner = CodeCoverage::instance();

        # Include the PHP request handler in coverage runs
        if($runner->isActive() && $runner->codeCoverage()->driverIsPcov()){

            # Use a private report removed automatically when the stream closes
            $report = tmpfile();

            # Fail before launching the server if allocation failed
            self::assertIsResource($report);

            # Share the report path with this request only
            $environment["CRAZY_CLI_REPORT"] = stream_get_meta_data($report)["uri"];

            # Load the same extension configuration as PHPUnit
            if(getenv("PHP_INI_SCAN_DIR") !== false)

                # Preserve the local PCOV setup
                $environment["PHP_INI_SCAN_DIR"] = getenv("PHP_INI_SCAN_DIR");

            # Measure framework code outside the fixture directory
            array_push($command, "-d", "pcov.directory=".dirname(__DIR__, 2)."/src");

        }

        # Bind exclusively to loopback without inheriting application environment variables
        $server = proc_open([
            ...$command,
            "-S",
            "127.0.0.1:0",
            "router.php"
        ], [
            2    =>  [
                "pipe",
                "w"
            ]
        ], $pipes, __DIR__."/fixture", $environment);

        # Fail if the server could not start
        self::assertIsResource($server);

        # Release the process even if a request or assertion fails
        try{
            # Keep diagnostics that PHP may emit before the startup banner
            $banner = "";

            # Set a deadline for the entire startup sequence
            $deadline = microtime(true) + 5;

            # Read available output without waiting for a full line
            stream_set_blocking($pipes[2], false);

            # Accept only the local server's startup message
            while(!preg_match('~Development Server \(http://127\.0\.0\.1:(\d+)\) started~', $banner, $address)){

                # Stop on timeout or early termination
                if(microtime(true) >= $deadline || feof($pipes[2]))

                    # Explain why the test did not send a request
                    self::fail("PHP did not start its loopback server. ".$banner);

                # Wait for the next diagnostic chunk
                $read = [
                    $pipes[2]
                ];

                # Ignore write readiness
                $write = null;

                # Ignore out-of-band events
                $except = null;

                # Read only when the server has produced output
                if(stream_select($read, $write, $except, 0, 100000))

                    # Handle a banner split across multiple chunks
                    $banner .= stream_get_contents($pipes[2]);

            }

            # Require a usable port
            self::assertGreaterThan(0, (int) $address[1]);

            # Connect only to the fixture
            $origin = "http://127.0.0.1:".$address[1];

            # Run any additional HTTP client checks on this same server
            if($probe !== null)

                # Keep the target local and controlled by the test
                $probe($origin);

            # Open the final request
            $client = curl_init($origin.$path);

            # Send the supplied payload without forcing a body for reads
            if($body !== null)

                # Preserve the exact request bytes
                self::assertTrue(curl_setopt($client, CURLOPT_POSTFIELDS, $body));

            # Disable proxies and redirects and bound the request
            self::assertTrue(curl_setopt_array($client, [
                CURLOPT_PROXY                    =>  "",
                CURLOPT_FOLLOWLOCATION           =>  false,
                CURLOPT_TIMEOUT                  =>  5,
                CURLOPT_RETURNTRANSFER           =>  true,
                CURLOPT_HEADER                   =>  true,
                # Wait for the loopback server to finish shutdown callbacks and close the connection
                CURLOPT_IGNORE_CONTENT_LENGTH    =>  true,
                CURLOPT_CUSTOMREQUEST            =>  $method,
                CURLOPT_HTTPHEADER               =>  [
                    "Content-Type: ".$type,
                    "Accept: ".$accept,
                    "Accept-Language: ".$language
                ]
            ]));

            # Request the exact response including all cookie headers
            $raw = curl_exec($client);

            # Surface transport failures separately from application errors
            self::assertIsString($raw, curl_error($client));

            # Locate the body without altering binary MessagePack data
            $offset = curl_getinfo($client, CURLINFO_HEADER_SIZE);

            # Collect response metadata and content
            $result = [
                "status"     =>  curl_getinfo($client, CURLINFO_RESPONSE_CODE),
                "type"       =>  explode(";", (string) curl_getinfo($client, CURLINFO_CONTENT_TYPE))[0],
                "headers"    =>  substr($raw, 0, $offset),
                "body"       =>  substr($raw, $offset)
            ];

        }finally{

            # Stop the fixture
            proc_terminate($server);

            # Release the diagnostic stream
            fclose($pipes[2]);

            # Reap the child process
            proc_close($server);

            # Remove the temporary application after the server exits
            if(isset($environment["CRAZY_HTTP_ROOT"]))

                # Restrict cleanup to the generated child directory
                File::removeWithin(sys_get_temp_dir(), basename($environment["CRAZY_HTTP_ROOT"]));

        }

        # Attach executed lines to the current HTTP test
        if(isset($report)){

            # Decode the request report after shutdown
            $lines = json_decode(stream_get_contents($report), true, flags: JSON_THROW_ON_ERROR);

            # Release the temporary file
            fclose($report);

            # Identify the component that emits the response
            $source = str_starts_with($path, "/browser/dist/") ? "Core" : "Response";

            # Verify that the server executed the expected component
            self::assertContains(1, $lines[dirname(__DIR__, 2)."/src/Core/$source.php"] ?? []);

            # Apply the same coverage filters as the library suite
            $runner->codeCoverage()->append(RawCodeCoverageData::fromXdebugWithoutPathCoverage($lines));

        }

        # Return result
        return $result;

    }

    /**
     * Http Clients
     *
     * Check local response status using both supported HTTP clients.
     *
     * @return void
     */
    public function testHttpClients():void {

        # Reuse the test server for independent client requests
        $response = $this->_request("/cookie", "text/plain", probe: static function(string $origin):void {

            # Validate the local URL
            self::assertTrue(Url::check($origin."/cookie", true));

            # Check the missing route
            self::assertFalse(Url::check($origin."/missing", true));

            # Check the status without redirect handling
            self::assertSame(200, Url::getHttpResponseCode_using_curl($origin."/cookie", false));

            # Read headers directly
            self::assertSame(200, (int)Url::getHttpResponseCode_using_getheaders($origin."/cookie"));

            # Check an unknown page
            self::assertSame(404, (int)Url::getHttpResponseCode_using_getheaders($origin."/missing", false));

        });

        # Keep the server active for the final request
        self::assertSame("ok", $response["body"]);

        # Reject malformed addresses
        self::assertFalse(Url::check("bad address"));

    }

    /**
     * Parsed Bodies
     *
     * Exercise real request streams for structured and empty inputs.
     *
     * @return void
     */
    public function testParsedBodies():void {

        # Define the expected fields
        $data = ["name" => "Demo", "count" => "0"];

        # Prepare a multipart field
        $multipart = "--test-boundary\r\nContent-Disposition: form-data; name=\"name\"\r\n\r\nDemo\r\n--test-boundary--\r\n";

        # Prepare request formats
        $cases = [

            ["PATCH", "application/json", json_encode($data), $data],

            ["PUT", "application/x-www-form-urlencoded", http_build_query($data), $data],

            ["PUT", "multipart/form-data; boundary=test-boundary", $multipart, ["name" => "Demo"]],

            ["POST", "application/msgpack", MessagePack::encode($data), $data],

            ["PATCH", "application/msgpack", MessagePack::encode($data), $data],

            ["DELETE", "application/json", "", []],

            ["OPTIONS", "text/plain", null, []]

        ];

        # Send each request
        foreach($cases as [$method, $type, $body, $expected]){

            # Use the same public controller endpoint
            $response = $this->_request("/payload", "application/json", $method, $body, $type);

            # Check the request outcome
            self::assertSame(200, $response["status"], $method." ".$type." ".$response["body"]);

            # Check the decoded fields
            self::assertSame($expected, json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR)["fields"], $type);

        }

    }

    /**
     * Test Missing Multipart Boundary
     *
     * Reject a malformed upload through the public controller on both PHP parsers.
     *
     * @return void
     */
    public function testMissingMultipartBoundary():void {

        # Send a multipart request without the required boundary
        $response = $this->_request("/payload", "application/json", "PUT", "invalid", "multipart/form-data");

        # Return a client error for an invalid body
        self::assertSame(400, $response["status"]);

        # Preserve the JSON error contract
        $payload = json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR);

        # Keep the error code consistent with the HTTP status
        self::assertSame(400, $payload["errors"][0]["code"]);

    }

    /**
     * Rendered Page State
     *
     * Check direct delivery and one-time retrieval using the page cookie.
     *
     * @return void
     */
    public function testRenderedPageState():void {

        # Read page state with context
        $response = $this->_request("/state", "application/json");

        # Check the page request
        self::assertSame(200, $response["status"], $response["body"]);

        # Decode the reply
        $data = json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR);

        # Retain zero
        self::assertSame(0, $data["count"]);

        # Include context
        self::assertArrayHasKey("_context", $data);

        # Request the state through the SPA path
        $response = $this->_request("/state?catch_state=true", "application/json");

        # Keep both responses consistent
        self::assertSame($data, json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR));

        # Request the cached page
        $cached = $this->_request("/cached-state?catch_state=true", "application/json");

        # Verify the cache hit
        self::assertSame(200, $cached["status"], $cached["body"]);

        # Read the cached values
        $result = json_decode($cached["body"], true, flags: JSON_THROW_ON_ERROR);

        # Preserve the title
        self::assertSame("Cached page", $result["title"]);

        # Return the requested identifier
        self::assertSame("test-state", $result["_uuid"]);

        # Clear the browser marker
        self::assertStringContainsString("crazy_state_uuid=", $cached["headers"]);

    }

    /**
     * Request Metadata
     *
     * Expose only the fixture request headers selected by the controller.
     *
     * @return void
     */
    public function testRequestMetadata():void {

        # Request the selected metadata
        $response = $this->_request("/metadata", "application/json");

        # Decode the metadata
        $data = json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR);

        # Check the host
        self::assertStringContainsString("127.0.0.1:", $data["origin"]);

        # Check the selected representation
        self::assertSame("application/json", $data["accept"]);

        # Check the request content type
        self::assertSame("application/json", $data["type"]);

        # Handle absent headers
        self::assertNull($data["absent"]);

    }

    /**
     * Browser Redirect
     *
     * Resolve the HTML route and preserve the query string.
     *
     * @return void
     */
    public function testBrowserRedirect():void {

        # Request an HTML redirect
        $response = $this->_request("/browser/redirect", "text/html");

        # Require a temporary redirect
        self::assertSame(302, $response["status"], $response["body"]);

        # Keep the application path and query
        self::assertStringContainsString("/help/?mode=compact", $response["headers"]);

    }

    /**
     * Plain Browser Redirect
     *
     * @return void
     */
    public function testPlainBrowserRedirect():void {

        # Request a location without parameters
        $response = $this->_request("/browser/plain-redirect", "text/html");

        # Keep the temporary redirect status
        self::assertSame(302, $response["status"], $response["body"]);

        # Avoid appending an empty query delimiter
        self::assertMatchesRegularExpression("~^Location: [^?\\r\\n]*/help/\\r?$~mi", $response["headers"]);

    }

    /**
     * Controller State Fallback
     *
     * @return void
     */
    public function testControllerStateFallback():void {

        # Request state before the controller prepares an HTML response
        $response = $this->_request("/controller-state?catch_state=true", "application/json");

        # Serve the empty state successfully
        self::assertSame(200, $response["status"], $response["body"]);

        # Return the API representation
        self::assertSame("application/json", $response["type"]);

        # Avoid exposing page markup
        self::assertSame([], json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR));

        # Clear the one-time state identifier
        self::assertStringContainsString("crazy_state_uuid=", $response["headers"]);

    }

    /**
     * Watch Manifest
     *
     * @return void
     */
    public function testWatchManifest():void {

        # Trigger the watched build lookup through the middleware
        $response = $this->_request("/browser/watch", "application/json");

        # Verify the response before decoding
        self::assertSame(200, $response["status"], $response["body"]);

        # Verify the serialized configuration
        self::assertJson($response["body"], $response["body"]);

        # Read the refreshed build
        $manifest = json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR);

        # Retain watch mode
        self::assertTrue($manifest["watch"]);

        # Replace the obsolete build identifier
        self::assertSame("rev", $manifest["hash"]);

        # Publish matching scripts
        self::assertSame([
            "index.rev.js"
        ], $manifest["files"]);

    }

    /**
     * Public Error Page
     *
     * Render a complete error document without exposing private diagnostics.
     *
     * @return void
     */
    public function testPublicErrorPage():void {

        # Request an HTML error page
        $response = $this->_request("/browser/error?lang=fr", "text/html");

        # Keep the status code
        self::assertSame(403, $response["status"], $response["body"]);

        # Serve a document on direct navigation
        self::assertSame("text/html", $response["type"]);

        # Render the public status detail in the page template
        self::assertStringContainsString("Public error Forbidden", $response["body"]);

        # Exclude server diagnostics
        self::assertStringNotContainsString("PRIVATE_FIXTURE_DIAGNOSTIC", $response["body"]);

        # Prevent shared caching
        self::assertStringContainsString("private, no-store", $response["headers"]);

    }

    /**
     * Page Script
     *
     * Serve the current build for a stale page script URL.
     *
     * @return void
     */
    public function testPageScript():void {

        # Use a previous build hash
        $response = $this->_request("/browser/dist/page/app/Board.old.js", "application/javascript");

        # Serve the requested script
        self::assertSame("board();", $response["body"]);

        # Set the JavaScript media type
        self::assertSame("application/javascript", $response["type"]);

    }

    /**
     * Missing Page Script
     *
     * @return void
     */
    public function testMissingPageScript():void {

        # Fail the selected bundle read
        $response = $this->_request("/browser/dist/page/app/Unavailable.old.js", "application/javascript");

        # Keep the error free of filesystem paths and unrelated script content
        self::assertSame("Error reading the file.", $response["body"]);

    }

    /**
     * Route Staging
     *
     * @param string $operation Failed filesystem operation
     * @param string $message Expected diagnostic
     * @return void
     */
    #[TestWith([
        "allocation",
        "Unable to create a temporary route file."
    ])]
    #[TestWith([
        "write",
        "Unable to write compiled routes."
    ])]
    #[TestWith([
        "permissions",
        "Unable to configure compiled route file permissions."
    ])]
    public function testRouteStaging(string $operation, string $message):void {

        # Attempt to restore the route table in a disposable file pool
        $response = $this->_request("/browser/cache-".$operation, "application/json");

        # Require a report from the fixture
        self::assertJson($response["body"], $response["body"]);

        # Keep the cache clear of incomplete or incorrectly permissioned PHP files
        self::assertSame([
            "error"        =>  $message,
            "staged"       =>  [],
            "published"    =>  []
        ], json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR));

    }

    /**
     * Preferred Language
     *
     * Preserve regional tags and derive the primary language from the preferred locale.
     *
     * @return void
     */
    public function testPreferredLanguage():void {

        # Check full and short language forms
        foreach([

            ["", "en", "en-US"],

            ["fr-CA", "fr", "fr-CA"],

            ["de-DE, en;q=0.5", "de", "de-DE"],

            ["it;q=0.3, pt-BR;q=0.8", "pt", "pt-BR"],

            ["*;q=0.9, es;q=0", "en", "en-US"]

        ] as [$language, $short, $locale]){

            # Request the locale
            $response = $this->_request("/metadata", "application/json", language: $language);

            # Read response metadata
            $data = json_decode($response["body"], true, flags: JSON_THROW_ON_ERROR);

            # Check the language code
            self::assertSame($short, $data["short"], $language);

            # Check the complete tag
            self::assertSame($locale, $data["locale"], $language);

        }

    }

    /**
     * Exception Rendering
     *
     * Check the public response and whether execution resumes after rendering.
     *
     * @param string $path Local exception endpoint
     * @param string $body Expected output including any continuation marker
     * @return void
     */
    #[TestWith([
        "/exception/exit",
        "Forbidden"
    ])]
    #[TestWith([
        "/exception/continue",
        "Forbidden|continued"
    ])]
    public function testExceptionRendering(string $path, string $body):void {

        # Request the plain text fallback
        $response = $this->_request($path, "application/octet-stream");

        # Preserve the status
        self::assertSame(403, $response["status"]);

        # Check the response format
        self::assertSame("text/plain", $response["type"]);

        # Check the public error and continuation behavior
        self::assertSame($body, $response["body"]);

        # Keep diagnostics out of the headers
        self::assertStringNotContainsString("PRIVATE_FIXTURE_DIAGNOSTIC", $response["headers"]);

    }

}
