<?php declare(strict_types=1);
/**
 * Test Exception
 *
 * Test Exception Classes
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
use CrazyPHP\Library\Exception\HttpStatusCode;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Http Status Code Test
 *
 * Methods for test Http Status Code Collection
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class HttpStatusCodeTest extends TestCase{

    /** Public constants method
     ******************************************************
     */

    /**
     * Root path of the test
     */
    public const DEFAULT = [
        "code"            =>  null,
        'type'            =>  null,
        "detail"          =>  null,
        "_status_code"    =>  [
            "title"    =>  "Error",
            "style"    =>  [
                "color"    =>  [
                    "text"    =>  "white",
                    "fill"    =>  "grey darken-1"
                ],
                "icon"     =>  [
                    "class"    =>  "material-icons",
                    "text"     =>  "error"
                ]
            ]
        ]
    ];

    /**
     * Toot path of the test 001
     */
    public const OUTPUT_1 = [
        "code"            =>  1,
        "type"            =>  "Warning",
        "detail"          =>  "Detail",
        "_status_code"    =>  [
            "title"    =>  "Test",
            "style"    =>  [
                "color"    =>  [
                    "text"    =>  "red",
                    "fill"    =>  "red darken-1"
                ],
                "icon"     =>  [
                    "class"    =>  "material-icons",
                    "text"     =>  "add"
                ],
            ]
        ]
    ];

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
            "crazyphp_root"    =>  getcwd(),
            "phpunit_test"     =>  true,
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
     * Test Get All
     * 
     * @return void
     */
    public function testGetAll():void {

        # Get 404
        $input = HttpStatusCode::getAll();

        # File content
        $fileContent = File::open("@crazyphp_root/resources/Yml/HttpStatusCode.yml");

        # Get output
        $output = $fileContent["HttpStatusCode"] ?? [];

        # Assert
        $this->assertEquals($output, $input);

    }

    /**
     * Test Get Default
     * 
     * @return void
     */
    public function testGetDefault():void {

        # Get default
        $input = HttpStatusCode::getDefault();

        # Assert
        $this->assertEquals(self::DEFAULT, $input);

    }

    /**
     * Test Get 404
     * 
     * @return void
     */
    public function testGet404():void {

        # Get 404
        $input = HttpStatusCode::get(404);

        # File content
        $fileContent = File::open("@crazyphp_root/resources/Yml/HttpStatusCode.yml");

        # Get output
        $output = $fileContent["HttpStatusCode"][404] ?? [];

        # Assert
        $this->assertEquals($output, $input);

    }

    /**
     * Test Get Unknow number
     * 
     * @return void
     */
    public function testGet001():void {

        # Get 404
        $input = HttpStatusCode::get(001, static::OUTPUT_1);

        # Assert
        $this->assertEquals(static::OUTPUT_1, $input);

    }

    /**
     * Invalid Collection
     *
     * Reject malformed collections and distinguish a missing fallback entry.
     *
     * @param string $yaml Isolated status configuration
     * @param string $message Expected diagnostic
     * @return void
     */
    #[TestWith([
        "Other: {}",
        "collection file is not valid"
    ])]
    #[TestWith([
        "HttpStatusCode: {404: {code: 404}}",
        "Default does not exist"
    ])]
    public function testInvalidCollection(string $yaml, string $message):void {

        # Remember the active framework root
        $previous = Env::get("crazyphp_root");

        # Isolate the configuration
        $root = sys_get_temp_dir()."/crazy-status-".bin2hex(random_bytes(8));

        # Create the fixture directory
        mkdir($root."/resources/Yml", 0700, true);

        # Protect the surrounding suite
        try{

            # Provide the test collection
            file_put_contents($root."/resources/Yml/HttpStatusCode.yml", $yaml);

            # Resolve status metadata from the fixture
            Env::set([
                "crazyphp_root"    =>  $root
            ]);

            # Require a framework exception
            $this->expectException(CrazyException::class);

            # Identify a server configuration error
            $this->expectExceptionCode(500);

            # Check the failure reason
            $this->expectExceptionMessage($message);

            # Request an unlisted status
            HttpStatusCode::get(599);

        }finally{

            # Restore the framework root
            Env::set([
                "crazyphp_root"    =>  $previous
            ]);

            # Remove only this fixture
            File::removeWithin(dirname($root), basename($root));

        }

    }

    /**
     * Test Status Overrides
     *
     * Replace one field without losing nested styles or changing later lookups.
     *
     * @return void
     */
    public function testStatusOverrides():void {

        # Read the original entry
        $original = HttpStatusCode::get(404);

        # Customize only the public title
        $custom = HttpStatusCode::get(404, [
            "_status_code"    =>  [
                "title"    =>  "Missing page"
            ]
        ]);

        # Apply the title override
        $this->assertSame("Missing page", $custom["_status_code"]["title"]);

        # Preserve the remaining presentation settings
        $this->assertSame($original["_status_code"]["style"], $custom["_status_code"]["style"]);

        # Keep the original entry available
        $this->assertSame($original, HttpStatusCode::get(404));

    }

}
