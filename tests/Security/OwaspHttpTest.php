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
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\File\MessagePack;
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
        "/error?catch_state=1",
        "text/html",
        "application/json",
        500
    ], "SPA state error")]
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

    /** Private Methods | Loopback server
     ******************************************************
     */

    /**
     * Give each test an isolated PHP process and an OS-assigned port.
     *
     * @param string $path Local fixture path
     * @param string $accept Requested representation
     * @return array HTTP status, media type, headers and body
     */
    private function _request(string $path, string $accept):array {

        # Prepare result
        $result = [];

        # Bind exclusively to loopback without inheriting application environment variables
        $server = proc_open([
            PHP_BINARY,
            "-S",
            "127.0.0.1:0",
            "router.php"
        ], [
            2    =>  [
                "pipe",
                "w"
            ]
        ], $pipes, __DIR__."/fixture", []);

        # Fail if the server could not start
        self::assertIsResource($server);

        # Release the process even if a request or assertion fails
        try{

            # Watch the server's diagnostic pipe for the startup banner
            $read = [
                $pipes[2]
            ];

            # Ignore write readiness
            $write = null;

            # Ignore out-of-band events
            $except = null;

            # Bound the wait for the server to bind
            self::assertSame(1, stream_select($read, $write, $except, 5), "PHP server startup timed out");

            # Read the port chosen by the local server
            $started = preg_match('~http://127\.0\.0\.1:(\d+)\) started~', (string) fgets($pipes[2]), $address);

            # Refuse to contact any other endpoint
            self::assertSame(1, $started, "PHP did not start its loopback server");

            # Connect only to the fixture
            $client = curl_init("http://127.0.0.1:".$address[1].$path);

            # Disable proxies and redirects and bound the request
            self::assertTrue(curl_setopt_array($client, [
                CURLOPT_PROXY             =>  "",
                CURLOPT_FOLLOWLOCATION    =>  false,
                CURLOPT_TIMEOUT           =>  5,
                CURLOPT_RETURNTRANSFER    =>  true,
                CURLOPT_HEADER            =>  true,
                CURLOPT_HTTPHEADER        =>  [
                    "Accept: ".$accept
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

        }

        # Return result
        return $result;

    }

}
