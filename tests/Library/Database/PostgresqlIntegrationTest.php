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
use CrazyPHP\Library\File\Docker\Bootstrap;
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

        # Explicitly reconnect using the default credentials
        PostgresqlConnection::connect();

        # Replace the cached session
        $this->assertNotSame($client, PostgresqlConnection::getInstance());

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
    /**
     * Provisioning
     *
     * Create an isolated database and role twice, then exercise the granted privileges.
     *
     * @return void
     */
    public function testProvisioning():void {

        # Use a unique database and role for this test only
        $name = "crazy_init_".bin2hex(random_bytes(8));

        # Leave the per-test transaction before running PostgreSQL database DDL
        $this->_client->rollBack();

        # Preserve the disposable service settings
        $settings = $GLOBALS[Config::PREFIX]["Database"]["Database"]["collection"]["postgresql"];

        # Use the integration account for administrative work
        $admin = $settings["users"][0];

        # Configure a fresh login for the new database
        $GLOBALS[Config::PREFIX]["Database"]["Database"]["collection"]["postgresql"] = [
            "root"        =>  $admin,
            "database"    =>  [
                $name
            ],
            "users"       =>  [
                [
                    "login"       =>  $name,
                    "password"    =>  bin2hex(random_bytes(16))
                ]
            ]
        ] + $settings;

        # Always remove the isolated resources
        try{

            # Create a database and an application account
            Postgresql::setup();

            # Reuse both on repeated initialization
            Postgresql::setup();

            # Reuse the same resources through the Docker bootstrap with the mapped test port
            $bootstrap = new \ReflectionMethod(Bootstrap::class, "_sql");

            # Supply the admin account first as required by the container configuration
            $service = $GLOBALS[Config::PREFIX]["Database"]["Database"]["collection"]["postgresql"];

            # Keep the application role alongside the admin
            array_unshift($service["users"], $admin);

            # Verify repeatable Docker preparation without touching application files
            $bootstrap->invoke(null, "postgresql", $service);

            # Connect as the new role
            $connection = PostgresqlConnection::getInstance();

            # Confirm the target database
            $this->assertSame($name, $connection->query("SELECT current_database()")->fetchColumn());

            # Confirm the user
            $this->assertSame($name, $connection->query("SELECT current_user")->fetchColumn());

            # Verify the schema grants
            $connection->exec("CREATE TABLE sample (id INT)");

            # Inspect the new table through the driver
            $this->assertTrue((new Postgresql())->hasTable("sample"));

        }finally{

            # Release the application connection
            unset($connection);

            # Clear the application pool
            PostgresqlConnection::disconnect();

            # Clear the admin connection to this database
            PostgresqlConnection::disconnect([
                "user"        =>  "root",
                "database"    =>  $name
            ]);

            # Restore the original server settings
            $GLOBALS[Config::PREFIX]["Database"]["Database"]["collection"]["postgresql"] = $settings;

            # Drop only the database created for this test
            $this->_client->exec("DROP DATABASE IF EXISTS ".$name);

            # Remove its generated login
            $this->_client->exec("DROP ROLE IF EXISTS ".$name);

        }

    }

    /**
     * Model Sql And Projection
     *
     * Check positional parameters, returning clauses and model metadata.
     *
     * @return void
     */
    public function testModelSqlAndProjection():void {

        # Load the model and create its table
        $team = new Model("Team");

        # Create a row through the SQL facade
        $created = $team->createWithSql(
            'INSERT INTO "Teams" ("name") VALUES (?) RETURNING "id", "name"',
            [
                "Studio"
            ]
        );

        # Verify the returned value
        $this->assertSame("Studio", $created[0]["name"]);

        # Update the same record with bound values
        $updated = $team->updateWithSql(
            'UPDATE "Teams" SET "name" = ? WHERE "id" = ? RETURNING "name"',
            [
                "Edited",
                $created[0]["id"]
            ]
        );

        # Check the updated record
        $this->assertSame("Edited", $updated[0]["name"]);

        # Read a projection without exposing unrelated columns
        $rows = $team->readWithFilters(options: [
            "summary"    =>  [
                "name"
            ]
        ]);

        # Match the returned projection
        $this->assertSame($updated, $rows);

        # Request detailed fields instead of a flat record
        $details = $team->readWithFilters(options: [
            "summary"    =>  false
        ]);

        # Verify the field values
        $this->assertContains("Edited", array_column($details[0], "value"));

        # Request nested values with the primary key retained
        $extended = $team->readWithFilters(options: [
            "extended"    =>  true
        ]);

        # Retain the entity and record identity
        $this->assertSame("Teams", $extended[0]["entity"]);

        # Group values under the table key
        $this->assertSame("Edited", $extended[0]["Teams"]["name"]);

        # Remove the row through the SQL facade
        $deleted = $team->deleteWithSql('DELETE FROM "Teams" RETURNING "name"');

        # Verify the removed record
        $this->assertSame($updated, $deleted);

        # Verify the field summary after deletion
        $this->assertSame("VARCHAR", $team->readAttributes()->readWithFilters()["name"]);

    }

    /**
     * Column Types And Single Row Changes
     *
     * Check structured values and the update and delete shortcuts.
     *
     * @return void
     */
    public function testColumnTypesAndSingleRowChanges():void {

        # Use the connection bound to the fixture schema
        $driver = new Postgresql();

        # Include the supported numeric, identifier and timestamp variants
        $attributes = [];

        # Prepare independent columns
        foreach([
            "SMALLINT",
            "FLOAT",
            "NUMERIC",
            "TEXT",
            "UUID",
            "DATETIME",
            "TIMESTAMPTZ"
        ] as $type){

            # Make the column type visible in its name
            $attributes[] = [
                "name"    =>  "col_".strtolower($type),
                "type"    =>  $type
            ];

        }

        # Create the metadata fixture
        $driver->createTable("Example", $attributes);

        # Add a new record
        $id = $driver->insertToTable("Example", [
            "col_text"    =>  "Draft"
        ]);

        # Update one row
        $this->assertSame(1, $driver->updateOneToTable("Example", [
            "col_text"    =>  "Ready"
        ], $id));

        # Read the changed row with a bound argument
        $rows = $driver->find("Example", "", [
            "query"         =>  'SELECT col_text FROM "Example" WHERE id = ?',
            "parameters"    =>  [
                $id
            ]
        ]);

        # Verify the updated record
        $this->assertSame("Ready", $rows[0]["col_text"]);

        # Delete exactly one record
        $this->assertSame(1, $driver->deleteOneToCollection("Example", $id));

        # Repeated deletion leaves the table unchanged
        $this->assertSame(0, $driver->deleteOneToCollection("Example", $id));

    }

}
