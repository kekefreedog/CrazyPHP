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
use PHPUnit\Framework\Attributes\Depends;
use CrazyPHP\Library\File\Composer;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Library\File\File;
use CrazyPHP\Library\File\Json;
use CrazyPHP\Model\Env;

/**
 * Composer Test
 *
 * Methods for test structure folder generator
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class ComposerTest extends TestCase{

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
            "phpunit_test"     =>  true,
            "crazyphp_root"    =>  getcwd(),
            "app_root"         =>  getcwd(),
        ]);

        # Check folder exists
        if(File::exists(self::TEST_PATH)){
            
            # Remove cache folder
            File::removeAll(self::TEST_PATH);

        }else{

            # Create dir
            File::createDirectory(self::TEST_PATH);

        }

        # Copy composer
        File::copy("@crazyphp_root/composer.json", self::COMPOSER_TEST_PATH);

    }


    /**
     * Tear Down After Class
     * 
     * This method is called after the last test of this test class is run.
     * 
     * @return void
     */
    public static function tearDownAfterClass():void {
           
        # Remove cache folder
        File::removeAll(self::TEST_PATH);

        # Remove folder
        File::remove(self::TEST_PATH);

        # Reset env
        Env::reset();

    }

    /** Public method | Tests
     ******************************************************
     */

    /**
     * test Require Package
     * 
     * @return void
     */
    public function testRequirePackage():void {

        # Require package
        Composer::requirePackage(self::PACKAGE_TEST, false, false, self::COMPOSER_TEST_PATH);

        # Get require
        $require = Composer::get("require", self::COMPOSER_TEST_PATH);

        # Check 
        $this->assertArrayHasKey(self::PACKAGE_TEST, $require);

    }

    /**
     * Test Remove Package
     * 
     * @return void
     */
    #[Depends("testRequirePackage")]
    public function testRemovePackage():void {

        # Require package
        Composer::removePackage(self::PACKAGE_TEST, false, self::COMPOSER_TEST_PATH);

        # Get require
        $require = Composer::get("require", self::COMPOSER_TEST_PATH);

        # Check 
        $this->assertArrayNotHasKey(self::PACKAGE_TEST, $require);

    }

    /**
     * Test Get Dependencies
     * 
     * @return void
     */
    public function testGetDependencies():void {

        # Get depedencies
        $result = Composer::getDependencies("@crazyphp_root/composer.lock");

        # Check result
        $this->assertNotEmpty($result);

    }

    /**
     * Detect Non Commercial Dependecies
     * 
     * @return void
     */
    public function testDetectNonCommercialDependecies():void {

        # Get result
        $result = Composer::detectNonCommercialDependecies("@crazyphp_root/composer.lock");

        # Check is empty
        $this->assertEmpty($result, "You are using non-commercial dependency !!!");

    }
    
    /**
     * Test Composer License Choices
     *
     * Distinguish alternative licenses from mandatory combinations in lock metadata.
     *
     * @return void
     */
    public function testLicenseChoices():void {

        # Use a separate lock name to isolate the dependency cache
        $path = self::TEST_PATH."license-choices.lock";

        # Exercise the same metadata format for runtime and development packages
        Json::create($path, [
            "packages"        =>  [
                [
                    "name"       =>  "fixture/choice",
                    "license"    =>  [
                        "Apache-2.0",
                        "GPL-2.0+"
                    ]
                ],
                [
                    "name"       =>  "fixture/required",
                    "license"    =>  [
                        "(MIT AND GPL-3.0-only)"
                    ]
                ],
                [
                    "name"       =>  "fixture/single",
                    "license"    =>  "GPL-2.0-only"
                ],
                [
                    "name"    =>  "fixture/unspecified"
                ]
            ],
            "packages-dev"    =>  [
                [
                    "name"       =>  "fixture/reversed",
                    "license"    =>  [
                        "GPL-2.0+",
                        "Apache-2.0"
                    ]
                ],
                [
                    "name"       =>  "fixture/restricted",
                    "license"    =>  [
                        "AGPL-3.0-only",
                        " ",
                        "LGPL-2.1-only"
                    ]
                ]
            ]
        ]);

        # Scan the fixture with the public lock file API
        $flagged = Composer::detectNonCommercialDependecies($path);

        # Report each restricted package once and preserve the input order
        $this->assertSame([
            "fixture/required",
            "fixture/single",
            "fixture/restricted"
        ], array_column($flagged, "name"));

    }

    /** Public constants
     ******************************************************
     */

    /* Package to test */
    public const PACKAGE_TEST = "guzzlehttp/guzzle";

    /* Path */
    public const TEST_PATH = "@crazyphp_root/tests/.cache/cache/";

    /* Composer Test Path */
    public const COMPOSER_TEST_PATH = "@crazyphp_root/tests/.cache/cache/composer.json";

}
