<?php declare(strict_types=1);
/**
 * SQL Filter Integration Tests
 *
 * Exercise real PDO queries in a disposable database explicitly supplied by the test runner.
 *
 * PHP version 8.5
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2026 Kévin Zarshenas
 */
namespace Tests\Library\Database;

/**
 * Dependances
 */
use CrazyPHP\Library\Database\Singleton\MariadbConnection;
use CrazyPHP\Library\Database\Singleton\MysqlConnection;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use CrazyPHP\Driver\Model\Mariadb as MariadbModel;
use PHPUnit\Framework\Attributes\DataProvider;
use CrazyPHP\Library\Database\Driver\Mariadb;
use CrazyPHP\Library\Database\Driver\Mysql;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Driver\Model\Sql as SqlModel;
use Envms\FluentPDO\Query as FluentQuery;
use CrazyPHP\Library\File\Docker\Bootstrap;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\Config;
use CrazyPHP\Library\Form\Query;
use CrazyPHP\Library\File\File;
use CrazyPHP\Model\Context;
use CrazyPHP\Core\Model;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;
use ReflectionClass;
use PDO;

/**
 * SQL Filter Integration Test
 *
 * Set CRAZY_SQL_TEST_DSN and optionally CRAZY_SQL_TEST_USER/PASSWORD to an isolated server.
 * Each test creates and removes its own randomly named database; no app configuration is loaded.
 */
class SqlFilterIntegrationTest extends TestCase {

    /** @var PDO $_client Isolated database connection */
    private PDO $_client;

    /** @var string $_database Unique fixture database */
    private string $_database = "";

    /** Public Methods | Preparation
     ******************************************************
     */

    /**
     * Prepare Disposable Records
     *
     * @return void
     */
    protected function setUp():void {

        # Require an explicit isolated test server
        if(!getenv("CRAZY_SQL_TEST_DSN")){

            # Avoid falling back to application credentials
            $this->markTestSkipped("Set CRAZY_SQL_TEST_DSN to a disposable MariaDB server.");

        }

        # Connect only to the explicitly supplied fixture server
        $this->_client = new PDO(
            getenv("CRAZY_SQL_TEST_DSN"),
            getenv("CRAZY_SQL_TEST_USER") ?: "root",
            getenv("CRAZY_SQL_TEST_PASSWORD") ?: "",
            [
                PDO::ATTR_ERRMODE    =>  PDO::ERRMODE_EXCEPTION
            ]
        );

        # Generate a database name unrelated to application databases
        $this->_database = "crazy_sql_".bin2hex(random_bytes(8));

        # Create the isolated fixture database
        $this->_client->exec("CREATE DATABASE `".$this->_database."` CHARACTER SET utf8mb4");

        # Select the fixture database
        $this->_client->exec("USE `".$this->_database."`");

        # Create scalar and relation fields
        $this->_client->exec("CREATE TABLE Fixture (id INT PRIMARY KEY, name TEXT, other TEXT, score INT, nullable TEXT, router_id INT)");

        # Create a related table matching the framework's built-in test model
        $this->_client->exec("CREATE TABLE Router (id INT PRIMARY KEY, fixture_id INT, name TEXT)");

        # Seed deterministic records
        $this->_client->exec("INSERT INTO Fixture VALUES (1, 'Alpha', 'Alpha', 10, NULL, 1), (2, 'Beta', 'Other', 20, 'x', 2), (3, 'Gamma', 'Gamma', 30, 'x', 2)");

        # Seed relation records
        $this->_client->exec("INSERT INTO Router VALUES (1, 1, 'linked'), (2, 2, 'other')");

        # Restrict model lookups to framework fixture declarations
        Env::set([
            "phpunit_test"       =>  true,
            "crazyphp_root"      =>  dirname(__DIR__, 3),
            "config_location"    =>  "@crazyphp_root/resources/Yml",
        ]);

    }

    /**
     * Remove Disposable Records
     *
     * @return void
     */
    protected function tearDown():void {

        # Remove only the database created by this test
        if($this->_database !== ""){

            # Drop the isolated fixture database
            $this->_client->exec("DROP DATABASE `".$this->_database."`");

            # Reset fixture environment overrides
            Env::reset();

        }

    }

    /** Public Methods | Tests
     ******************************************************
     */

    /**
     * Test Real Queries And Injection Payloads
     *
     * @param string $driverClass SQL database driver
     * @param bool $emulated PDO prepare mode
     * @param string $mode SQL quoting mode
     * @return void
     */
    #[DataProvider("drivers")]
    public function testRealQueries(string $driverClass, bool $emulated, string $mode):void {

        # Exercise native and emulated prepared statements
        $this->_client->setAttribute(PDO::ATTR_EMULATE_PREPARES, $emulated);

        # Exercise alternate SQL quoting rules
        $this->_client->exec("SET SESSION sql_mode = '".$mode."'");

        # Use the same connection that owns the selected SQL mode
        $driver = $this->_driver($driverClass);

        # Define supported query behavior
        $cases = [
            [
                [
                    "name"    =>  "Alpha"
                ],
                [
                    1
                ]
            ],
            [
                [
                    "score"    =>  ">=20"
                ],
                [
                    2,
                    3
                ]
            ],
            [
                [
                    "score"    =>  "<=20"
                ],
                [
                    1,
                    2
                ]
            ],
            [
                [
                    "score"    =>  "<20"
                ],
                [
                    1
                ]
            ],
            [
                [
                    "score"    =>  ">20"
                ],
                [
                    3
                ]
            ],
            [
                [
                    "score"    =>  "[10:20]"
                ],
                [
                    1,
                    2
                ]
            ],
            [
                [
                    "score"    =>  "![10:20]"
                ],
                [
                    3
                ]
            ],
            [
                [
                    "name"    =>  "[A:Bz]"
                ],
                [
                    1,
                    2
                ]
            ],
            [
                [
                    "name"    =>  "*Al"
                ],
                [
                    1
                ]
            ],
            [
                [
                    "name"    =>  "ma*"
                ],
                [
                    3
                ]
            ],
            [
                [
                    "name"    =>  "*et*"
                ],
                [
                    2
                ]
            ],
            [
                [
                    "name"    =>  "=other"
                ],
                [
                    1,
                    3
                ]
            ],
            [
                [
                    "name"    =>  "!=other"
                ],
                [
                    2
                ]
            ],
            [
                [
                    "id"    =>  [
                        1,
                        3
                    ]
                ],
                [
                    1,
                    3
                ]
            ],
            [
                [
                    "id"    =>  [
                        2
                    ]
                ],
                [
                    2
                ]
            ],
            [
                [
                    "id"    =>  []
                ],
                []
            ],
            [
                [
                    "score"    =>  0
                ],
                []
            ],
            [
                [
                    "score"    =>  "0"
                ],
                []
            ],
            [
                [
                    "score"    =>  false
                ],
                []
            ],
            [
                [
                    "name"    =>  ""
                ],
                []
            ],
            [
                [
                    "nullable"    =>  null
                ],
                [
                    1
                ]
            ],
            [
                [
                    "id"        =>  1,
                    "||name"    =>  "Beta"
                ],
                [
                    1,
                    2
                ]
            ],
            [
                [
                    "id"        =>  1,
                    "!!name"    =>  "Beta"
                ],
                [
                    1,
                    2
                ]
            ],
            [
                [
                    "<>id"    =>  "Router@name:linked"
                ],
                [
                    1
                ]
            ],
            [
                [
                    "@@id"    =>  "Router@name:linked"
                ],
                [
                    1
                ]
            ],
            [
                [
                    "><id"    =>  "Router@name:linked"
                ],
                [
                    2,
                    3
                ]
            ],
            [
                [
                    "<>router_id"    =>  "Router@name:linked"
                ],
                [
                    1
                ]
            ],
        ];

        # Check the supported filter contract on real rows
        foreach($cases as [$filters, $expected]){

            # Execute the production database driver
            $rows = $driver->find("Fixture", "", [
                "filters"    =>  $filters,
                "sort"       =>  "asc"
            ]);

            # Verify exact matching records
            $this->assertSame($expected, array_map("intval", array_column($rows, "id")), json_encode($filters));

        }

        # Verify filtered pagination and descending sorting
        $this->assertSame([
            2
        ], array_map("intval", array_column($driver->find("Fixture", "", [
            "filters"    =>  [
                "score"    =>  ">0"
            ],
            "sort"       =>  [
                "-id"
            ],
            "limit"      =>  1,
            "page"       =>  2,
        ]), "id")));

        # Verify the formerly separate unfiltered sorting path
        $this->assertSame([
            3,
            2,
            1
        ], array_map("intval", array_column($driver->find("Fixture", "", [
            "sort"    =>  "desc"
        ]), "id")));

        # Prepare payloads containing quotes, comments, multiple statements and binary characters
        $payloads = [
            "x\" OR 1=1 -- ",
            "x' OR 1=1 -- ",
            "x\\\" OR 1=1 #",
            "x'; DROP TABLE Fixture; -- ",
            "été 💡 ' \\\" ?",
            "x\0'\""
        ];

        # Treat every payload as a real stored value
        foreach($payloads as $index => $payload){

            # Prepare a fixture insert
            $insert = $this->_client->prepare("INSERT INTO Fixture VALUES (?, ?, 'fixture', 42, 'x', 1)");

            # Store the exact payload as data
            $insert->execute([
                100 + $index,
                $payload
            ]);

            # Check scalar equality, IN lists and textual ranges
            foreach([
                $payload,
                [
                    $payload
                ],
                "[".$payload.":".$payload."]"
            ] as $value){

                # Execute the actual prepared filter query
                $rows = $driver->find("Fixture", "", [
                    "filters"    =>  [
                        "name"    =>  $value
                    ]
                ]);

                # Match only the row containing the payload
                $this->assertSame([
                    100 + $index
                ], array_map("intval", array_column($rows, "id")));

            }

            # Verify LIKE payloads also remain bound data
            $this->assertSame([
                100 + $index
            ], array_map("intval", array_column($driver->find("Fixture", "", [
                "filters"    =>  [
                    "name"    =>  "*".str_replace("\\", "\\\\", $payload)."*"
                ],
            ]), "id")));

        }

        # Verify relation values cannot bypass the linked-field comparison
        $this->assertSame([], $driver->find("Fixture", "", [
            "filters"    =>  [
                "<>id"    =>  "Router@name:x' OR 1=1 -- "
            ]
        ]));

        # Ensure all seeded rows survived the multiple-statement payload
        $this->assertCount(9, $driver->find("Fixture"));

        # Reject relation constraint field injection
        $this->expectException(CrazyException::class);

        # Require an input error rather than a database execution failure
        $this->expectExceptionCode(400);

        # Exercise the additional relation field validation
        $driver->find("Fixture", "", [
            "filters"    =>  [
                "<>id"    =>  "Router@name) OR 1=1 -- :x"
            ]
        ]);

    }

    /**
     * Test Single Record Reads
     *
     * Verify matching, empty results and descending ID order on real rows.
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
    public function testSingleRecordReads(string $class):void {

        # Use the disposable database
        $driver = $this->_driver($class);

        # Select one matching ID
        $row = $driver->findOne("Fixture", $this->_database, [
            "filters"    =>  [
                "id"    =>  2
            ]
        ]);

        # Verify the actual stored value
        $this->assertSame("Beta", $row["name"] ?? null);

        # Use the default database and select the greatest qualifying ID
        $last = $driver->findLastOne("Fixture", "", [
            "filters"    =>  [
                "score"    =>  "<30"
            ]
        ]);

        # Keep the filter when applying descending order
        $this->assertSame(2, $last["id"]);

        # Read the newest row without a filter
        $this->assertSame(3, $driver->findLastOne("Fixture", $this->_database)["id"]);

        # Preserve the nullable return contract for absent records
        $this->assertNull($driver->findOne("Fixture", "", [
            "filters"    =>  [
                "id"    =>  999
            ]
        ]));

        # Reject malformed filters instead of returning an unrelated row
        $this->expectException(CrazyException::class);

        # Send an invalid filter representation
        $driver->findLastOne("Fixture", "", [
            "filters"    =>  "bad"
        ]);

    }

    /**
     * Test Audit History
     *
     * Capture every row transition exactly once even after repeated setup.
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
    public function testAuditHistory(string $class):void {

        # Save the shared connection map before binding the temporary database
        $instances = (new ReflectionClass(MariadbConnection::class))->getProperty("_instances");

        # Preserve existing connections
        $saved = $instances->getValue();

        # Use only the temporary connection during the test
        try{

            # Bind the driver to the same database used by the fixture
            $instances->setValue(null, [
                $this->_client
            ]);

            # Register a single trigger first
            $class::createAuditTable("Fixture", "name", "INSERT");

            # Add the remaining triggers while keeping the existing one
            $class::createAuditTable([
                "Fixture"
            ], [
                "name"
            ]);

            # Insert a row after the triggers are active
            $this->_client->exec("INSERT INTO Fixture (id, name) VALUES (9, 'Draft')");

            # Record an edit
            $this->_client->exec("UPDATE Fixture SET name = 'Approved' WHERE id = 9");

            # Remove that one row
            $this->_client->exec("DELETE FROM Fixture WHERE id = 9");

            # Read the JSON snapshots as text through the database
            $history = $this->_client
                ->query("SELECT operation_type, JSON_VALUE(old_data, '$.name'), JSON_VALUE(new_data, '$.name') FROM Audit_log ORDER BY id")
                ->fetchAll(PDO::FETCH_NUM)
            ;

            # Require exactly one correctly ordered record per operation
            $this->assertSame([
                [
                    "INSERT",
                    null,
                    "Draft"
                ],
                [
                    "UPDATE",
                    "Draft",
                    "Approved"
                ],
                [
                    "DELETE",
                    "Approved",
                    null
                ]
            ], $history);

        }finally{

            # Restore the connection map before dropping the temporary database
            $instances->setValue(null, $saved);

        }

    }

    /**
     * Test Failed Statements
     *
     * Report duplicate and stale schema errors while keeping the fixture intact.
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
    public function testFailedStatements(string $class):void {

        # Use the same transaction context as the fixture
        $driver = $this->_driver($class);

        # Keep implicit table creation disabled by default
        $this->assertNull($driver->insertToTable("Missing", [
            "id"    =>  1
        ]));

        # Verify the schema is unchanged
        $this->assertFalse($driver->hasTable("Missing"));

        # Exercise failures using a duplicate key and absent schema objects
        $operations = [
            "insert"    =>  fn() => $driver->insertToTable("Fixture", [
                "id"      =>  1,
                "name"    =>  "Duplicate"
            ]),
            "update"    =>  fn() => $driver->updateOneToTable("Fixture", [
                "missing_column"    =>  "Changed"
            ], 1),
            "delete"    =>  fn() => $driver->deleteOneToCollection("Missing", 1),
            "read"      =>  fn() => $driver->findOne("Missing", ""),
            "create"    =>  fn() => $driver->createTable("Fixture", [
                [
                    "name"    =>  "id",
                    "type"    =>  "INT"
                ]
            ], true)
        ];

        # Require meaningful errors for every operation
        foreach($operations as $name => $operation){

            # Capture only the driver's public exception
            try{

                # Execute the invalid statement
                $operation();

                # Require the database error
                $this->fail("Expected a failed ".$name." operation");

            }catch(CrazyException $exception){

                # Preserve the database failure as a server error
                $this->assertSame(500, $exception->getCode(), $name);

                # Include diagnostic information from the driver
                $this->assertStringContainsString("SQLSTATE", $exception->getMessage(), $name);

            }

        }

        # Check that all original data survived
        $this->assertSame([
            "Alpha",
            "Beta",
            "Gamma"
        ], array_column($driver->find("Fixture", "", [
            "sort"    =>  "asc"
        ]), "name"));

    }

    /**
     * Test Project Schema
     *
     * Verify generated defaults, composite uniqueness and cascading deletes
     * using records stored on the disposable MariaDB server.
     *
     * @param class-string<Mariadb|Mysql> $class Database driver to exercise
     * @return void
     */
    #[TestWith([
        Mariadb::class
    ])]
    #[TestWith([
        Mysql::class
    ])]
    public function testProjectSchema(string $class):void {

        # Connect the driver to this test's disposable schema
        $driver = $this->_driver($class);

        # Define the generated primary key shared by both tables
        $id = [
            "name"    =>  "id",
            "type"    =>  "INT"
        ];

        # Create the parent before registering the foreign key
        $driver->createTable("Team", [
            $id,
            [
                "name"        =>  "name",
                "type"        =>  "VARCHAR",
                "required"    =>  true,
                "unique"      =>  true
            ]
        ]);

        # Confirm discovery uses the same default database as creation
        $this->assertContains("Team", $driver->getAllTables());

        # Define a project name that must be unique within its team
        $driver->createTable("Project", [
            $id,
            [
                "name"         =>  "team_id",
                "type"         =>  "INT",
                "reference"    =>  "Team",
                "required"     =>  true,
                "unique"       =>  "team_project"
            ],
            [
                "name"        =>  "name",
                "type"        =>  "VARCHAR",
                "required"    =>  true,
                "unique"      =>  "team_project"
            ],
            [
                "name"       =>  "score",
                "type"       =>  "INT",
                "default"    =>  10,
                "key"        =>  true
            ],
            [
                "name"       =>  "budget",
                "type"       =>  "DECIMAL",
                "default"    =>  12.5
            ],
            [
                "name"       =>  "created",
                "type"       =>  "DATETIME",
                "default"    =>  "today()"
            ],
            [
                "name"    =>  "active",
                "type"    =>  "BOOLEAN"
            ],
            [
                "name"    =>  "attachment",
                "type"    =>  "FILE"
            ],
            [
                "name"    =>  "details",
                "type"    =>  "JSON"
            ]
        ]);

        # Verify the generated table is visible before inserting fixture rows
        $this->assertTrue($driver->hasTable("Project"));

        # Create two independent teams with generated identifiers
        $north = (int) $driver->insertToTable("Team", [
            "name"    =>  "North"
        ]);

        # Keep the second team as a control for the cascade
        $south = (int) $driver->insertToTable("Team", [
            "name"    =>  "South"
        ]);

        # Give both teams a project with the same name
        foreach([
            $north,
            $south
        ] as $team){

            # Leave optional columns to their database defaults
            $driver->insertToTable("Project", [
                "team_id"    =>  $team,
                "name"       =>  "Demo"
            ]);

        }

        # Attempt to reuse the same name within the first team
        try{

            # Check the database constraint independently of the write driver
            $duplicate = $this->_client->prepare("INSERT INTO Project (team_id, name) VALUES (?, 'Demo')");

            # Use a valid parent so only the unique constraint can reject this row
            $duplicate->execute([
                $north
            ]);

            # Fail if the composite index was omitted
            $this->fail("Duplicate project name accepted within one team.");

        }catch(\PDOException $exception){

            # Confirm MariaDB reported a duplicate key
            $this->assertSame(1062, $exception->errorInfo[1]);

        }

        # Update one project using its generated ID
        $project = $driver->find("Project", "", [
            "filters"    =>  [
                "team_id"    =>  $south
            ]
        ])[0];

        # Store a quoted name and JSON through the write driver
        $updated = $driver->updateOneToTable(
            "Project",
            [
                "name"       =>  "South's Demo",
                "details"    =>  '{"status":"approved"}'
            ],
            (int) $project["id"]
        );

        # Require exactly one changed record
        $this->assertSame(1, $updated);

        # Remove one parent to check the scope of the cascade
        $this->assertSame(1, $driver->deleteOneToCollection("Team", $north));

        # Read the surviving project through the framework
        $rows = $driver->find("Project");

        # Require exactly one surviving record
        $this->assertCount(1, $rows);

        # Check that the other team's project survived
        $this->assertSame($south, (int) $rows[0]["team_id"]);

        # Round-trip the apostrophe through the prepared update
        $this->assertSame("South's Demo", $rows[0]["name"]);

        # Check the numeric default
        $this->assertSame(10, (int) $rows[0]["score"]);

        # Preserve both fractional digits in the stored decimal
        $this->assertSame("12.50", $rows[0]["budget"]);

        # Require the database to supply the creation timestamp
        $this->assertNotEmpty($rows[0]["created"]);

        # Leave optional flags unset
        $this->assertNull($rows[0]["active"]);

        # Preserve missing file metadata
        $this->assertNull($rows[0]["attachment"]);

        # Read the stored JSON independently of database whitespace
        $this->assertSame("approved", json_decode($rows[0]["details"], true, flags: JSON_THROW_ON_ERROR)["status"]);

    }

    /**
     * Test Model Writes
     *
     * Read each change through a fresh model to verify persistence and partial updates.
     *
     * @param class-string<MariadbModel|SqlModel> $class Model driver to exercise
     * @return void
     */
    #[TestWith([
        MariadbModel::class
    ])]
    #[TestWith([
        SqlModel::class
    ])]
    public function testModelWrites(string $class):void {

        # Share the connection across independent model operations
        $database = $this->_driver(Mariadb::class);

        # Supply a writable model without changing the existing filter fixtures
        $arguments = [
            "table"     =>  "Task",
            "schema"    =>  [
                [
                    "name"    =>  "id",
                    "type"    =>  "INT"
                ],
                [
                    "name"        =>  "name",
                    "type"        =>  "VARCHAR",
                    "required"    =>  true
                ],
                [
                    "name"    =>  "score",
                    "type"    =>  "INT"
                ]
            ]
        ];

        # Create a task through the model's schema and write paths
        $created = $this->_model($class, $database, $arguments)
            ->createTable()
            ->ingestData([
                "name"     =>  "Draft",
                "score"    =>  12
            ])
            ->run()
        ;

        # Expect a generated ID from the insert
        $this->assertGreaterThan(0, (int) $created[0]);

        # Change only the name of the selected task
        $updated = $this->_model($class, $database, $arguments)
            ->parseId($created[0])
            ->ingestData([
                "name"    =>  "Approved"
            ])
            ->run()
        ;

        # Require one affected row
        $this->assertSame(1, $updated[0]);

        # Fetch the task from a fresh model
        $rows = $this->_model($class, $database, $arguments)
            ->parseId($created[0])
            ->run()
        ;

        # Verify the new name was persisted
        $this->assertSame("Approved", $rows[0]["name"]);

        # Preserve the omitted score
        $this->assertSame(12, (int) $rows[0]["score"]);

        # Remove the task through the model
        $deleted = $this->_model($class, $database, $arguments)
            ->parseId($created[0])
            ->pushToTrash()
            ->run()
        ;

        # Require one deleted row
        $this->assertSame(1, $deleted[0]);

        # Verify the deletion independently
        $this->assertSame(0, $this->_model($class, $database, $arguments)->count());

    }

    /**
     * Test Page State Records
     *
     * Preserve row identity and nested fields for detail and list responses.
     *
     * @param class-string<MariadbModel|SqlModel> $class Model driver to exercise
     * @return void
     */
    #[TestWith([
        MariadbModel::class
    ])]
    #[TestWith([
        SqlModel::class
    ])]
    public function testPageStateRecords(string $class):void {

        # Restrict both reads to the fixture database
        $database = $this->_driver(Mariadb::class);

        # Request nested model fields inside the page state envelope
        $options = [
            "sqlPrefix"           =>  true,
            "unflatten"           =>  true,
            "pageStateProcess"    =>  true
        ];

        # Load the detail view using an ID supplied as a string
        $detail = $this->_model($class, $database)
            ->parseId("2", $options)
            ->run()
        ;

        # Only one row should match the requested ID
        $this->assertSame(1, $detail["_metadata"]["records_total"]);

        # Keep the model identity accessible to page consumers
        $this->assertSame("Fixture", $detail["records"][0]["entity"]);

        # Preserve ordinary fields under the model name
        $this->assertSame("Beta", $detail["records"][0]["Fixture"]["name"]);

        # Load the same records as a list in descending score order
        $list = $this->_model($class, $database)
            ->parseSort("-score", $options)
            ->run()
        ;

        # The detail lookup must not constrain the new list
        $this->assertSame(3, $list["_metadata"]["records_total"]);

        # Preserve identifiers outside the nested field collection
        $this->assertSame([
            3,
            2,
            1
        ], array_map("intval", array_column($list["records"], "id")));

        # Check that the selected record has the same fields in both views
        $this->assertSame($detail["records"][0], $list["records"][1]);

    }

    /**
     * Test Pagination With An Offset
     *
     * Keep the total independent from the number of records on the last page.
     *
     * @return void
     */
    public function testPaginationWithOffset():void {

        # Prepare an unfiltered model on the isolated database
        $model = $this->_model(MariadbModel::class, $this->_driver(Mariadb::class));

        # Start on the second page after skipping the first record
        $page = $model
            ->parseSort("id", [
                "pageStateProcess"    =>  true,
                "limit"               =>  1,
                "page"                =>  2,
                "offset"              =>  1
            ])
            ->run()
        ;

        # Match the SQL offset with the position returned in metadata
        $this->assertSame(2, $page["_metadata"]["page_offset"]);

        # Keep the requested page number
        $this->assertSame(2, $page["_metadata"]["page"]);

        # Include the rows outside this page in the total
        $this->assertSame(3, $page["_metadata"]["records_total"]);

        # Require only the final record in the response
        $this->assertSame([
            "Gamma"
        ], array_column($page["records"], "name"));

    }

    /**
     * Test Model Query Parsing And Metadata
     *
     * @return void
     */
    public function testModelQueryParsing():void {

        # Restrict both model entrypoints to the disposable database
        $database = $this->_driver(Mariadb::class);

        # Exercise both existing SQL model entrypoints
        foreach([
            MariadbModel::class,
            SqlModel::class
        ] as $class){

            # Prepare a driver with its real defaults and an isolated database
            $model = $this->_model($class, $database);

            # Parse URL query-string filters using the production parser
            parse_str(http_build_query([
                "filter"     =>  [
                    "score"    =>  ">=20"
                ],
                "sorting"    =>  "-id",
                "options"    =>  [
                    "limit"    =>  1,
                    "page"     =>  2
                ]
            ]), $_GET);

            # Read the actual API query aliases
            [$filters, $sort, $group, $options] = Query::getForFilters();

            # Execute the production model parsing chain
            $rows = $model->parseFilter($filters, $options)->parseSort($sort, $options)->parseGroup($group, $options)->run();

            # Verify sorting and pagination survived model parsing
            $this->assertSame([
                2
            ], array_map("intval", array_column($rows, "id")));

            # Exercise batch-style query argument parsing
            [$filters, $sort] = Query::getForFiltersFromArray([
                "filters"    =>  [
                    "name"    =>  "x\" OR 1=1 -- "
                ],
                "sort"       =>  "asc"
            ]);

            # Create an unpaginated model for the injection probe
            $model = $this->_model($class, $database);

            # Verify the batch parsing path cannot broaden a filter
            $this->assertSame([], $model->parseFilter($filters)->parseSort($sort)->run());

            # Create a model for an attempted raw-query option override
            $model = $this->_model($class, $database);

            # Keep HTTP query options separate from the trusted parseSql API
            $this->assertSame([
                1
            ], array_map("intval", array_column($model->parseFilter(
                [
                    "id"    =>  1
                ],
                [
                    "query"       =>  "SELECT * FROM Fixture",
                    "rawQuery"    =>  "SELECT * FROM Fixture"
                ]
            )->run(), "id")));

            # Create an ID-read model
            $model = $this->_model($class, $database);

            # Verify internal read-by-ID no longer relies on a raw SQL fragment
            $this->assertSame([
                2
            ], array_map("intval", array_column($model->parseId(2)->run(), "id")));

        }

        # Create a paginated MariaDB model with metadata enabled
        $model = $this->_model(MariadbModel::class, $database);

        # Execute the metadata total query through the same bound filters
        $rows = $model->parseFilter([
            "score"    =>  ">=20"
        ], [
            "pageStateProcess"    =>  true,
            "limit"               =>  1
        ])->run();

        # Verify the total count respects the active filter
        $this->assertSame(2, $rows["_metadata"]["records_total"]);

        # Clear test request input
        $_GET = [];

    }

    /**
     * Test Model Rejection Of Malformed Input
     *
     * @return void
     */
    public function testModelRejectsMalformedInput():void {

        # Check rejected inputs against the same seeded records
        $database = $this->_driver(Mariadb::class);

        # Prepare fields, sort expressions and malformed relations
        $inputs = [
            [
                "filters"    =>  [
                    "id OR 1=1 -- "    =>  1
                ]
            ],
            [
                "filters"    =>  [
                    "name"    =>  "=other` OR 1=1 -- "
                ]
            ],
            [
                "filters"    =>  [
                    "name"    =>  [
                        "sql"           =>  "OR 1=1",
                        "parameters"    =>  []
                    ]
                ]
            ],
            [
                "filters"    =>  [
                    "<>id"    =>  "UnknownFixtureModel"
                ]
            ],
            [
                "filters"    =>  [
                    "<>id"    =>  "Router@name"
                ]
            ],
            [
                "filters"    =>  [
                    "<>id"    =>  "Router@name) OR 1=1 -- :x"
                ]
            ],
            [
                "sort"    =>  [
                    "id, (SELECT SLEEP(1))"
                ]
            ],
            [
                "sort"    =>  [
                    [
                        "id"
                    ]
                ]
            ],
            [
                "sort"    =>  [
                    1
                ]
            ],
            [
                "sort"    =>  [
                    ""
                ]
            ],
        ];

        # Check both model driver entrypoints
        foreach([
            MariadbModel::class,
            SqlModel::class
        ] as $class){

            # Run each malformed request independently
            foreach($inputs as $input){

                # Parse batch-style API arguments
                [$filters, $sort] = Query::getForFiltersFromArray($input);

                # Create a fresh model parser
                $model = $this->_model($class, $database);

                # Verify unsupported input is never silently dropped
                try {

                    # Exercise the production model-to-database path
                    $model->parseFilter($filters)->parseSort($sort)->run();

                    # Fail if an invalid constraint or sort was accepted
                    $this->fail("Malformed SQL filter or sort was accepted.");

                } catch (CrazyException $exception) {

                    # Require a client-input error
                    $this->assertSame(400, $exception->getCode());

                }

            }

        }

        # Verify the rejected requests did not modify fixture data
        $this->assertCount(3, $database->find("Fixture"));

    }

    /**
     * Provide Driver And SQL Modes
     *
     * @return array Driver matrix
     */
    public static function drivers():array {

        # Prepare result
        $result = [];

        # Exercise both database implementations
        foreach([
            Mariadb::class,
            Mysql::class
        ] as $driver){

            # Exercise PDO native and emulated prepares
            foreach([
                false,
                true
            ] as $emulated){

                # Exercise default and strict quoting modes
                foreach([
                    "",
                    "ANSI_QUOTES,NO_BACKSLASH_ESCAPES"
                ] as $mode){

                    # Add an independent matrix case
                    $result[] = [
                        $driver,
                        $emulated,
                        $mode
                    ];

                }

            }

        }

        # Return result
        return $result;

    }

    /** Private Methods
     ******************************************************
     */

    /**
     * Prepare Isolated SQL Driver
     *
     * Bypass the application configuration and use only this test's connection.
     *
     * @template T of Mariadb|Mysql
     * @param class-string<T> $class Database driver to exercise
     * @return T
     */
    private function _driver(string $class):Mariadb|Mysql {

        # Avoid loading application credentials in the constructor
        $result = (new ReflectionClass($class))->newInstanceWithoutConstructor();

        # Keep all queries on the fixture connection
        $result->client = $this->_client;

        # Bind writes to the same PDO connection used for reads
        $result->manager = new FluentQuery($this->_client);

        # Default unqualified operations to this test's database
        $result->config = [
            "database"    =>  [
                $this->_database
            ]
        ];

        # Return the isolated driver
        return $result;

    }

    /**
     * Prepare Isolated Model Driver
     *
     * @param string $class Production model driver class
     * @param Mariadb $database Isolated database driver
     * @param array $arguments Optional table and schema overrides
     * @return MariadbModel|SqlModel Model with real parsing and execution methods
     */
    private function _model(string $class, Mariadb $database, array $arguments = []):MariadbModel|SqlModel {

        # Prepare result without invoking application schema setup
        $result = (new ReflectionClass($class))->newInstanceWithoutConstructor();

        # Inject the isolated database driver
        $result->mariadb = $database;

        # Keep the read fixtures as the default for filter tests
        $options = array_replace(
            $class::ARGUMENTS,
            [
                "table"    =>  "Fixture"
            ],
            $arguments
        );

        # Supply the requested model configuration without loading application files
        (new ReflectionClass($class))->getProperty("arguments")->setValue($result, $options);

        # Return result
        return $result;

    }

    /**
     * Test Configured Model Lifecycle
     *
     * @param string $name Application model driver
     * @return void
     */
    #[TestWith([
        "Mariadb"
    ])]
    #[TestWith([
        "Sql"
    ])]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testConfiguredModelLifecycle(string $name):void {

        # Resolve the disposable server connection supplied by this suite
        $dsn = preg_replace('/^mysql:/', '', getenv("CRAZY_SQL_TEST_DSN"));

        # Extract the fixture host and port
        parse_str(str_replace(";", "&", $dsn), $server);

        # Keep cache files under a unique application path
        $root = sys_get_temp_dir()."/crazy-sql-model-".bin2hex(random_bytes(6));

        # Create private storage
        mkdir($root."/config", 0700, true);

        # Release all database handles and files even after a failed assertion
        try{

            # Keep connection settings out of the shared PHPUnit cache
            Env::remove("phpunit_test");

            # Use only the temporary application
            Env::set([
                "app_root"           =>  $root,
                "config_location"    =>  "@app_root/config",
                "cache_driver"       =>  "Files"
            ]);

            # Provide a modification time for the connection factory
            file_put_contents($root."/config/Database.yml", "Database: {}\n");

            # Supply the ephemeral server settings in memory
            $settings = [
                "host"        =>  $server["host"],
                "port"        =>  $server["port"] ?? 3306,
                "database"    =>  [
                    $this->_database
                ],
                "users"       =>  [
                    [
                        "login"       =>  getenv("CRAZY_SQL_TEST_USER") ?: "root",
                        "password"    =>  getenv("CRAZY_SQL_TEST_PASSWORD") ?: ""
                    ]
                ]
            ];

            # Exercise both PDO connection factories against the same schema
            $GLOBALS[Config::PREFIX]["Database"] = [
                "Database"    =>  [
                    "collection"    =>  [
                        "mysql"      =>  $settings,
                        "mariadb"    =>  $settings
                    ]
                ]
            ];

            # Register a minimal application model
            $GLOBALS[Config::PREFIX]["Model"] = [
                "Model"    =>  [
                    [
                        "name"          =>  "Task",
                        "driver"        =>  [
                            "name"         =>  $name,
                            "arguments"    =>  [
                                "table"    =>  "Task"
                            ]
                        ],
                        "attributes"    =>  [
                            [
                                "name"    =>  "id",
                                "type"    =>  "INT"
                            ],
                            [
                                "name"        =>  "name",
                                "type"        =>  "VARCHAR",
                                "required"    =>  true
                            ]
                        ]
                    ]
                ]
            ];

            # Use a case-insensitive route parameter
            Context::set([
                "entity"    =>  "task"
            ], "routes.current.parameters");

            # Verify model discovery
            $this->assertTrue(Model::exists("Task"));

            # Reject an undeclared model
            $this->assertFalse(Model::exists("Missing"));

            # Create an entity through its normal controller entry point
            $created = Model::checkEntityInContext()->create([
                "name"    =>  "Draft"
            ]);

            # Use its generated key
            $id = (int) $created[0];

            # Change the entity through a fresh model
            $this->assertSame(1, (new Model("Task"))->updateById($id, [
                "name"    =>  "Published"
            ])[0]);

            # Verify the committed row using the second connection factory
            $mysql = MysqlConnection::getInstance();

            # Validate the selected schema
            $this->assertSame($this->_database, $mysql->query("SELECT DATABASE()")->fetchColumn());

            # Read back the stored name
            $this->assertSame("Published", $mysql->query("SELECT name FROM Task")->fetchColumn());

            # Confirm per-user reuse
            $this->assertSame($mysql, MysqlConnection::getInstance());

            # Release the secondary connection
            MysqlConnection::disconnect();

            # Reconnect using cached settings
            $this->assertNotSame($mysql, MysqlConnection::getInstance());

            # Read through the application model
            $this->assertSame("Published", (new Model("Task"))->readById($id)[0]["name"]);

            # Resolve repeated references through the selected model
            $class = $name === "Sql" ? SqlModel::class : MariadbModel::class;

            # Use two references to the same entity and a missing record
            $references = (new $class(table: "Task"))->_loadReferenceProcess([
                [
                    "task_id"    =>  $id
                ],
                [
                    "task_id"    =>  $id
                ],
                [
                    "task_id"    =>  $id + 1
                ]
            ]);

            # Expand the first reference
            $this->assertSame("Published", $references[0]["Task_name"]);

            # Reuse the resolved reference
            $this->assertSame($references[0], $references[1]);

            # Keep unresolved keys
            $this->assertSame($id + 1, $references[2]["task_id"]);

            # Delete only the selected record
            $this->assertSame(1, (new Model("Task"))->deleteById($id)[0]);

            # Check that the deletion is visible through the original connection
            $this->assertSame(0, (int) $this->_client->query("SELECT COUNT(*) FROM Task")->fetchColumn());

            # Reject an unknown user before opening a connection
            $this->expectException(CrazyException::class);

            # Request an undeclared account
            MysqlConnection::getInstance([
                "user"    =>  "missing"
            ]);

        }finally{

            # Release MySQL
            MysqlConnection::disconnect();

            # Release MariaDB
            MariadbConnection::disconnect();

            # Remove the disposable configuration and cache
            File::removeWithin(dirname($root), basename($root));

        }

    }

    /**
     * Database Creation
     *
     * Reusing a configured database preserves existing fixture rows.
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
    public function testDatabaseCreation(string $class):void {

        # Select the driver bound to this test's server
        $driver = $this->_driver($class);

        # Reuse the database without disturbing existing rows
        $driver->createDatabase();

        # Check for the table in the configured database
        $this->assertTrue($driver->hasTable("Fixture"));

        # An empty table name never resolves
        $this->assertFalse($driver->hasTable(""));

        # Confirm both tables remain discoverable
        $this->assertEqualsCanonicalizing([
            "Fixture",
            "Router"
        ], $driver->getAllTables());

        # Check row preservation through the explicit query path
        $rows = $driver->find("Fixture", "", [
            "query"    =>  "SELECT name FROM Fixture WHERE id = 1"
        ]);

        # Verify the original data
        $this->assertSame("Alpha", $rows[0]["name"]);

    }

    /**
     * Sql Model Options
     *
     * Check raw reads and extended projections against isolated fixtures.
     *
     * @param string $class Driver class
     * @return void
     */
    #[TestWith([
        MariadbModel::class
    ])]
    #[TestWith([
        SqlModel::class
    ])]
    public function testSqlModelOptions(string $class):void {

        # Attach the model to the isolated server
        $driver = $this->_driver(Mariadb::class);

        # Execute a statement through the model
        $result = $this->_model($class, $driver)
            ->parseSql("SELECT name FROM Fixture WHERE id = 1")
            ->run()
        ;

        # Verify the raw result
        $this->assertSame("Alpha", $result[0]["name"]);

        # Skip application reference loading for this standalone record
        $this->_client->exec("UPDATE Fixture SET router_id = NULL WHERE id = 1");

        # Read an extended record
        $model = $this->_model($class, $driver);

        # Keep the query within the fixture
        $rows = $model
            ->parseId(1, [
                "extended"    =>  true
            ])
            ->run()
        ;

        # Verify record identity
        $this->assertSame(1, $rows[0]["id"]);

        # Retain the table identifier
        $this->assertSame("Fixture", $rows[0]["entity"]);

        # Prefix plain values for composition
        $this->assertSame([
            "Fixture_name"    =>  "Alpha"
        ], $model->unflattenProcess([
            "name"    =>  "Alpha"
        ]));

    }

    /**
     * Docker Account
     *
     * Initialize a temporary login through the Docker database preparation step.
     *
     * @return void
     */
    public function testDockerAccount():void {

        # Parse only the host and mapped port of the disposable server
        parse_str(str_replace(";", "&", substr(getenv("CRAZY_SQL_TEST_DSN"), 6)), $server);

        # Keep each test's database and login unique
        $login = $this->_database;

        # Generate a password for the lifetime of this test
        $password = bin2hex(random_bytes(16));

        # Use the mapped service endpoint instead of the container's internal port
        $service = [
            "host"        =>  $server["host"],
            "port"        =>  $server["port"] ?? 3306,
            "root"        =>  [
                "password"    =>  getenv("CRAZY_SQL_TEST_PASSWORD")
            ],
            "database"    =>  [
                $this->_database
            ],
            "users"       =>  [
                [
                    "login"       =>  $login,
                    "password"    =>  $password
                ]
            ]
        ];

        # Release the generated user even if connection verification fails
        try{

            # Use the same initialization step as the managed service
            $bootstrap = new \ReflectionMethod(Bootstrap::class, "_sql");

            # Apply the configuration
            $bootstrap->invoke(null, "mariadb", $service);

            # Repeat startup with the same account
            $bootstrap->invoke(null, "mariadb", $service);

            # Connect to the test schema with the new login
            $client = new PDO(
                getenv("CRAZY_SQL_TEST_DSN").";dbname=".$this->_database,
                $login,
                $password
            );

            # Verify access to the existing fixture
            $this->assertSame(3, (int) $client->query("SELECT COUNT(*) FROM Fixture")->fetchColumn());

        }finally{

            # End the application session
            unset($client);

            # Revoke the temporary account
            $this->_client->exec("DROP USER IF EXISTS ".$this->_client->quote($login)."@'%'");

        }

    }

    /**
     * Column Defaults
     *
     * Check stored defaults and the actual composite index on the server.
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
    public function testColumnDefaults(string $class):void {

        # Open the isolated database
        $driver = $this->_driver($class);

        # Create a table with grouped lookup keys
        $driver->createTable("Document", [
            ["name" => "id", "type" => "INT"],
            ["name" => "title", "type" => "VARCHAR", "maxlength" => 64, "default" => "L'équipe", "key" => "lookup"],
            ["name" => "visible", "type" => "BOOL", "required" => true, "default" => false, "key" => "lookup"],
            ["name" => "created", "type" => "DATETIME", "required" => true, "default" => "2026-01-03 12:00:00"],
            ["name" => "cost", "type" => "DECIMAL", "required" => true],
            ["name" => "attachment", "type" => "FILE", "required" => true, "default" => "sample.txt"],
            [
                "name"       =>  "caption",
                "type"       =>  "VARCHAR",
                "default"    =>  ""
            ],
            [
                "name"       =>  "priority",
                "type"       =>  "INT",
                "default"    =>  0
            ],
            [
                "name"       =>  "thumbnail",
                "type"       =>  "FILE",
                "default"    =>  ""
            ],
            [
                "name"       =>  "subtitle",
                "type"       =>  "VARCHAR",
                "default"    =>  null
            ],
            [
                "name"       =>  "position_hint",
                "type"       =>  "INT",
                "default"    =>  null
            ],
            [
                "name"       =>  "preview_path",
                "type"       =>  "FILE",
                "default"    =>  null
            ],
            ["name" => "settings", "type" => "JSON", "required" => true]
        ]);

        # Insert only mandatory fields
        $driver->insertToTable("Document", ["cost" => 12, "settings" => "{}"]);

        # Read server defaults
        $row = $this->_client->query("SELECT * FROM Document")->fetch(PDO::FETCH_ASSOC);

        # Preserve quoted labels
        $this->assertSame("L'équipe", $row["title"]);

        # Preserve false
        $this->assertSame(0, (int)$row["visible"]);

        # Preserve the timestamp
        $this->assertSame("2026-01-03 12:00:00", $row["created"]);

        # Use the configured file name
        $this->assertSame("sample.txt", $row["attachment"]);

        # Preserve empty text separately from SQL NULL
        $this->assertSame("", $row["caption"]);

        # Accept either PDO representation of integer zero
        $this->assertSame("0", (string)$row["priority"]);

        # Preserve an explicitly empty path
        $this->assertSame("", $row["thumbnail"]);

        # Nullable text, numeric and file columns retain SQL NULL
        $this->assertNull($row["subtitle"]);

        # Avoid converting an unset number to zero
        $this->assertNull($row["position_hint"]);

        # Avoid converting an unset file path to an empty string
        $this->assertNull($row["preview_path"]);

        # Read the composite index
        $keys = $this->_client->query("SHOW INDEX FROM Document WHERE Key_name = 'lookup'")->fetchAll(PDO::FETCH_ASSOC);

        # Check column order
        $this->assertSame(["title", "visible"], array_column($keys, "Column_name"));

    }

    /**
     * Model Date Values
     *
     * Resolve relative DATE and DATETIME values before insertion.
     *
     * @param string $class Driver class
     * @return void
     */
    #[TestWith([
        MariadbModel::class
    ])]
    #[TestWith([
        SqlModel::class
    ])]
    public function testModelDateValues(string $class):void {

        # Use the fixture connection
        $driver = $this->_driver(Mariadb::class);

        # Define date columns
        $options = [
            "table" => "Schedule",
            "schema" => [
                ["name" => "id", "type" => "INT"],
                ["name" => "start", "type" => "DATE"],
                ["name" => "created", "type" => "DATETIME"],
                ["name" => "end", "type" => "DATE"],
                ["name" => "fixed", "type" => "DATETIME"]
            ]
        ];

        # Create a new schedule
        $model = $this->_model($class, $driver, $options);

        # Prepare the table
        $model->createTable();

        # Record the date before the write
        $today = date("Y-m-d");

        # Insert the schedule
        $model->ingestData(["start" => "yesterday()", "created" => "today()", "end" => "tomorrow()", "fixed" => "2025-11-02 14:15:16"])->run();

        # Read the stored schedule
        $row = $this->_client->query("SELECT * FROM Schedule")->fetch(PDO::FETCH_ASSOC);

        # Allow a date boundary during the request
        $this->assertContains(substr($row["created"], 0, 10), [$today, date("Y-m-d")]);

        # Verify yesterday
        $this->assertSame(date("Y-m-d 00:00:00", strtotime("yesterday")), $row["start"]);

        # Verify tomorrow
        $this->assertSame(date("Y-m-d 00:00:00", strtotime("tomorrow")), $row["end"]);

        # Preserve literal values
        $this->assertSame("2025-11-02 14:15:16", $row["fixed"]);

    }

    /**
     * Model Field Lists
     *
     * Accept repeated field names on the first read and apply the configured schema.
     *
     * @param string $class Driver class
     * @return void
     */
    #[TestWith([
        MariadbModel::class
    ])]
    #[TestWith([
        SqlModel::class
    ])]
    public function testModelFieldLists(string $class):void {

        # Use the fixture database
        $driver = $this->_driver(Mariadb::class);

        # Define the public schema
        $options = ["sanity" => true, "schema" => [["name" => "name", "type" => "VARCHAR"]]];

        # Prepare an isolated read
        $model = $this->_model($class, $driver, $options);

        # Select a row with an explicit field list
        $rows = $model->parseId(1, ["fields" => ["name", "name"]])->run();

        # Read the sanitized row
        $this->assertSame([["name" => "Alpha"]], $rows);

        # Open another read
        $single = $this->_model($class, $driver, $options);

        # Use a single field name
        $this->assertSame($rows, $single->parseId(1, ["fields" => "name"])->run());

    }

    /**
     * Duplicate Row
     *
     * Update only allowed columns when the primary key already exists.
     *
     * @return void
     */
    public function testDuplicateRow():void {

        # Use MariaDB's duplicate handling
        $driver = $this->_driver(Mariadb::class);

        # Attempt to overwrite the label and score
        $driver->insertToTable("Fixture", [
            "id"       =>  1,
            "name"     =>  "Replacement",
            "score"    =>  77
        ], uniquesException: ["id", "name"]);

        # Inspect the row
        $row = $this->_client->query("SELECT name, score FROM Fixture WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

        # Preserve the excluded label
        $this->assertSame("Alpha", $row["name"]);

        # Apply the permitted edit
        $this->assertSame(77, (int)$row["score"]);

    }

}
