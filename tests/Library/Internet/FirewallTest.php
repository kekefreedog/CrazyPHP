<?php declare(strict_types=1);
/**
 * Test Internet
 *
 * Test Internet Classes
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
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\Internet\Firewall;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\Config;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Firewall Test
 *
 * Methods for test firewall class
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class FirewallTest extends TestCase {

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
     * Test White List
     * 
     * @return void
     */
    public function testWhitelist():void {

        # Get white list
        $result = Firewall::whitelist();

        # Asset
        $this->assertEquals([
            "*"
        ], $result);

    }

    /**
     * Test Black List
     * 
     * @return void
     */
    public function testBlacklist():void {

        # Get white list
        $result = Firewall::blacklist();

        # Asset
        $this->assertEquals([], $result);

    }

    /**
     * Test Excluded Clients
     *
     * @param string $address Client address
     * @param string $rule Exclusion rule
     * @return void
     */
    #[TestWith([
        "192.0.2.7",
        "192.0.2.7"
    ])]
    #[TestWith([
        "192.0.2.8",
        "192.0.2.0/24"
    ])]
    #[TestWith([
        "198.51.100.1",
        "*"
    ])]
    public function testExcludedClients(string $address, string $rule):void {

        # Save the file configuration for subsequent tests
        $previous = $GLOBALS[Config::PREFIX] ?? [];

        # Isolate the exclusion list
        try{

            # Use documentation addresses and a local PSR request
            $GLOBALS[Config::PREFIX]["Firewall"] = [
                "Firewall"    =>  [
                    "host"    =>  [
                        "allowed"     =>  [
                            "*"
                        ],
                        "excluded"    =>  [
                            "203.0.113.1",
                            "203.0.113.0/24",
                            $rule
                        ]
                    ]
                ]
            ];

            # Prepare the server address
            $request = new ServerRequest("GET", "/", [], null, "1.1", [
                "REMOTE_ADDR"    =>  $address
            ]);

            # Resolve the address from the request
            $this->assertSame($address, Firewall::getClientIp($request));

            # Require the framework to refuse excluded clients
            $this->expectException(CrazyException::class);

            # Return the forbidden status
            $this->expectExceptionCode(403);

            # Apply the configured policy
            Firewall::check($request);

        }finally{

            # Remove fixture rules
            $GLOBALS[Config::PREFIX] = $previous;

        }

    }

    /**
     * Apply the configured host lists to a local request.
     *
     * @param string $address Client address
     * @param array $allowed Permitted hosts
     * @param array $excluded Explicitly denied hosts
     * @param bool $blocked Expected policy decision
     * @return void
     */
    #[TestWith(["192.0.2.7", ["192.0.2.7"], [], false])]
    #[TestWith(["192.0.2.8", ["192.0.2.7"], [], true])]
    #[TestWith(["192.0.2.8", ["192.0.2.0/24"], [], false])]
    #[TestWith(["198.51.100.8", ["192.0.2.0/24"], [], true])]
    #[TestWith(["192.0.2.7", ["192.0.2.0/24"], ["192.0.2.7"], true])]
    #[TestWith(["192.0.2.7", [], [], false])]
    #[TestWith(["192.0.2.7", ["*"], [], false])]
    #[TestWith(["2001:db8::7", ["*"], [], false])]
    #[TestWith(["2001:db8::7", ["2001:db8::7"], [], false])]
    #[TestWith(["2001:db8::7", ["2001:0db8:0:0:0:0:0:7"], [], false])]
    #[TestWith(["2001:db8::8", ["2001:db8::7"], [], true])]
    #[TestWith(["2001:db8::7", ["*"], ["2001:db8::7"], true])]
    #[TestWith(["2001:db8::7", [], ["*"], true])]
    #[TestWith(["2001:db8::7", ["192.0.2.0/24", "2001:db8::7"], [], false])]
    #[TestWith(["192.0.2.7", ["0.0.0.0/0"], [], false])]
    #[TestWith(["192.0.2.7", ["192.0.2.7/32"], [], false])]
    #[TestWith(["192.0.2.8", ["192.0.2.7/32"], [], true])]
    #[TestWith(["192.0.2.7", ["192.0.2.0/33", "192.0.2.7"], [], false])]
    #[TestWith(["192.0.2.7", ["192.0.2.0/invalid"], [], true])]
    #[TestWith(["192.0.2.7", ["invalid/0"], [], true])]
    #[TestWith(["192.0.2.7", ["2001:db8::/64"], [], true])]
    #[TestWith(["192.0.2.7", [null, 123, "192.0.2.7"], [], false])]
    public function testHostRules(string $address, array $allowed, array $excluded, bool $blocked):void {

        # Save the existing configuration
        $previous = $GLOBALS[Config::PREFIX] ?? [];

        # Isolate each set of rules
        try{

            # Configure the current policy in memory
            $GLOBALS[Config::PREFIX]["Firewall"] = [
                "Firewall" => ["host" => ["allowed" => $allowed, "excluded" => $excluded]]
            ];

            # Verify the decision before applying it to the request
            $this->assertSame($blocked, Firewall::isBlocked($address));

            # Construct a request without opening a network connection
            $request = new ServerRequest("GET", "/", [], null, "1.1", [
                "REMOTE_ADDR"             =>  $address,
                "HTTP_CLIENT_IP"          =>  "192.0.2.7",
                "HTTP_X_FORWARDED_FOR"    =>  "192.0.2.7"
            ]);

            # Check the status produced for a denied request
            if($blocked){

                # Require the framework exception
                $this->expectException(CrazyException::class);

                # Verify the forbidden response
                $this->expectExceptionCode(403);

            }

            # Allow accepted requests to proceed without an exception
            Firewall::check($request);

        }finally{

            # Restore unrelated application settings
            $GLOBALS[Config::PREFIX] = $previous;

        }

    }

    /**
     * Require a valid server address for middleware decisions.
     *
     * @param array $server Server parameters
     * @return void
     */
    #[TestWith([[]])]
    #[TestWith([["REMOTE_ADDR" => "invalid"]])]
    #[TestWith([["REMOTE_ADDR" => null]])]
    #[TestWith([["HTTP_X_FORWARDED_FOR" => "192.0.2.7"]])]
    public function testMissingPeer(array $server):void {

        $request = new ServerRequest("GET", "/", [], null, "1.1", $server);
        $this->expectException(CrazyException::class);
        $this->expectExceptionCode(403);
        Firewall::check($request);

    }

    /**
     * Test Request Addresses
     *
     * Read valid client address metadata and check the default rules.
     *
     * @return void
     */
    public function testRequestAddresses():void {

        # Server metadata takes precedence over client-provided headers
        $peer = new ServerRequest("GET", "/", [], null, "1.1", [
            "REMOTE_ADDR"             =>  "192.0.2.3",
            "HTTP_CLIENT_IP"          =>  "192.0.2.1",
            "HTTP_X_FORWARDED_FOR"    =>  "192.0.2.2"
        ]);
        $this->assertSame("192.0.2.3", Firewall::getClientIp($peer));
        $this->assertNull(Firewall::getClientIp(new ServerRequest("GET", "/")));
        $this->assertTrue(Firewall::isBlocked("invalid"));

        # Prepare a request carrying client IP metadata
        $request = new ServerRequest("GET", "/", [], null, "1.1", [
            "HTTP_CLIENT_IP"    =>  "192.0.2.1"
        ]);

        # Check client metadata
        $this->assertSame("192.0.2.1", Firewall::getClientIp($request));

        # Prepare forwarded metadata
        $forwarded = new ServerRequest("GET", "/", [], null, "1.1", [
            "HTTP_X_FORWARDED_FOR"    =>  "192.0.2.2"
        ]);

        # Check forwarded metadata
        $this->assertSame("192.0.2.2", Firewall::getClientIp($forwarded));

        # Verify the default configuration permits the example address
        $this->assertFalse(Firewall::isBlocked("192.0.2.1"));

    }

}
