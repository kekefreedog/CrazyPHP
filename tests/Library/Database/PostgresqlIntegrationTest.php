<?php declare(strict_types=1);
/**
 * PostgreSQL Integration Tests
 *
 * Exercise PostgreSQL through the CrazyPHP model facade.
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
use CrazyPHP\Library\Database\Singleton\PostgresqlConnection;
use CrazyPHP\Library\Database\Driver\Postgresql;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\Config;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Core\Model;
use PDO;

/**
 * PostgreSQL Integration Tests
 *
 * Exercise PostgreSQL through the CrazyPHP model facade.
 */
class PostgresqlIntegrationTest extends TestCase {

    /** Private Parameters
     ******************************************************
     */

    /** @var ?array Original configuration cache */
    private ?array $_previous = null;

    /** @var ?PDO Test connection */
    private ?PDO $_client = null;

    /** Public Methods | Preparation
     ******************************************************
     */

    /**
     * Create An Isolated Transactional Schema
     *
     * @return void
     */
    protected function setUp():void {

        # Require a dedicated integration server
        if(!getenv("CRAZY_PG_TEST_HOST")){

            # Avoid contacting application databases
            $this->markTestSkipped("Set CRAZY_PG_TEST_HOST to a disposable PostgreSQL server.");

        }

        # Save the framework configuration
        $this->_previous = $GLOBALS[Config::PREFIX] ?? null;

        # Supply explicit test credentials
        $GLOBALS[Config::PREFIX]["Database"]["Database"]["collection"]["postgresql"] = [
            "host"        =>  getenv("CRAZY_PG_TEST_HOST"),
            "port"        =>  getenv("CRAZY_PG_TEST_PORT") ?: 5432,
            "database"    =>  [
                getenv("CRAZY_PG_TEST_DATABASE") ?: "postgres"
            ],
            "users"       =>  [
                [
                    "login"       =>  getenv("CRAZY_PG_TEST_USER") ?: "postgres",
                    "password"    =>  getenv("CRAZY_PG_TEST_PASSWORD") ?: ""
                ]
            ]
        ];

        # Declare related models through the normal facade configuration
        $GLOBALS[Config::PREFIX]["Model"]["Model"] = [
            [
                "name"          =>  "Team",
                "driver"        =>  [
                    "name"         =>  "Postgresql",
                    "arguments"    =>  [
                        "table"    =>  "Teams"
                    ]
                ],
                "attributes"    =>  [
                    [
                        "name"        =>  "name",
                        "type"        =>  "VARCHAR",
                        "required"    =>  true,
                        "unique"      =>  true
                    ]
                ]
            ],
            [
                "name"          =>  "Project",
                "driver"        =>  [
                    "name"         =>  "Postgresql",
                    "arguments"    =>  [
                        "table"    =>  "Project"
                    ]
                ],
                "attributes"    =>  [
                    [
                        "name"        =>  "id",
                        "type"        =>  "INT",
                        "required"    =>  true
                    ],
                    [
                        "name"        =>  "name",
                        "type"        =>  "VARCHAR",
                        "required"    =>  true,
                        "process"     =>  [
                            "trim"
                        ]
                    ],
                    [
                        "name"       =>  "active",
                        "type"       =>  "BOOL",
                        "default"    =>  true
                    ],
                    [
                        "name"    =>  "details",
                        "type"    =>  "JSONB"
                    ],
                    [
                        "name"    =>  "score",
                        "type"    =>  "INT",
                        "key"     =>  true
                    ],
                    [
                        "name"         =>  "team_id",
                        "type"         =>  "INT",
                        "reference"    =>  "Team"
                    ]
                ]
            ]
        ];

        # Open the shared connection
        $this->_client = PostgresqlConnection::getInstance();

        # Allocate an isolated schema name
        $schema = "crazy_pg_".bin2hex(random_bytes(8));

        # Keep all test DDL inside a transaction
        $this->_client->beginTransaction();

        # Create a private schema
        $this->_client->exec("CREATE SCHEMA ".$schema);

        # Restrict queries to the fixture schema
        $this->_client->exec("SET LOCAL search_path TO ".$schema);

    }

    /**
     * Roll Back All Test Objects And Restore Configuration
     *
     * @return void
     */
    protected function tearDown():void {

        # Roll back only active transactions
        if($this->_client?->inTransaction()){

            # Remove fixture tables and schema
            $this->_client->rollBack();

        }

        # Restore the application cache even if setup failed
        if(getenv("CRAZY_PG_TEST_HOST")){

            # Release the test connection
            if($this->_client){

                # Discard the isolated client
                PostgresqlConnection::disconnect();

            }

            # Restore the original configuration
            if($this->_previous === null){

                # Remove the temporary cache
                unset($GLOBALS[Config::PREFIX]);

            }else{

                # Restore cached documents
                $GLOBALS[Config::PREFIX] = $this->_previous;

            }

        }

    }

    /** Public Methods | Tests
     ******************************************************
     */

    /**
     * Test Explicit Connection Release
     *
     * @return void
     */
    public function testDisconnect():void {

        # Release the singleton while the fixture keeps its transaction reference
        PostgresqlConnection::disconnect();

        # Open a fresh session
        $client = PostgresqlConnection::getInstance();

        # Verify the original transaction was not reused
        $this->assertNotSame($this->_client, $client);

        # Verify the replacement session is cached
        $this->assertSame($client, PostgresqlConnection::getInstance());

    }

    /**
     * Test Database Defaults
     *
     * Exercise a generated identity and date defaults in the session time zone.
     *
     * @return void
     */
    public function testDatabaseDefaults():void {

        # Use the connection bound to the fixture transaction
        $driver = new Postgresql();

        # Create a schedule without requiring any caller-supplied values
        $driver->createTable("Schedule", [
            [
                "name"    =>  "id",
                "type"    =>  "BIGINT"
            ],
            [
                "name"       =>  "label",
                "type"       =>  "VARCHAR",
                "default"    =>  "Team's schedule"
            ],
            [
                "name"       =>  "start_date",
                "type"       =>  "DATE",
                "default"    =>  "yesterday()"
            ],
            [
                "name"       =>  "created_on",
                "type"       =>  "DATE",
                "default"    =>  "today()"
            ],
            [
                "name"       =>  "end_date",
                "type"       =>  "DATE",
                "default"    =>  "tomorrow()"
            ]
        ]);

        # Ask PostgreSQL to fill every column
        $id = $driver->insertToTable("Schedule", []);

        # Read the stored row from the isolated table
        $row = $driver->findOne("Schedule");

        # Match the generated key returned by the insert
        $this->assertSame($id, $row["id"]);

        # Preserve the apostrophe in the literal default
        $this->assertSame("Team's schedule", $row["label"]);

        # Use PostgreSQL's transaction date to avoid differences with the PHP clock
        $dates = $this->_client->query("SELECT CURRENT_DATE - 1, CURRENT_DATE, CURRENT_DATE + 1")
            ->fetch(PDO::FETCH_NUM)
        ;

        # Compare the complete date range with the server calendar
        $this->assertSame($dates, [
            $row["start_date"],
            $row["created_on"],
            $row["end_date"]
        ]);

    }

    /**
     * Test Duplicate Key Errors
     *
     * @return void
     */
    public function testUniqueConstraint():void {

        # Initialize the uniquely named teams
        $teams = new Model("Team");

        # Insert a valid record
        $teams->create([
            "name"    =>  "Example"
        ]);

        # Require a framework conflict response
        $this->expectException(CrazyException::class);

        # Verify the status for constraint violations
        $this->expectExceptionCode(409);

        # Attempt to duplicate the unique name
        $teams->create([
            "name"    =>  "Example"
        ]);

    }

    /**
     * Test Connection Reuse And Model Writes
     *
     * @return void
     */
    public function testModelLifecycle():void {

        # Verify the active connection
        $this->assertTrue(Postgresql::test());

        # Reuse the transaction for the same account
        $this->assertSame($this->_client, PostgresqlConnection::getInstance());

        # Prepare the referenced table
        $team = new Model("Team");

        # Create a related record
        $teamId = $team->create([
            "name"    =>  "Studio"
        ])[0];

        # Initialize the model under test
        $project = new Model("Project");

        # Verify model table discovery
        $this->assertSame([
            "Project",
            "Teams"
        ], (new Postgresql())->getAllTables());

        # Exercise JSON values, false and zero
        $record = [
            "name"       =>  "  Alpha  ",
            "active"     =>  false,
            "score"      =>  0,
            "details"    =>  [
                "text"    =>  "One's project",
                "tags"    =>  [
                    "a",
                    "b"
                ]
            ],
            "team_id"    =>  $teamId
        ];

        # Insert a record and retrieve its generated ID
        $id = $project->create($record)[0];

        # Expect schema processing on writes
        $record["name"] = "Alpha";

        # Verify the decoded record and generated identity
        $this->assertEquals($record + [
            "id"    =>  $id
        ], $project->readById($id)[0]);

        # Update one field without replacing the other values
        $this->assertSame(1, $project->updateById($id, [
            "details"    =>  null
        ])[0]);

        # Verify explicit null assignment
        $this->assertNull($project->readById($id)[0]["details"]);

        # Query through a correlated relation
        $rows = $project->readWithFilters(
            [
                "<>team_id"    =>  "Team@name:Studio"
            ],
            null,
            null,
            [
                "loadReference"    =>  true
            ]
        );

        # Verify reference expansion
        $this->assertSame("Studio", $rows[0]["Team_name"]);

        # Verify filtered updates
        $this->assertSame(
            1,
            $project->updateWithFilters(
                [
                    "active"    =>  true
                ],
                [
                    "active"    =>  false
                ]
            )[0]
        );

        # Verify the updated record
        $this->assertTrue($project->readById($id)[0]["active"]);

        # Remove the record by ID
        $this->assertSame(1, $project->deleteById($id)[0]);

        # Verify the reusable model has no stale filters
        $this->assertSame(0, $project->countWithFilters());

    }

    /**
     * Test Predicates Pagination Grouping And Statement Isolation
     *
     * @return void
     */
    public function testQueries():void {

        # Initialize the referenced table
        new Model("Team");

        # Initialize the fixture model
        $model = new Model("Project");

        # Seed deterministic records
        foreach([
            "Alpha",
            "Beta",
            "Gamma"
        ] as $index => $name){

            # Insert the current record
            $model->create([
                "name"     =>  $name,
                "score"    =>  $index
            ]);

        }

        # Read the first row through the standalone database driver
        $driver = new Postgresql();

        # Verify default primary key ordering
        $this->assertSame("Alpha", $driver->findOne("Project")["name"]);

        # Verify reverse primary key ordering
        $this->assertSame("Gamma", $driver->findLastOne("Project")["name"]);

        # Request the second filtered page
        $page = $model->readWithFilters(
            [
                "score"     =>  ">=1",
                "active"    =>  true
            ],
            "-score",
            null,
            [
                "fields"              =>  [
                    "name"
                ],
                "limit"               =>  1,
                "page"                =>  2,
                "pageStateProcess"    =>  true,
                "query"               =>  "SELECT 42",
                "delete"              =>  true
            ]
        );

        # Verify projection and ordering
        $this->assertSame([
            [
                "name"    =>  "Beta"
            ]
        ], $page["records"]);

        # Verify totals before pagination
        $this->assertSame(2, $page["_metadata"]["records_total"]);

        # Verify the absolute page offset
        $this->assertSame(1, $page["_metadata"]["page_offset"]);

        # Check grouped reads with the standard API sort
        $groups = $model->readWithFilters(null, "asc", [
            "active"
        ]);

        # Require one group containing all three rows
        $this->assertSame(3, $groups[0]["count"]);

        # Verify bound raw SQL parameters
        $rows = $model->readWithSql(
            "SELECT name FROM \"Project\" WHERE score = ?",
            [
                "parameters"    =>  [
                    2
                ]
            ]
        );

        # Read the expected record
        $this->assertSame("Gamma", $rows[0]["name"]);

        # Reject unbounded writes
        try{

            # Attempt an empty filtered deletion
            $model->deleteWithFilters([]);

            # Require the operation to fail
            $this->fail("An empty predicate must not delete all rows.");

        }catch(CrazyException $exception){

            # Verify caller error classification
            $this->assertSame(400, $exception->getCode());

        }

        # Confirm state cleanup after a failed write
        $this->assertSame(3, $model->countWithFilters());

        # Delete only the matching range
        $this->assertSame(2, $model->deleteWithFilters([
            "score"    =>  "[1:2]"
        ])[0]);

        # Verify a wildcard and count the remaining rows
        $this->assertSame(1, $model->countWithFilters([
            "name"    =>  "*Al"
        ]));

    }
}
