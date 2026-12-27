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
use CrazyPHP\Library\String\Strings;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * String test
 *
 * Methods for test interactions with string
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class StringTest extends TestCase{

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
     * Test Secure Password Preserves Length And Character Groups
     *
     * @return void
     */
    public function testSecurePasswordPreservesLengthAndCharacterGroups():void {

        # Verify the default length
        $this->assertSame(12, strlen(Strings::generateSecurePassword()));

        # Exercise minimum and longer passwords
        foreach([
            4,
            12,
            64
        ] as $length){

            # Generate a password
            $password = Strings::generateSecurePassword($length);

            # Verify the requested length
            $this->assertSame($length, strlen($password));

            # Require an uppercase letter
            $this->assertMatchesRegularExpression("/[A-Z]/", $password);

            # Require a lowercase letter
            $this->assertMatchesRegularExpression("/[a-z]/", $password);

            # Require a digit
            $this->assertMatchesRegularExpression("/[0-9]/", $password);

            # Require a special character
            $this->assertMatchesRegularExpression("/[^A-Za-z0-9]/", $password);

        }

    }

    /**
     * Test Is Valid Method
     * 
     * @return void
     */
    public static function testIsValidMethod():void {

        # Check hex
        static::assertTrue(Strings::isValidMethod("CrazyPHP\Library\String\Strings::isValidMethod"));

        # Check rgb
        static::assertFalse(Strings::isValidMethod("toto"));

    }
    
    /** Public constants
     ******************************************************
     */

    /**
     * Hash Inputs
     *
     * Preserve Unicode, path separators and numeric types in cache keys.
     *
     * @return void
     */
    public function testHashInputs():void {

        # Hash a structured value
        $hash = Strings::hash("café/東京", 1.0);

        # Verify the serialized bytes
        $this->assertSame(hash("sha256", '["café/東京",1.0]'), $hash);

        # Keep integers distinct
        $this->assertNotSame($hash, Strings::hash("café/東京", 1));

        # Reject invalid Unicode
        $this->expectException(\JsonException::class);

        # Pass an invalid byte
        Strings::hash("\xff");

    }

}
