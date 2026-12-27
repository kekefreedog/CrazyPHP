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
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\Form\Validate;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Validate Test
 *
 * Methods for test validate methods
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class ValidateTest extends TestCase{

    /** Public constants
     ******************************************************
     */

    /** @var array INPUT */
    public const INPUT = [
        "phoneNumber"    =>  [
            "0694450403",
            "+33694454345",
            "toto",
            "0123456789012"
        ]
    ];

    /** @var array RESULT */
    public const OUTPUT = [
        "phoneNumber"    =>  [
            true,
            true,
            false,
            false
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
     * Test Simple Text Validation
     *
     * @return void
     */
    public function testSimpleTextValidation():void {

        # Preserve international labels and digits
        $this->assertTrue(Validate::isClean("Café 東京 42"));

        # Accept decomposed accents
        $this->assertTrue(Validate::isClean("Cafe\u{0301}"));

        # Require a letter or number
        $this->assertFalse(Validate::isClean("   "));

        # Reject markup
        $this->assertFalse(Validate::isClean("<em>Title</em>"));

        # Reject line breaks
        $this->assertFalse(Validate::isClean("A\nB"));

        # Reject invalid UTF-8
        $this->assertFalse(Validate::isClean("\xFF"));

    }

    /**
     * Test Web Urls Require The Requested Scheme And Host
     *
     * @return void
     */
    public function testWebUrlsRequireTheRequestedSchemeAndHost():void {

        # Prepare an HTTP URL with a port
        $http = "http://localhost:8080/path?q=1";

        # Prepare a mixed-case HTTPS URL
        $https = "HTTPS://example.org/path#fragment";

        # Accept a valid HTTP URL
        $this->assertTrue(Validate::isHttp($http));

        # Reject HTTP for HTTPS fields
        $this->assertFalse(Validate::isHttps($http));

        # Accept mixed-case HTTPS
        $this->assertTrue(Validate::isHttps($https));

        # Reject HTTPS for HTTP fields
        $this->assertFalse(Validate::isHttp($https));

        # Exercise invalid web URLs
        foreach([
            "",
            "/path",
            "//example.org",
            "ftp://example.org",
            "http://",
            "https://a b",
            "http://user@example.org",
            "https://example.org\\path"
        ] as $url){

            # Reject invalid HTTP URLs
            $this->assertFalse(Validate::isHttp($url));

            # Reject invalid HTTPS URLs
            $this->assertFalse(Validate::isHttps($url));

        }

    }

    /**
     * Test Generic Url Validator Handles Missing Values
     *
     * @return void
     */
    public function testGenericUrlValidatorHandlesMissingValues():void {

        # Preserve non-web URL support
        $this->assertTrue(Validate::isValidUrl([
            "value"    =>  "ftp://example.org"
        ]));

        # Expect a validation error
        $this->expectException(CrazyException::class);

        # Require a client error
        $this->expectExceptionCode(400);

        # Validate a missing value
        Validate::isValidUrl([]);

    }

    /**
     * Test Is Mobile Phone
     * 
     * @return void
     */
    public function testIsMobilePhone():void {

        # Iteration input
        foreach(self::INPUT["phoneNumber"] as $i => $input)

            # Assert
            $this->assertEquals(self::OUTPUT["phoneNumber"][$i], Validate::isMobilePhone($input), "\"$input\" is not valid");

    }
    /**
     * Test Is Static Method
     * 
     * @return void
     */
    public function testIsStaticMethod():void {

        # Set input
        $input = "Tests\Library\File\ValidateTest::setUpBeforeClass";

        # Check is true
        $this->assertTrue(Validate::isStaticMethod($input));

        # Check is false
        $this->assertFalse(Validate::isStaticMethod($input."Suffix"));

        # Check is false
        $this->assertFalse(Validate::isStaticMethod(""));

    }

    /**
     * Test Upload Restrictions
     *
     * @param string $rule Restriction on file extensions
     * @param string $extension Accepted or excluded format
     * @param bool $accepted Expected outcome
     * @return void
     */
    #[TestWith([
        "extAllow",
        "JSON",
        true
    ])]
    #[TestWith([
        "extAllow",
        "png",
        false
    ])]
    #[TestWith([
        "extOmit",
        "json",
        false
    ])]
    #[TestWith([
        "extOmit",
        "png",
        true
    ])]
    public function testUploadRestrictions(string $rule, string $extension, bool $accepted):void {

        # Use a real JSON document as the upload source
        $path = dirname(__DIR__, 3)."/package.json";

        # Construct the standard PHP file record
        $file = [
            "name"        =>  "document.json",
            "type"        =>  "application/json",
            "tmp_name"    =>  $path,
            "size"        =>  filesize($path),
            "error"       =>  UPLOAD_ERR_OK
        ];

        # Require a framework error when the rule excludes the document
        if(!$accepted)

            # Verify a controlled rejection
            $this->expectException(CrazyException::class);

        # Apply the rule using the public form validator
        $field = (new Validate([
            "name"     =>  "attachment",
            "type"     =>  "FILE",
            "value"    =>  $file,
            $rule      =>  $extension
        ]))->getResult();

        # Preserve the accepted upload data
        $this->assertSame($file, $field["value"]);

    }

    /**
     * Test Upload Status And Size
     *
     * @return void
     */
    public function testUploadStatusAndSize():void {

        # Reject malformed and unsuccessful uploads
        foreach([
            [],
            [
                "error"    =>  []
            ],
            [
                "error"    =>  UPLOAD_ERR_NO_FILE
            ],
            [
                "error"    =>  UPLOAD_ERR_INI_SIZE
            ],
            [
                "error"    =>  UPLOAD_ERR_PARTIAL
            ],
            [
                "error"    =>  UPLOAD_ERR_OK,
                "size"     =>  1000001
            ]
        ] as $file){

            # Return false in non-throwing mode
            $this->assertFalse(Validate::isValidFile($file));

        }

        # Accept the inclusive limit
        $this->assertTrue(Validate::isValidFile([
            "error"    =>  UPLOAD_ERR_OK,
            "size"     =>  1000000
        ]));

        # Require an actionable error in strict mode
        $this->expectException(CrazyException::class);

        # Preserve the upload error message
        $this->expectExceptionMessage("No file sent");

        # Repeat in strict mode
        Validate::isValidFile([
            "error"    =>  UPLOAD_ERR_NO_FILE
        ], true);

    }

}
