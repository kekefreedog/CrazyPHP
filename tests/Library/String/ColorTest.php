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
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use CrazyPHP\Library\String\Color;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Color test
 *
 * Methods for test interactions with color
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
# Ignore PHP 8.5 "(double) cast" deprecations raised by ozdemirburak/iris until it is fixed upstream
#[IgnoreDeprecations]
class ColorTest extends TestCase{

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
     * Test Color Valid
     * 
     * @return void
     */
    public static function testColorValid():void {

        # Check hex
        static::assertTrue(Color::isValid("#a2837a"));

        # Check rgb
        static::assertTrue(Color::isValid("rgb(255, 0, 255)"));

    }

    /**
     * Test Color Invalid
     * 
     * @return void
     */
    public static function testColorInvalid():void {

        # Check valid
        static::assertFalse(Color::isValid("toto"));

    }

    /**
     * test Color Package
     * 
     * @return void
     */
    public static function testColorInstance():void {

        # New instance
        $color = new Color('rgba(93,111,222,0.33)');

        # Not numfmt_get_locale
        static::assertNotNull($color);

    }

    /**
     * Test Remove Package
     * 
     * @return void
     */
    public static function testToHex():void {

        # New instance
        $color = new Color('rgb(76,175,80)');

        # Convert
        $result = $color->toHex();

        # Check
        static::assertEquals("#4caf50", $result);

    }

    /**
     * Test Remove Package
     * 
     * @return void
     */
    public static function testToHexa():void {

        # New instance
        $color = new Color('hsla(300,100,50,1.0)');

        # Convert
        $result = (string) $color->toHexa();

        # Check
        static::assertEquals("#ff00ffff", $result);

    }
    
    /** Public constants
     ******************************************************
     */

    /**
     * Color Channels
     *
     * Convert a primary color and classify text backgrounds.
     *
     * @return void
     */
    public function testColorChannels():void {

        # Use opaque red
        $red = new Color("#ff0000");

        # Read RGB
        $this->assertSame("rgb(255,0,0)", $red->toRgb());

        # Keep opacity
        $this->assertSame("rgba(255,0,0,1)", $red->toRgba());

        # Read HSL
        $this->assertSame("hsl(0,100%,50%)", $red->toHsl());

        # Read HSLA
        $this->assertSame("hsla(0,100%,50%,1)", $red->toHsla());

        # Classify a bright background
        $this->assertTrue((new Color("#ffffff"))->isLight());

        # Classify a dark background
        $this->assertTrue((new Color("#000000"))->isDark());

        # Name a light background
        $this->assertSame("light", (new Color("#ffffff"))->isLightOrDark());

        # Name a dark background
        $this->assertSame("dark", (new Color("#000000"))->isLightOrDark());

        # Check all six random digits
        $this->assertMatchesRegularExpression("/^#[A-F0-9]{6}$/", Color::randomHex());

    }

}
