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
use CrazyPHP\Library\Database\Singleton\PostgresqlConnection;
use CrazyPHP\Library\Database\Singleton\MongodbConnection;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use CrazyPHP\Library\Database\Driver\Mangodb;
use CrazyPHP\Library\Database\Driver\Mariadb;
use CrazyPHP\Library\Database\Driver\Mysql;
use CrazyPHP\Library\Database\Database;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Exception\CrazyException;
use Tests\Library\Database\Fixtures\MongoBootstrap;
use CrazyPHP\Library\File\Docker\Bootstrap;
use CrazyPHP\Library\Cache\Cache;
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

    /**
     * Test Mongo Database And Collection Operations
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMongoCollectionOperations():void {

        # Use the client recorder only in this process
        $driver = $this->_mongoClient();

        # Create the configured cache collection
        $driver->createDatabase();

        # Send configured account commands to the recorder
        $driver->createUserFromConfig();

        # Select the recorded database
        $database = $driver->client->demo;

        # Verify the application account
        $this->assertSame("reader", $database->commands[0]["createUser"]);

        # Create a database-specific user through the public driver method
        $driver->createUser("editor", "fixture", "demo", [
            "roles"    =>  [
                "read"
            ]
        ]);

        # Keep the supplied role instead of applying the default
        $this->assertSame([
            "read"
        ], $database->commands[1]["roles"]);

        # Check the default role
        $this->assertSame([
            "readWrite"
        ], $database->commands[0]["roles"]);

        # Use the configured database by default
        $this->assertSame([
            "cache"
        ], $driver->getAllCollections());

        # Detect a missing collection
        $this->assertFalse($driver->hasCollection("Task", "demo"));

        # Check the default database
        $this->assertTrue($driver->hasCollection("cache"));

        # Accept the database instance directly
        $this->assertTrue($driver->hasCollection("cache", $database));

        # Ignore unnamed collections
        $this->assertFalse($driver->hasCollection());

        # Set the data for insertion
        $document = [
            "title"    =>  "Review"
        ];

        # Avoid implicit collection creation
        $this->assertNull($driver->insertToCollection("Task", $document, "demo"));

        # Explicitly create and insert through the adapter
        $driver->insertToCollection("Task", $document, "demo", true);

        # Keep the supplied record intact
        $this->assertSame($document, $database->Task->arguments["insertOne"][0]);

        # Accept the database instance directly
        $this->assertSame([
            "cache",
            "Task"
        ], $driver->getAllCollections($database));

        # Release the singleton
        MongodbConnection::disconnect();

        # Reject a user outside the configuration
        $this->expectException(CrazyException::class);

        # Check the lookup failure
        $driver->newClient("unknown");

    }

    /**
     * Test Mongo Model Writes
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMongoWrites():void {

        # Initialize the client recorder
        $driver = $this->_mongoClient();

        # Insert a task through the model
        $inserted = (new Mongo(collection: "Task"))->ingestData([
            "title"    =>  "New"
        ])->run();

        # Require the identifier returned by the client
        $id = "000000000000000000000017";

        # Preserve its string representation
        $this->assertSame($id, $inserted[0]["id"]);

        # Confirm one insert
        $this->assertSame(1, $inserted[0]["count"]);

        # Use the same connection across model instances
        $tasks = $driver->client->demo->Task;

        # Change only the title
        $updated = (new Mongo(collection: "Task"))->parseId($id)->ingestData([
            "title"    =>  "Updated"
        ])->run();

        # Require an acknowledged write
        $this->assertSame(200, $updated[0]["code"]);

        # Select the correct object
        $this->assertSame($id, (string) $tasks->arguments["updateOne"][0]["_id"]);

        # Use a partial update
        $this->assertSame("Updated", $tasks->arguments["updateOne"][1]['$set']["title"]);

        # Delete by identifier
        $deleted = (new Mongo(collection: "Task"))->parseId($id)->pushToTrash()->run();

        # Report success for one deleted document
        $this->assertSame(200, $deleted[0]["code"]);

        # Simulate a missing record
        $tasks->success = false;

        # Report a failed deletion
        $this->assertSame(500, $driver->deleteOneToCollection("Task", $id, "demo")["code"]);

        # Report an unacknowledged write
        $this->assertSame(500, $driver->updateOneToCollection("Task", [
            "title"    =>  "Retry"
        ], $id, "demo")["code"]);

    }

    /**
     * Test Mongo Lookup
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMongoLookup():void {

        # Initialize the client recorder
        $driver = $this->_mongoClient();

        # Prepare an empty collection
        $driver->client->demo->createCollection("Task");

        # Capture the operations
        $tasks = $driver->client->demo->Task;

        # Keep the empty result explicit
        $this->assertSame([], $driver->find("Task", "demo"));

        # Simulate a BSON document
        $document = (object) [
            "title"    =>  "Latest"
        ];

        # Return the record from the client
        $tasks->documents = [
            $document
        ];

        # Retrieve the record by identifier
        $id = "000000000000000000000017";

        # Preserve the returned document
        $this->assertSame([$document], (new Mongo(collection: "Task"))->parseId($id)->run());

        # Convert the identifier before querying
        $this->assertSame($id, (string) $tasks->arguments["findOne"][0]["_id"]);

        # Retrieve the newest record as a result list
        $this->assertSame([$document], $driver->findLastOne("Task", "demo"));

        # Sort by descending identifier
        $this->assertSame(-1, $tasks->arguments["findOne"][1]["sort"]["_id"]);

        # Return an empty list when no document matches
        $tasks->documents = [];

        # Keep the absent document out of the result list
        $this->assertSame([], $driver->findLastOne("Task", "demo"));

    }

    /**
     * Test Disconnected Database
     *
     * @param string $class Database driver
     * @param string $operation Provisioning action
     * @return void
     */
    #[TestWith([
        Mariadb::class,
        "createUser"
    ])]
    #[TestWith([
        Mysql::class,
        "createUser"
    ])]
    #[TestWith([
        Mangodb::class,
        "createUser"
    ])]
    #[TestWith([
        Mariadb::class,
        "createUserFromConfig"
    ])]
    #[TestWith([
        Mysql::class,
        "createUserFromConfig"
    ])]
    #[TestWith([
        Mangodb::class,
        "createUserFromConfig"
    ])]
    #[TestWith([
        Mariadb::class,
        "createDatabase"
    ])]
    #[TestWith([
        Mysql::class,
        "createDatabase"
    ])]
    public function testDisconnectedDatabase(string $class, string $operation):void {

        # Prepare a disconnected driver
        $driver = new $class();

        # Reject the operation before any write
        $this->expectException(CrazyException::class);

        # Describe the missing connection
        $this->expectExceptionMessage("newClient");

        # Attempt provisioning without opening a connection
        $driver->{$operation}();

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

    /**
     * Prepare Mongo Client
     *
     * @return Mangodb
     */
    private function _mongoClient():Mangodb {

        # Prepare result
        $result = null;

        # Load the optional driver doubles only for isolated client tests
        require __DIR__."/fixtures/Mongo.php";

        # Keep a single database configuration
        unlink($this->_root."/config/Database.json");

        # Provide local settings for the connection factory
        file_put_contents($this->_root."/config/Database.yml", <<<'YAML'
Database:
  collection:
    mongodb:
      host: 127.0.0.1
      port: 27017
      database: [demo]
      root:
        login: admin
        password: fixture
      users:
        - login: reader
          password: fixture
YAML);

        # Run the real connection factory against the recorder
        $result = (new Mangodb())->newClient();

        # Return result
        return $result;

    }

    /**
     * Database Options
     *
     * Keep database identifiers quoted and reject unsupported encoding clauses.
     *
     * @param string $class Driver class
     * @return void
     */
    #[TestWith([
        Mariadb::class
    ])]
    #[TestWith([
        Mysql::class
    ])]
    public function testDatabaseOptions(string $class):void {

        # Prepare a connection without any network side effects
        $driver = new $class();

        # Use a valid name with a hyphen
        $driver->config["database"] = [
            "test-project"
        ];

        # Capture the database statement
        $driver->client = $this->createMock(PDO::class);

        # Allow only the validated encoding to reach the database
        $driver->client
            ->expects($this->once())
            ->method("exec")
            ->with("CREATE DATABASE IF NOT EXISTS `test-project` CHARACTER SET utf8mb4")
            ->willReturn(0)
        ;

        # Apply the explicit encoding
        $driver->createDatabase("CHARACTER SET utf8mb4");

        # Reject unsupported clauses before execution
        $this->expectException(CrazyException::class);

        # Report invalid input
        $this->expectExceptionCode(400);

        # Supply an unsupported option
        $driver->createDatabase("unknown");

    }

    /**
     * Provisioning Failures
     *
     * Translate PDO failures and keep the operation identifiable.
     *
     * @param string $class Driver class
     * @return void
     */
    #[TestWith([
        Mariadb::class
    ])]
    #[TestWith([
        Mysql::class
    ])]
    public function testProvisioningFailures(string $class):void {

        # Set up a fixture that refuses database operations
        $driver = new $class();

        # Supply the default schema
        $driver->config["database"] = [
            "demo"
        ];

        # Use an isolated PDO double
        $driver->client = $this->createStub(PDO::class);

        # Bind the driver manager to the same client
        $driver->manager = new \Envms\FluentPDO\Query($driver->client);

        # Refuse schema changes
        $driver->client->method("exec")->willThrowException(new PDOException("not permitted"));

        # Refuse table metadata reads
        $driver->client->method("prepare")->willThrowException(new PDOException("not permitted"));

        # Verify each exception independently
        foreach([
            "createDatabase"    =>  "creating database",
            "getAllTables"      =>  "retrieving tables",
            "hasTable"          =>  "checking table existence",
            "createUser"        =>  "User parameter is empty"
        ] as $method => $message){

            # Exercise the public operation
            try{

                # Only the existence check needs a table name
                $method === "hasTable" ? $driver->hasTable("Task") : $driver->$method();

                # Require the driver to signal failure
                $this->fail("Expected a driver exception for ".$method);

            }catch(CrazyException $exception){

                # Preserve the operation in the error message
                $this->assertStringContainsString($message, $exception->getMessage());

            }

        }

    }

    /**
     * Grant Failure
     *
     * Stop provisioning immediately if the database refuses the grant.
     *
     * @param string $class Driver class
     * @return void
     */
    #[TestWith([
        Mariadb::class
    ])]
    #[TestWith([
        Mysql::class
    ])]
    public function testGrantFailure(string $class):void {

        # Use an isolated driver
        $driver = new $class();

        # Provide a mock connection
        $driver->client = $this->createMock(PDO::class);

        # Bind the query manager
        $driver->manager = new \Envms\FluentPDO\Query($driver->client);

        # Allow the initial statement
        $create = $this->createStub(PDOStatement::class);

        # Prepare a failed grant
        $grant = $this->createStub(PDOStatement::class);

        # Simulate the database response
        $grant->method("execute")->willThrowException(new PDOException("fixture refusal"));

        # Provide both statements in order
        $driver->client->expects($this->exactly(2))->method("prepare")->willReturn($create, $grant);

        # Skip the success-only flush
        $driver->client->expects($this->never())->method("exec");

        # Check the operation identified by the error
        $this->expectExceptionMessage("Error granting privileges: fixture refusal");

        # Request an isolated account
        $driver->createUser("reader", "example", "demo");

    }

    /**
     * Mongo Field Lists
     *
     * Project an array of fields without requiring a previous string selection.
     *
     * @return void
     */
    public function testMongoFieldLists():void {

        # Record the database request
        $driver = $this->createMock(Mangodb::class);

        # Return a document with an internal attribute
        $driver->expects($this->once())->method("find")->willReturn([

            (object) [

                "title"     =>  "Review",

                "status"    =>  "Open",

                "notes"     =>  "Internal"

            ]

        ]);

        # Configure a shared model query
        $rows = $this->_mongo($driver)

            ->setAttributesAsValues()

            ->createTable()

            ->createCollection()

            ->parseGroup(null, [

                "fields"    =>  [

                    "title",

                    "title"

                ]

            ])

            ->parseSql("", [

                "fields"    =>  "status"

            ])

            ->forceSummary(false)

            ->run()

        ;

        # Check the projected fields
        $this->assertSame([

            "title"     =>  "Review",

            "status"    =>  "Open"

        ], (array) $rows[0]);

    }

    /**
     * Missing Mongo Database
     *
     * Reject an empty list of databases before opening a client.
     *
     * @return void
     */
    public function testMissingMongoDatabase():void {

        # Clear configured database names
        file_put_contents($this->_root."/config/Database.json", '{"Database":{"collection":{"mongodb":{"database":[]}}}}');

        # Require a configuration error
        $this->expectException(CrazyException::class);

        # Explain the missing setting
        $this->expectExceptionMessage("No mongodb database defined");

        # Initialize the model
        new Mongo(collection: "Task");

    }

    /**
     * Mongo Cache Options
     *
     * Resolve the same MongoDB options for implicit and explicit drivers.
     *
     * @return void
     */
    public function testMongoCacheOptions():void {

        # Write the client settings
        file_put_contents($this->_root."/config/Database.json", '{"Database":{"collection":{"mongodb":{"host":"cache.test","port":27018,"users":[{"login":"reader","password":"fixture"}]}}}}');

        # Enable automatic selection
        Env::set([

            "cache_driver"    =>  "",

            "phpunit_test"    =>  false

        ]);

        # Inspect options without connecting
        $reader = (new ReflectionClass(Cache::class))->newInstanceWithoutConstructor();

        # Resolve the default driver
        $default = $reader->getConfiguration();

        # Choose the configured server
        $this->assertSame("Mongodb", $default["driver"]);

        # Use its hostname
        $this->assertSame("cache.test", $default["options"]["host"]);

        # Use its custom port
        $this->assertSame(27018, $default["options"]["port"]);

        # Use the configured account
        $this->assertSame("reader", $default["options"]["username"]);

        # Require consistent explicit options
        $this->assertSame($default, $reader->getConfiguration("Mongodb"));

    }

    /**
     * Mongo Provisioning
     *
     * Create the cache and reader account with the administrator client.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMongoProvisioning():void {

        # Prepare the driver doubles
        $driver = $this->_mongoClient();

        # Provision the database
        Mangodb::setup();

        # Select the administrator
        $driver->newClient("root");

        # Verify the application account
        $this->assertSame("reader", $driver->client->demo->commands[0]["createUser"]);

        # Check the cache
        $this->assertTrue($driver->hasCollection("cache"));

        # Reject an unnamed account
        $this->expectExceptionMessage("User parameter is empty");

        # Attempt an invalid command
        $driver->createUser();

    }

    /**
     * Mongo Bootstrap
     *
     * Provision a container twice and keep credentials out of failures.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMongoBootstrap():void {

        # Avoid replacing native classes
        if(extension_loaded("mongodb"))

            # Restrict this fixture to PHP without MongoDB
            $this->markTestSkipped("The recording manager requires PHP without ext-mongodb.");

        # Register the recording manager
        require __DIR__."/fixtures/MongoBootstrap.php";

        # Create the runtime directory
        mkdir($this->_root."/docker/config", 0700, true);

        # Write a managed service
        file_put_contents($this->_root."/config/Database.yml", <<<'YAML'
        Database:
          collection:
            mongodb:
              docker:
                service:
                  name: mongo
              database: [demo]
              root:
                password: fixture
              users:
                - login: editor
                  password: fixture
        YAML);

        # Check the two successful runs
        $this->expectOutputString(str_repeat("Database prepared: mongodb".PHP_EOL, 2));

        # Run the initial setup
        Bootstrap::run();

        # Check the initial operations
        $this->assertSame([

            "listCollections",

            "create",

            "usersInfo",

            "createUser"

        ], array_map("array_key_first", array_column(MongoBootstrap::$calls, 1)));

        # Verify the requested collection
        $this->assertSame("_crazyphp", MongoBootstrap::$calls[1][1]["create"]);

        # Verify the role scope
        $this->assertSame([

            "role"    =>  "readWrite",

            "db"      =>  "demo"

        ], MongoBootstrap::$calls[3][1]["roles"][0]);

        # Simulate existing resources
        MongoBootstrap::$ready = true;

        # Repeat preparation
        Bootstrap::run();

        # Allow only two lookup commands
        $this->assertCount(6, MongoBootstrap::$calls);

        # Simulate a connection failure
        MongoBootstrap::$fail = true;

        try{

            # Attempt provisioning
            Bootstrap::run();

            # Require an exception
            $this->fail("Expected a provisioning error.");

        }catch(\RuntimeException $exception){

            # Check the public diagnostic
            $this->assertStringContainsString("code 42", $exception->getMessage());

            # Hide the connection string
            $this->assertStringNotContainsString("fixture", $exception->getMessage());

        }

    }

    /**
     * Incomplete Mongo Cache
     *
     * Reject missing credentials before creating a cache client.
     *
     * @return void
     */
    public function testIncompleteMongoCache():void {

        # Allow explicit driver selection
        Env::set([

            "cache_driver"    =>  "",

            "phpunit_test"    =>  false

        ]);

        # Inspect only the client options
        $reader = (new ReflectionClass(Cache::class))->newInstanceWithoutConstructor();

        # Require an actionable message
        $this->expectExceptionMessage("Incomplete MongoDB cache configuration");

        # Resolve the incomplete fixture
        $reader->getConfiguration("Mongodb");

    }

    /**
     * Missing Postgresql User
     *
     * Reject an unknown named account before opening a database session.
     *
     * @return void
     */
    public function testMissingPostgresqlUser():void {

        # Declare a database without users
        file_put_contents($this->_root."/config/Database.json", '{"Database":{"collection":{"postgresql":{"database":["demo"],"users":[]}}}}');

        # Require a configuration error
        $this->expectExceptionMessage("Unknown PostgreSQL user");

        # Resolve the unknown account
        PostgresqlConnection::connect([

            "user"    =>  "unknown"

        ]);

    }

    /**
     * Test Database Setup
     *
     * Install supported engines without replacing unrelated application settings.
     *
     * @return void
     */
    public function testDatabaseSetup():void {

        # Use a project with an existing custom database
        $path = $this->_root."/config/Database.json";

        # Record the initial configuration
        $initial = '{"Database":{"collection":{"custom":{"database":["tenant"]}}}}';

        # Write the application configuration
        file_put_contents($path, $initial);

        # Initialize the database facade
        new Database();

        # Leave missing selections alone
        Database::setupConfig();

        # Ignore unsupported engines
        Database::setupConfig("unknown");

        # Preserve the configuration until an engine is selected
        $this->assertSame($initial, file_get_contents($path));

        # Install each supported engine in the temporary application
        foreach(Database::CONFIG as $engine => $defaults){

            # Apply the engine configuration
            Database::setupConfig($engine);

            # Check the value exposed to application code
            $this->assertSame($defaults, Config::getValue("Database.collection.".$engine));

        }

        # Read the saved configuration independently of the cache
        $stored = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        # Preserve the original tenant
        $this->assertSame("tenant", $stored["Database"]["collection"]["custom"]["database"][0]);

        # Ensure later setup calls retained previously installed engines
        foreach(Database::CONFIG as $engine => $defaults)

            # Check the persisted settings
            $this->assertSame($defaults, $stored["Database"]["collection"][$engine]);

    }

}
