<?php declare(strict_types=1);
/**
 * Test Php Unit
 *
 * Test Php Unit
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace Tests\Core;

/**
 * Dependances
 */
use CrazyPHP\Library\File\Config as FileConfig;
use CrazyPHP\Driver\Model\Config as ConfigDriver;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Model\Context;
use CrazyPHP\Library\Array\Arrays;
use CrazyPHP\Library\Cache\Cache;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Core\Model;
use CrazyPHP\Model\Env;

/**
 * Model Core test
 *
 * Methods for test interactions with model into the core
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class ModelDriverConfigTest extends TestCase {
    
    /** Parameters
     ******************************************************
     */

    /**
     * Instance of the cache
     */
    public ?Cache $cache = null;

    /**
     * Model Instance
     */
    public ?Model $modelInstance = null;

    /**
     * Current Model
     */
    public ?array $currentModel = null;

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
            "phpunit_test"       =>  true,
            "crazyphp_root"      =>  getcwd(),
            "app_root"           =>  getcwd(),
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

        Env::reset();

    }

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Model Router Current
     * 
     * @return void
     */
    public function testModelRouterCurrent():void {

        # Load router model
        $this->modelInstance = new Model("Router");

        # Get current model config
        $this->currentModel = $this->modelInstance->getCurrent();

        # Load item in model
        $modelConfig = FileConfig::get("Model");
        $modelConfig = Arrays::filterByKey($modelConfig["Model"], "name", "Router");
        $modelConfig = array_pop($modelConfig);

        # Check configs equals
        $this->assertEquals($modelConfig, $this->currentModel);

    }

    /**
     * Prepare Model Router Create
     * 
     * @return Model
     */
    public function prepareModelRouter():Model {

        # Check model instance 
        if($this->modelInstance === null){

            # Load router model
            $result = new Model("Router");

        # If already set
        }else{

            # Load router model
            $result = $this->modelInstance;

        }

        # Return result
        return $result;

    }

    /**
     * Test Last
     * 
     * @return void
     */
    public function testLast():void {

        # Get model instance
        $modelInstance = $this->prepareModelRouter();

        # Set result
        $result = $modelInstance
            ->readWithFilters(
                [],
                "DESC",
                null,
                [
                    "limit"    =>  1
                ]
            )
        ;

        # Get all routers
        $routers = FileConfig::getValue("Router.app");

        # Get last item
        $lastRouter = array_pop($routers);

        # Check name
        $this->assertEquals($lastRouter["name"], $result[0]["name"]);

    }

    /**
     * Test Fields
     * 
     * @return void
     */
    public function testFields():void {

        # Get model instance
        $modelInstance = $this->prepareModelRouter();

        # Set result
        $result = $modelInstance
            ->readAttributes([
                'summary'    =>  false
            ])
            ->readWithFilters()
        ;

        # Get all routers
        $routers = FileConfig::getValue("Model");

        # Get last item
        $lastRouter = array_pop($routers);

        # Check name
        $this->assertEquals($lastRouter["attributes"], $result);

    }

    /**
     * Test all
     * 
     * @return void
     */
    public function testAll():void {

        # Get model instance
        $modelInstance = $this->prepareModelRouter();

        # Get result
        $result = $modelInstance->readWithFilters();

        # Get all routers
        $routers = FileConfig::getValue("Router.app");

        # Check result
        if(!empty($result))

            # Iteration result
            foreach($result as $key => $item)

                # Check
                $this->assertEquals($routers[$key]["name"], $item["name"]);
        


    }

    /**
     * Test Count
     * 
     * @return void
     */
    public function testCount():void {

        # Get model instance
        $modelInstance = $this->prepareModelRouter();

        # Get result
        $result = $modelInstance->countWithFilters();

        # Get all routers
        $routers = count(FileConfig::getValue("Router.app"));

        # Check
        $this->assertEquals($routers, $result);

    }
    
    /** Constants
     ******************************************************
     */

    /* Path */
    const TEST_PATH = __DIR__."../../../.cache/cache/";

    /* String */
    const TEST_STRING = 'lorem ipsum';

    /* Array */
    const MODEL_TEST = [
        [
            "name"    =>  "Test",
        ]
    ];

    /* Template handlebars */
    const TEST_TEMPLATE = "{{id}} is corresponding to {{name}}";

    /**
     * Test Invalid Configuration Driver
     *
     * @param string $name Configuration model
     * @param string $root Data path
     * @param bool $attributes Include field definitions
     * @param string $message Error category
     * @return void
     */
    #[TestWith([
        "Invalid",
        "",
        false,
        "isn't supported"
    ])]
    #[TestWith([
        "Router",
        "",
        false,
        "No attributes"
    ])]
    #[TestWith([
        "Router",
        "",
        true,
        "Root parameter"
    ])]
    #[TestWith([
        "Router",
        "Router.unavailable",
        true,
        "isn't valid"
    ])]
    public function testInvalidConfigurationDriver(string $name, string $root, bool $attributes, string $message):void {

        # Expect a configuration error
        $this->expectException(CrazyException::class);

        # Preserve the specific validation message
        $this->expectExceptionMessage($message);

        # Attempt creation with an incomplete definition
        new ConfigDriver(name: $name, root: $root, attributes: $attributes ? [
            [
                "name"    =>  "name",
                "type"    =>  "VARCHAR"
            ]
        ] : []);

    }

    /**
     * Test Invalid Limit
     *
     * @return void
     */
    public function testInvalidLimit():void {

        # Use the registered model
        $model = $this->prepareModelRouter();

        # Reject a string in the integer limit option
        $this->expectException(CrazyException::class);

        # Explain the required type
        $this->expectExceptionMessage("integer");

        # Read through the controller-facing API
        $model->readWithFilters(options: [
            "limit"    =>  "many"
        ]);

    }

    /**
     * Test Unsupported Record Lookup
     *
     * @return void
     */
    public function testUnsupportedRecordLookup():void {

        # Require a controlled exception
        $this->expectException(CrazyException::class);

        # Explain that this driver does not support ID lookups
        $this->expectExceptionMessage("Get Id");

        # Request an individual record
        $this->prepareModelRouter()->readById(1);

    }

    /**
     * Test Missing Entity
     *
     * @param string|null $entity Requested entity
     * @param string $message Error category
     * @return void
     */
    #[TestWith([
        null,
        "Entity is missing"
    ])]
    #[TestWith([
        "Unknown",
        "isn't supported"
    ])]
    public function testMissingEntity(?string $entity, string $message):void {

        # Preserve surrounding routing data
        $previous = $GLOBALS[Context::PREFIX] ?? [];

        # Isolate the simulated request
        try{

            # Set the route parameters
            Context::set([
                "entity"    =>  $entity
            ], "routes.current.parameters");

            # Reject the invalid route
            $this->expectException(CrazyException::class);

            # Preserve the diagnostic
            $this->expectExceptionMessage($message);

            # Resolve the current entity
            Model::checkEntityInContext();

        }finally{

            # Restore routing data
            $GLOBALS[Context::PREFIX] = $previous;

        }

    }

    /**
     * Test Router Model Filter
     *
     * @return void
     */
    public function testRouterModelFilter():void {

        # Resolve the application router
        $model = $this->prepareModelRouter();

        # Exercise the common table initialization contract
        $model->createTable();

        # Select a single configured route
        $result = $model->readWithFilters([
            "name"    =>  "Home"
        ]);

        # Exclude the other configured routes
        $this->assertSame([
            "Home"
        ], array_column($result, "name"));

    }

    /**
     * Test Read Only Configuration
     *
     * @return void
     */
    public function testReadOnlyConfiguration():void {

        # Load the router directly through its configuration driver
        $driver = new ConfigDriver(
            name: "Router",
            root: "Router.app",
            attributes: [
                [
                    "name"    =>  "name",
                    "type"    =>  "VARCHAR"
                ]
            ]
        );

        # Capture the original rows
        $before = $driver->run();

        # Exercise the read-only compatibility operations
        $after = $driver
            ->createCollection()
            ->parseSql("SELECT name FROM Router")
            ->ingestData([
                "name"    =>  "Unregistered"
            ])
            ->pushToTrash()
            ->run()
        ;

        # Preserve existing router data
        $this->assertSame($before, $after);

        # Keep page state rows unchanged
        $this->assertSame($before, $driver->_pageStateProcess($after));

    }

    /**
     * Test Current Router Origin
     *
     * @return void
     */
    public function testCurrentRouterOrigin():void {

        # Save request metadata
        $server = $_SERVER;

        # Preserve the surrounding context
        $previous = $GLOBALS[Context::PREFIX] ?? null;

        # Install a local request
        try{

            # Resolve the current route name
            Context::set("Index", "routes.current.name");

            # Simulate the origin behind a proxy
            $_SERVER["HTTP_HOST"] = "app.example.test";

            # Select the internal protocol
            $_SERVER["REQUEST_SCHEME"] = "http";

            # Select the public protocol
            $_SERVER["HTTP_X_FORWARDED_PROTO"] = "https";

            # Use the public origin for generated route links
            $this->assertSame("https://app.example.test/", ConfigDriver::getRouterPath());

        }finally{

            # Restore request metadata
            $_SERVER = $server;

            # Restore the previous route
            if($previous === null)

                # Remove the temporary context
                unset($GLOBALS[Context::PREFIX]);
            else

                # Reinstate the surrounding request
                $GLOBALS[Context::PREFIX] = $previous;

        }

    }

}
