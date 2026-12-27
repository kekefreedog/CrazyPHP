<?php declare(strict_types=1);
/**
 * Test Url
 *
 * Test invalid inputs in HTTP response helpers
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace Tests\Library\String;

/**
 * Dependances
 */
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use CrazyPHP\Library\String\Url;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Url Test
 *
 * Test invalid inputs in HTTP response helpers
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class UrlTest extends TestCase{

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
            "phpunit_test"    =>  true,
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

        # Reset env
        Env::reset();

    }

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Curl Invalid Inputs
     *
     * Invalid inputs must return false before attempting a network request.
     *
     * @return void
     */
    public function testCurlInvalidInputs():void {

        # Set inputs
        $inputs = [
            null,
            false,
            true,
            0,
            123,
            [],
            [
                "url"
            ],
            new \stdClass(),
            "",
        ];

        # Iteration of inputs
        foreach($inputs as $input){

            # Assert
            $this->assertFalse(Url::getHttpResponseCode_using_curl($input));

        }

    }

    /**
     * Test Get Headers Invalid Inputs
     *
     * Invalid inputs must return false before attempting a network request.
     *
     * @return void
     */
    public function testGetHeadersInvalidInputs():void {

        # Set inputs
        $inputs = [
            null,
            false,
            true,
            0,
            123,
            [],
            [
                "url"
            ],
            new \stdClass(),
            "",
        ];

        # Iteration of inputs
        foreach($inputs as $input){

            # Assert
            $this->assertFalse(Url::getHttpResponseCode_using_getheaders($input));

        }

    }

    /**
     * Test Missing Http Status
     *
     * @return void
     */
    public function testMissingHttpStatus():void {

        # Reject an invalid IPv6 literal before any network connection
        $this->assertFalse(Url::getHttpResponseCode_using_curl("http://[incorrect"));

        # A local file cannot provide HTTP response headers
        $this->assertFalse(Url::getHttpResponseCode_using_getheaders("file://".__FILE__));

    }

    /**
     * Test Header Lines Without A Status
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testHeaderLinesWithoutStatus():void {

        # Isolate the header reader from the network and other URL tests
        require __DIR__."/fixtures/ResponseHeaders.php";

        # Ignore status-like text in ordinary response headers
        $this->assertFalse(Url::getHttpResponseCode_using_getheaders("https://example.test/"));

    }

    /**
     * Test Local Addresses
     *
     * Check URL syntax and host classification without connecting to a network.
     *
     * @return void
     */
    public function testLocalAddresses():void {

        # Reject empty URLs
        $this->assertFalse(Url::check(""));

        # Accept a syntactically valid URL
        $this->assertTrue(Url::check("https://example.test/"));

        # Handle an empty path
        $this->assertSame([], Url::decompose(""));

        # Check a subdomain
        $this->assertTrue(Url::isInternal("https://app.example.test/", "example.test"));

        # Reject a similar domain
        $this->assertFalse(Url::isInternal("https://otherexample.test/", "example.test"));

        # Preserve server parameters
        $server = $_SERVER;

        # Simulate an HTTPS request
        try{

            # Use a reserved test host
            $_SERVER["HTTP_HOST"] = "example.test";

            # Set the secure scheme
            $_SERVER["REQUEST_SCHEME"] = "https";

            # Verify the request origin
            $this->assertSame("https://example.test", Url::getCurrent());

        }finally{

            # Restore request parameters
            $_SERVER = $server;

        }

    }

}
