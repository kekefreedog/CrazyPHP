<?php declare(strict_types=1);
/**
 * Test File
 *
 * Test File Classes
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
use CrazyPHP\Library\Form\Process;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Header Test
 *
 * Methods for test structure folder generator
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class ProcessTest extends TestCase{
    
    /** Public constants
     ******************************************************
     */

    /** @var array INPUT */
    public const INPUT = [
        "toto"    =>  [
            "toto"    =>  [
                "value"    =>  "@env_value"
            ],
            "toto"    =>  "{{Test.process}}"
        ]
    ];

    /** @var array RESULT */
    public const RESULT = [
        "toto"    =>  [
            "toto"    =>  [
                "value"    =>  "env_result"
            ],
            "toto"    =>  "process_result"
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
            # App root for composer class
            "crazyphp_root"      =>  getcwd(),
            "phpunit_test"       =>  true,
            "env_value"          =>  "env_result",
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
     * Test Env And Config Values
     * 
     * Test envAndConfigValues function
     * 
     * @return void
     */
    public function testEnvAndConfigValues():void {

        # Set input
        $result = Process::envAndConfigValues(self::INPUT);

        # Check result is equal to header generated
        $this->assertEquals($result, self::RESULT);

    }

    /**
     * Test Reduce Path
     * 
     * Test reducePath function
     * 
     * @return void
     */
    public function testReducePath():void {

        # Set input
        $input = getcwd()."/src/Core";

        # Set output
        $output = "./src/Core";

        # Process
        $result = Process::reducePath($input, "crazyphp_root");

        # Assert
        $this->assertEquals($result, $output);

    }

    /**
     * Test Optional Integer Values
     *
     * @return void
     */
    public function testOptionalIntegerValues():void {

        # Prepare omitted, malformed and valid model fields
        $result = (new Process([
            [
                "name"    =>  "id",
                "type"    =>  "INT"
            ],
            [
                "name"     =>  "score",
                "type"     =>  "INT",
                "value"    =>  "unknown"
            ],
            [
                "name"     =>  "count",
                "type"     =>  "INT",
                "value"    =>  0
            ],
            [
                "name"       =>  "position",
                "type"       =>  "INT",
                "value"      =>  "17",
                "process"    =>  [
                    "intval"
                ]
            ]
        ]))->getResult();

        # Treat a missing generated ID as an optional value
        $this->assertNull($result[0]["value"]);

        # Discard an invalid optional integer
        $this->assertNull($result[1]["value"]);

        # Keep valid values when preparing the document
        $values = Process::compilate($result);

        # Keep zero and run the conversion callback
        $this->assertSame([
            "count"       =>  0,
            "position"    =>  17
        ], $values);

        # Apply the schema order while preserving undeclared fields
        $ordered = Process::sortByConditions($values, [
            [
                "name"    =>  "position"
            ],
            [
                "name"    =>  "group_child"
            ]
        ]);

        # Verify the serialized field order
        $this->assertSame([
            "position",
            "count"
        ], array_keys($ordered));

    }

    /**
     * Test Path Aliases
     *
     * @return void
     */
    public function testPathAliases():void {

        # Include a noncanonical root in the project environment
        Env::set([
            "fixture_path"    =>  getcwd()."/src/.."
        ]);

        # Reduce a canonical file path relative to the alias
        $this->assertSame("./src/Core", Process::reducePath(realpath("src/Core"), "fixture_path"));

        # Keep an absent path unchanged
        $this->assertSame("@missing", Process::reducePath("@missing"));

        # Leave an empty path empty
        $this->assertSame("", Process::camelToPath());

    }

    /**
     * Test Config Substitutions
     *
     * @return void
     */
    public function testConfigSubstitutions():void {

        # Render boolean and nonscalar configuration entries
        $result = Process::configValue("enabled={{Model.0.attributes.0.required}};routes={{Router.app}}");

        # Avoid rendering the contents of arrays
        $this->assertSame("enabled=true;routes=", $result);

    }

}
