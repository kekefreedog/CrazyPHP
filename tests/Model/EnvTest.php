<?php declare(strict_types=1);
/**
 * Test Json
 *
 * Test Json
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace Tests\Library\Array;

/**
 * Dependances
 */
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Env test
 *
 * Methods for test env
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class EnvTest extends TestCase {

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

        # Reset env variables
        Env::reset();

    }

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test PHP Unit test is set well
     * 
     * @return void
     */
    public function testPhpunitTest():void {

        # Check
        $this->assertEquals(true, $GLOBALS[Env::PREFIX][strtoupper("phpunit_test")]);

    }

    /**
     * Test Empty Name
     *
     * Reject empty lookups and ignore blank environment names.
     *
     * @return void
     */
    public function testEmptyName():void {

        # Pass a blank entry
        Env::set([
            ""    =>  "unused"
        ]);

        # Check invalid input handling
        $this->expectExceptionMessage("Input can't be an empty string");

        # Look up an empty key
        Env::has("");

    }

}