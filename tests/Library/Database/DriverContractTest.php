<?php declare(strict_types=1);
/**
 * Database Driver Tests
 *
 * Verify the database boundary with local configuration and test doubles.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Database;

/**
 * Dependances
 */
use CrazyPHP\Library\Database\Driver\Mangodb;
use CrazyPHP\Library\Database\Driver\Mariadb;
use CrazyPHP\Library\Database\Driver\Mysql;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\Config;
use CrazyPHP\Driver\Model\Mongo;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;
use ReflectionClass;
use PDOStatement;
use PDOException;
use PDO;

/**
 * Driver Contract Test
 *
 * Test database configuration and model dispatch without granting real privileges.
 */
class DriverContractTest extends TestCase {

    /** @var string $_root Private configuration root */
    private string $_root;

    /** @var array|null $_previousConfig Configuration cached by the surrounding test run */
    private ?array $_previousConfig = null;

    /** Protected Methods
     ******************************************************
     */

    /**
     * Set Up
     *
     * Prepare the same model for all drivers.
     *
     * @return void
     */
    protected function setUp():void {

        # Preserve any existing application settings
        $this->_previousConfig = $GLOBALS[Config::PREFIX] ?? null;

        # Avoid reading a previously loaded model
        unset($GLOBALS[Config::PREFIX]);

        # Choose a private configuration root
        $this->_root = sys_get_temp_dir()."/crazy-driver-".bin2hex(random_bytes(6));

        # Create the application configuration
        mkdir($this->_root."/config", 0700, true);

        # Define a minimal model
        file_put_contents($this->_root."/config/Model.json", '{"Model":[{"name":"Task","attributes":[{"name":"id","type":"INT"},{"name":"title","type":"VARCHAR"}]}]}');

        # Provide configuration without opening network connections
        file_put_contents($this->_root."/config/Database.json", '{"Database":{"collection":{"mariadb":{"database":["demo"]},"mongodb":{"database":["demo"]}}}}');

        # Use private project files
        Env::set([
            "app_root"           =>  $this->_root,
            "crazyphp_root"      =>  dirname(__DIR__, 3),
            "config_location"    =>  "@app_root/config",
            "cache_driver"       =>  "Files"
        ]);

    }

    /**
     * Tear Down
     *
     * Remove the private configuration.
     *
     * @return void
     */
    protected function tearDown():void {

        # Reset the application aliases
        Env::reset();

        # Restore the surrounding configuration
        if($this->_previousConfig !== null)

            # Reinstate cached settings
            $GLOBALS[Config::PREFIX] = $this->_previousConfig;
        else

            # Clear the fixture configuration
            unset($GLOBALS[Config::PREFIX]);

        # Remove the disposable configuration
        File::removeWithin(dirname($this->_root), basename($this->_root));

    }

    /** Public Methods
     ******************************************************
     */

    /**
     * Test SQL Configuration
     *
     * Verify the generated DSN and aliases for joined records.
     *
     * @param class-string<Mariadb|Mysql> $class Driver class
     * @return void
     */
    #[TestWith([
        Mariadb::class
    ])]
    #[TestWith([
        Mysql::class
    ])]
    public function testSqlConfiguration(string $class):void {

        # Supply explicit options
        $settings = [
            "host"        =>  "localhost",
            "port"        =>  3307,
            "login"       =>  "fixture",
            "password"    =>  "example",
            "database"    =>  "demo"
        ];

        # Keep credentials separate from the DSN
        $this->assertSame([
            "mysql:host=localhost;port=3307;dbname=demo",
            "fixture",
            "example"
        ], $class::getConnectionArray($settings));

        # Use the driver's default port
        $settings["port"] = false;

        # Omit the user
        $settings["login"] = "";

        # Return a standalone DSN
        $this->assertSame([
            "mysql:host=localhost;dbname=demo"
        ], $class::getConnectionArray($settings));

        # Prefix columns in the model's declared order
        $this->assertSame("t.id AS Task_id, t.title AS Task_title", $class::setEntityAsPrefix("Task", "t"));

        # Avoid generating columns for a missing model
        $this->assertSame("", $class::setEntityAsPrefix("Unknown"));

        # Require a connection before creating the database
        $this->expectException(CrazyException::class);

        # Keep the driver disconnected
        (new $class())->createDatabase();

    }

    /**
     * Test Account Provisioning
     *
     * Check statement binding without changing a real database account.
     *
     * @param class-string<Mariadb|Mysql> $class Driver class
     * @return void
     */
    #[TestWith([
        Mariadb::class
    ])]
    #[TestWith([
        Mysql::class
    ])]
    public function testAccountProvisioning(string $class):void {

        # Configure a driver with a recording client
        $driver = new $class();

        # Prevent any network operation
        $driver->client = $this->createMock(PDO::class);

        # Mark the query manager ready
        $driver->manager = new \Envms\FluentPDO\Query($driver->client);

        # Prepare independent expectations for the user and grant
        $account = $this->createMock(PDOStatement::class);

        # Require separate login and password bindings
        $account->expects($this->exactly(2))->method("bindParam")->willReturn(true);

        # Require one account request
        $account->expects($this->once())->method("execute")->willReturn(true);

        # Capture the database grant
        $grant = $this->createMock(PDOStatement::class);

        # Verify the bound account name
        $grant->expects($this->once())->method("bindParam")->with(":user", "reader")->willReturn(true);

        # Require one grant
        $grant->expects($this->once())->method("execute")->willReturn(true);

        # Bind the grant to the selected database
        $driver->client->expects($this->exactly(2))->method("prepare")->willReturnMap([
            [
                "CREATE USER :user IDENTIFIED BY :password",
                $account
            ],
            [
                "GRANT ALL PRIVILEGES ON demo.* TO :user",
                $grant
            ]
        ]);

        # Apply the change once
        $driver->client->expects($this->once())->method("exec")->with("FLUSH PRIVILEGES")->willReturn(0);

        # Provision a single fixture account
        $this->assertSame($driver, $driver->createUser("reader", "example", "demo"));

    }

    /**
     * Test Failed Provisioning
     *
     * Preserve the database error when a configured user cannot be created.
     *
     * @param class-string<Mariadb|Mysql> $class Driver class
     * @return void
     */
    #[TestWith([
        Mariadb::class
    ])]
    #[TestWith([
        Mysql::class
    ])]
    public function testFailedProvisioning(string $class):void {

        # Prepare an isolated driver
        $driver = new $class();

        # Provide a disposable configuration entry
        $driver->config["users"] = [
            [
                "login"       =>  "reader",
                "password"    =>  "example"
            ]
        ];

        # Substitute a recording client
        $driver->client = $this->createMock(PDO::class);

        # Initialize the query manager without a server
        $driver->manager = new \Envms\FluentPDO\Query($driver->client);

        # Simulate a database refusal
        $statement = $this->createStub(PDOStatement::class);

        # Fail before any grant can be applied
        $statement->method("execute")->willThrowException(new PDOException("fixture refusal"));

        # Prepare only the first statement
        $driver->client->expects($this->once())->method("prepare")->willReturn($statement);

        # Leave privileges untouched
        $driver->client->expects($this->never())->method("exec");

        # Require a framework exception
        $this->expectException(CrazyException::class);

        # Retain useful context
        $this->expectExceptionMessage("fixture refusal");

        # Execute the configured provisioning path
        $driver->createUserFromConfig();

    }

    /**
     * Test Mongo Connection Options
     *
     * Include optional query parameters and omit absent credentials.
     *
     * @return void
     */
    public function testMongoConnectionOptions():void {

        # Configure a local fixture
        $settings = [
            "host"        =>  "localhost",
            "port"        =>  27018,
            "database"    =>  "demo",
            "login"       =>  "reader",
            "password"    =>  "example",
            "options"     =>  [
                "replicaSet"    =>  "local"
            ]
        ];

        # Confirm the complete connection string
        $this->assertSame("mongodb://reader:example@localhost:27018/demo?replicaSet=local", Mangodb::getConnectionString($settings));

        # Verify the minimal form
        $this->assertSame("mongodb://localhost", Mangodb::getConnectionString([
            "host"        =>  "localhost",
            "port"        =>  false,
            "database"    =>  "",
            "login"       =>  "",
            "password"    =>  ""
        ]));

        # Guard against setup without a client
        $this->expectException(CrazyException::class);

        # Do not open an actual connection
        (new Mangodb())->createUserFromConfig();

    }

    /**
     * Test Mongo Page Results
     *
     * Forward filters, limits and a sort order while projecting selected fields.
     *
     * @return void
     */
    public function testMongoPageResults():void {

        # Record the operation at the driver boundary
        $driver = $this->createMock(Mangodb::class);

        # Return two documents with an unselected field
        $driver->expects($this->once())
            ->method("find")
            ->with("Task", "demo", [
                "filters"    =>  [
                    "status"    =>  "active"
                ],
                "limit"      =>  2,
                "sort"       =>  [
                    "_id"    =>  -1
                ]
            ])
            ->willReturn([
                (object) [
                    "title"     =>  "Draft",
                    "status"    =>  "active"
                ],
                (object) [
                    "title"     =>  "Final",
                    "status"    =>  "active"
                ]
            ])
        ;

        # Apply model options before querying
        $result = $this->_mongo($driver)
            ->parseFilter([
                "status"    =>  "active"
            ], [
                "limit"               =>  2,
                "fields"              =>  "title",
                "pageStateProcess"    =>  true
            ])
            ->parseSort("DESC")
            ->run()
        ;

        # Include the correct record count
        $this->assertSame(2, $result["_metadata"]["records_total"]);

        # Return only the selected fields
        $this->assertSame([
            [
                "title"    =>  "Draft"
            ],
            [
                "title"    =>  "Final"
            ]
        ], array_map(fn($record) => (array) $record, $result["records"]));

    }

    /**
     * Test Mongo Record Selection
     *
     * Route a lookup, a count and a deletion through separate model instances.
     *
     * @return void
     */
    public function testMongoRecordSelection():void {

        # Record operations without opening a native connection
        $driver = $this->createMock(Mangodb::class);

        # Prepare a document identifier
        $id = "0123456789abcdef01234567";

        # Query only the selected document
        $driver->expects($this->once())
            ->method("findOne")
            ->with("Task", "demo", [
                "filters"    =>  [
                    "_id"    =>  $id
                ]
            ])
            ->willReturn([
                "title"    =>  "Draft"
            ])
        ;

        # Verify the returned document
        $this->assertSame("Draft", $this->_mongo($driver)->parseId($id)->run()["title"]);

        # Count records returned by the driver
        $driver->expects($this->once())->method("find")->willReturn([
            (object) [],
            (object) []
        ]);

        # Verify the count independently of page rendering
        $this->assertSame(2, $this->_mongo($driver)->parseSort("ASC")->count());

        # Remove the record by its original identifier
        $driver->expects($this->once())->method("deleteOneToCollection")->with("Task", $id, "demo")->willReturn(1);

        # Preserve the driver result
        $this->assertSame([
            1
        ], $this->_mongo($driver)->parseId($id)->pushToTrash()->run());

    }

    /** Private Methods
     ******************************************************
     */

    /**
     * Prepare Mongo Model
     *
     * Replace only the connection step while preserving model configuration.
     *
     * @param Mangodb $driver Recording driver
     * @return Mongo Configured model
     */
    private function _mongo(Mangodb $driver):Mongo {

        # Prepare result
        $result = null;

        # Access the constructor's configuration step independently of the connection
        $reflection = new ReflectionClass(Mongo::class);

        # Avoid opening a MongoDB connection
        $result = $reflection->newInstanceWithoutConstructor();

        # Resolve the fixture schema and database
        $reflection->getMethod("ingestParameters")->invoke($result, [
            "collection"    =>  "Task"
        ]);

        # Provide the recording driver
        $reflection->getProperty("mongodb")->setValue($result, $driver);

        # Return result
        return $result;

    }

}
