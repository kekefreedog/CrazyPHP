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
use CrazyPHP\Library\Array\Module\Map;
use CrazyPHP\Library\Array\Api;
use PHPUnit\Framework\TestCase;

/**
 * Arrays Api Test
 *
 * Methods for test interactions with api array
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class ArraysApiTest extends TestCase{

    /**
     * Test Array Api
     * 
     * @return void
     */
    public function testArrayApi():void {

        # Set map
        $map = [
            'version'     =>  [
                'getType'           =>  "version type",
                'getPackageName'    =>  "package name",
            ],
            'delivery'    =>  [
                'getType'           =>  "delivery type",
                'getPackageName'    =>  "delivery name",
            ],
        ];

        # New api
        $api = new Api($map);

        # Check result 1
        $this->assertEquals($api->version->getType(), $map["version"]["getType"]);

        # Check result 2
        $this->assertIsObject($api->delivery);

    }

    /**
     * Merge multidimensional array test
     * 
     * @return void
     */
    public function testArrayApiWithPath():void {

        # Set map
        $map = [
            'version'     =>  [
                'getType'           =>  "version type",
                'getPackageName'    =>  "package name",
            ],
            'delivery'    =>  [
                'getType'           =>  "delivery type",
                'getPackageName'    =>  "delivery name",
            ],
            'method'      =>  [
                'getTest'    =>  "test"
            ]
        ];

        # Create temp file
        $tmpFile = tempnam(sys_get_temp_dir(), 'test_');

        // Encode JSON
        $json = json_encode($map, JSON_PRETTY_PRINT);

        // Write file
        file_put_contents($tmpFile, $json);

        # New api
        $api = new Api($tmpFile, "Tests\Library\Array\Test");
        
        # Check result 1
        $this->assertEquals($api->method->getTest(), Test::test());

        # Remove tmp file
        unlink($tmpFile);

    }

    /**
     * Merge Array Api With Path Alias
     * 
     * @return void
     */
    public function testArrayApiWithPathWithAlias():void {

        # Set map
        $map = [
            'version'     =>  [
                'getType'           =>  "version type",
                'getPackageName'    =>  "package name",
            ],
            'delivery'    =>  [
                'getType'           =>  "delivery type",
                'getPackageName'    =>  "delivery name",
            ],
            'method'      =>  [
                'getTest'    =>  "test"
            ]
        ];

        # Create temp file
        $tmpFile = tempnam(sys_get_temp_dir(), 'test_');

        // Encode JSON
        $json = json_encode($map, JSON_PRETTY_PRINT);

        // Write file
        file_put_contents($tmpFile, $json);

        # New api
        $api = new Api($tmpFile, [
            "Tests\\Library\\Array\\Test"
        ]);
        
        # Check result 1
        $this->assertEquals($api->method->getTest(), Test::test());

        # Remove tmp file
        unlink($tmpFile);

    }

    /**
     * Test Module Dispatch
     *
     * Distinguish mapped callbacks, default actions and unknown methods.
     *
     * @return void
     */
    public function testModuleDispatch():void {

        # Provide a nested action
        $api = new Api([
            "tools"    =>  [
                "read"    =>  static fn(Api $owner, string $key):string => $owner->tools->describe($key),
                "describe"    =>  null
            ]
        ]);

        # Verify callback arguments and fallback formatting
        $this->assertSame('tools.describe called with ["size"]', $api->tools->read("size"));

        # Require an explicit mapping
        $this->expectException(\BadMethodCallException::class);

        # Invoke an unknown method
        $api->tools->missing();

    }

    /**
     * Test Missing Module
     *
     * Reject lookups without a configured module.
     *
     * @return void
     */
    public function testMissingModule():void {

        # Check the missing module name
        $this->expectExceptionMessage("Module 'absent' not found");

        # Read the missing module
        (new Api([]))->__get("absent");

    }

    /**
     * Test Invalid Map
     *
     * Reject an empty map path.
     *
     * @return void
     */
    public function testInvalidMap():void {

        # Expect a configuration error
        $this->expectExceptionMessage("Invalid map array given");

        # Read an empty map path
        new Api("");

    }

    /**
     * Test Mapped Value Cache
     *
     * Keep a cached result across reads and ignore other keys.
     *
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testMappedValueCache():void {

        # Access the protected cache through an isolated map fixture
        $read = \Closure::bind(static fn(string $key):mixed => Test::_getCache($key), null, Test::class);

        # Prepare a write using the same scope
        $write = \Closure::bind(static fn(string $key, string $value) => Test::_setCache($key, $value), null, Test::class);

        # Check a new key
        $this->assertNull($read("package"));

        # Save the resolved value
        $write("package", "framework");

        # Check the cached entry
        $this->assertSame("framework", $read("package"));

        # Check key isolation
        $this->assertNull($read("other"));

    }

}

/** Public Class
 ******************************************************
 */

/** Test */
class Test extends Map { public static function test(Api|null $class = null, string $input = "") { return $input ? $input : "test complete"; } }