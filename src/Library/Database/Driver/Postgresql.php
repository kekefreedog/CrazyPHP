<?php declare(strict_types=1);
/**
 * PostgreSQL Database Driver
 *
 * Manage PostgreSQL model tables and execute parameterized queries.
 *
 * PHP version 8.5
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2026 Kévin Zarshenas
 */
namespace CrazyPHP\Library\Database\Driver;

/**
 * Dependances
 */
use CrazyPHP\Library\Database\Singleton\PostgresqlConnection;
use CrazyPHP\Library\Database\Operation\PostgresqlOperation;
use CrazyPHP\Library\Database\Operation\PostgresqlFilter;
use CrazyPHP\Interface\CrazyDatabaseDriver;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\Config;
use SensitiveParameter;
use PDOStatement;
use PDOException;
use PDO;

/**
 * PostgreSQL Database Driver
 *
 * Manage PostgreSQL model tables and execute parameterized queries.
 */
class Postgresql implements CrazyDatabaseDriver {

    /** Public Parameters
     ******************************************************
     */

    /** @var array Resolved database configuration */
    public array $config;

    /** @var ?PDO Current application connection */
    public ?PDO $client = null;

    /** @var string Database configuration key */
    public const CONFIG_KEY = "Database.collection.postgresql";

    /** Private Parameters
     ******************************************************
     */

    /** @var string|int Selected account */
    private string|int $_user = 0;

    /** Public Methods
     ******************************************************
     */

    /**
     * Load PostgreSQL Settings Without Opening A Connection
     *
     * Leave provisioning to the explicit setup entry point.
     */
    public function __construct(){

        # Resolve the current application configuration
        $config = Config::getValue(self::CONFIG_KEY);

        # Keep disabled configurations separate from active clients
        $this->config = is_array($config) ? $config : [];

    }

    /**
     * Select An Application Connection
     *
     * @param string|int $user Account index or login
     * @param string $database Optional database name
     * @return self
     */
    public function newClient(string|int $user = "", string $database = ""):self {

        # Prepare result
        $result = $this;

        # Resolve the requested connection before changing the current selection
        $this->client = PostgresqlConnection::getInstance([
            "user"        =>  $user,
            "database"    =>  $database ?: null
        ]);

        # Remember the user for explicit database overrides
        $this->_user = $user;

        # Return result
        return $result;

    }

    /**
     * Create Missing Configured Databases
     *
     * @return void
     */
    public function createDatabase():void {

        # Connect to the maintenance database outside a transaction
        $admin = self::_admin();

        # Prepare the catalog lookup
        $check = $admin->prepare("SELECT 1 FROM pg_database WHERE datname = ?");

        # Preserve existing databases
        foreach($this->config["database"] as $name){

            # Check the requested database
            $check->execute([
                $name
            ]);

            # Create missing databases only
            if(!$check->fetchColumn()){

                # Quote the database name independently of model identifiers
                $admin->exec("CREATE DATABASE ".self::_adminName($name));

            }

        }

    }

    /**
     * Create A Login And Grant Schema Access
     *
     * @param string $user Role name
     * @param string $password Password for new accounts
     * @param string|array $databases Target databases
     * @param string|array $options Reserved driver options
     * @return self
     */
    public function createUser(
        string $user = "",
        #[SensitiveParameter] string $password = "",
        string|array $databases = [],
        string|array $options = []
    ):self {

        # Prepare result
        $result = $this;

        # Validate the role identifier
        $role = self::_adminName($user);

        # Use the configured administrator
        $admin = self::_admin();

        # Look up the role by its literal name
        $check = $admin->prepare("SELECT 1 FROM pg_roles WHERE rolname = ?");

        # Bind the role name
        $check->execute([
            $user
        ]);

        # Preserve existing passwords
        if(!$check->fetchColumn()){

            # Require a password for new logins
            if($password === "" || str_contains($password, "\0")){

                # Reject invalid credentials
                throw new CrazyException("Invalid PostgreSQL password.", 400);

            }

            # Keep password-bearing utility statements out of exception traces
            try{

                # Quote the password for the utility statement
                $admin->exec("CREATE ROLE ".$role." LOGIN PASSWORD ".$admin->quote($password));

            }catch(PDOException $exception){

                # Report only the SQL state
                throw new CrazyException("PostgreSQL role creation failed (".$exception->getCode().").", 500);

            }

        }

        # Scope grants to the requested databases
        foreach((array)$databases as $database){

            # Allow the account to connect
            $admin->exec("GRANT CONNECT ON DATABASE ".self::_adminName($database)." TO ".$role);

            # Grant schema privileges inside the target database
            self::_admin($database)->exec("GRANT USAGE, CREATE ON SCHEMA public TO ".$role);

        }

        # Return result
        return $result;

    }

    /**
     * Provision Configured Accounts
     *
     * @return self
     */
    public function createUserFromConfig():self {

        # Prepare result
        $result = $this;

        # Apply the configured account list
        foreach($this->config["users"] as $account){

            # Create the login and grant access to its databases
            $this->createUser(
                $account["login"],
                $account["password"] ?? "",
                $account["database"] ?? $this->config["database"]
            );

        }

        # Return result
        return $result;

    }

    /**
     * List Tables In The Current Schema
     *
     * @param string $database Optional database name
     * @return array
     */
    public function getAllTables(string $database = ""):array {

        # Read visible base tables in stable order
        $result = $this->_connection($database)
            ->query("SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = 'BASE TABLE' ORDER BY table_name")
            ->fetchAll(PDO::FETCH_COLUMN)
        ;

        # Return result
        return $result;

    }

    /**
     * Check For A Model Table
     *
     * @param string $table Table name
     * @param string $database Optional database name
     * @return bool
     */
    public function hasTable(string $table, string $database = ""):bool {

        # Prepare result
        $result = false;

        # Query the active schema using the exact case of the model name
        $statement = $this->_connection($database)->prepare(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = ?"
        );

        # Bind the requested table
        $statement->execute([
            $table
        ]);

        # Read the existence flag
        $result = (bool)$statement->fetchColumn();

        # Return result
        return $result;

    }

    /**
     * Create A Model Table Without Replacing Existing Data
     *
     * @param string $tableName Table name
     * @param array $attributes Model attributes
     * @param string $database Optional database name
     * @return void
     */
    public function createTable(string $tableName, array $attributes, string $database = ""):void {

        # Validate the model table
        $table = PostgresqlOperation::identifier($tableName);

        # Resolve the target database
        $pdo = $this->_connection($database);

        # Prepare the default primary key
        $columns = [
            "id"    =>  '"id" INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY'
        ];

        # Collect named unique groups
        $unique = [];

        # Collect secondary indexes
        $indexes = [];

        # Compile each model attribute
        foreach($attributes as $attribute){

            # Select the column name
            $name = $attribute["name"];

            # Quote the column before composing SQL
            $column = PostgresqlOperation::identifier($name);

            # Resolve the declared SQL type
            $type = self::_type($attribute);

            # Preserve the model's explicit primary key type
            if($name === "id"){

                # Generate numeric IDs while allowing caller-supplied UUIDs and strings
                $identity = in_array($type, [
                    "INTEGER",
                    "BIGINT",
                    "SMALLINT"
                ], true) ? " GENERATED BY DEFAULT AS IDENTITY" : "";

                # Define a single primary key
                $columns[$name] = $column." ".$type.$identity." PRIMARY KEY";

                # Skip ordinary column constraints
                continue;

            }

            # Apply required fields
            $columns[$name] = $column." ".$type.(!empty($attribute["required"]) ? " NOT NULL" : "");

            # Apply literal defaults and framework date defaults
            if(isset($attribute["default"])){

                # Resolve the configured default
                $value = $attribute["default"];

                # Preserve native date expressions without accepting arbitrary SQL
                $default = match($value){
                    "today()" => "CURRENT_TIMESTAMP",
                    "yesterday()" => "(CURRENT_TIMESTAMP - INTERVAL '1 day')",
                    "tomorrow()" => "(CURRENT_TIMESTAMP + INTERVAL '1 day')",
                    default => $pdo->quote((string)self::_literal($value))
                };

                # Attach the default
                $columns[$name] .= " DEFAULT ".$default;

            }

            # Link related records using the framework's cascade policy
            if(!empty($attribute["reference"])){

                # Quote the target table
                $target = PostgresqlOperation::relatedTable($attribute["reference"]);

                # Add a foreign key
                $columns[$name] .= " REFERENCES ".$target." (id) ON DELETE CASCADE ON UPDATE CASCADE";

            }

            # Group columns sharing a unique constraint
            if(!empty($attribute["unique"])){

                # Separate individual constraints from named groups
                $unique[$attribute["unique"] === true ? "@".$name : $attribute["unique"]][] = $column;

            }

            # Group secondary index columns
            if(!empty($attribute["key"])){

                # Separate single-column and compound indexes
                $indexes[$attribute["key"] === true ? "@".$name : $attribute["key"]][] = $column;

            }

        }

        # Add unique constraints to the table declaration
        foreach($unique as $fields){

            # Combine the validated columns
            $columns[] = "UNIQUE (".implode(", ", $fields).")";

        }

        # Create the table once
        $pdo->exec("CREATE TABLE IF NOT EXISTS ".$table." (".implode(", ", $columns).")");

        # Create secondary indexes with stable bounded names
        foreach($indexes as $fields){

            # Build the index target
            $target = $table." (".implode(", ", $fields).")";

            # Scope each index name to its table and columns
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_".substr(hash("sha256", $target), 0, 24)." ON ".$target);

        }

    }

    /**
     * Insert A Record And Return Its Identity
     *
     * @param string $table Table name
     * @param array $value Column values
     * @param string $database Optional database name
     * @return string|int
     */
    public function insertToTable(string $table, array $value, string $database = ""):string|int {

        # Prepare result
        $result = null;

        # Quote the table
        $sql = "INSERT INTO ".PostgresqlOperation::identifier($table);

        # Allow inserts that use only database defaults
        if($value === []){

            # Request server defaults
            $sql .= " DEFAULT VALUES";

        }else{

            # Quote each submitted column
            $columns = array_map(PostgresqlOperation::identifier(...), array_keys($value));

            # Allocate one parameter per value
            $sql .= " (".implode(", ", $columns).") VALUES (".implode(", ", array_fill(0, count($columns), "?")).")";

        }

        # Read the generated ID from this statement
        $result = $this->query($sql." RETURNING id", array_values($value), $database)[0]["id"];

        # Return result
        return $result;

    }

    /**
     * Update One Record
     *
     * @param string $table Table name
     * @param array $value Column values
     * @param string|int $id Record identifier
     * @param string $database Optional database name
     * @return int
     */
    public function updateOneToTable(string $table, array $value, string|int $id, string $database = ""):int {

        # Bind the ID as a literal
        $result = $this->modify(
            $table,
            [
                "id"    =>  [
                    $id
                ]
            ],
            $value,
            $database
        );

        # Return result
        return $result;

    }

    /**
     * Delete One Record
     *
     * @param string $table Table name
     * @param string|int $id Record identifier
     * @param string $database Optional database name
     * @return int
     */
    public function deleteOneToCollection(string $table, string|int $id, string $database = ""):int {

        # Select a single literal ID
        $result = $this->modify(
            $table,
            [
                "id"    =>  [
                    $id
                ]
            ],
            null,
            $database
        );

        # Return result
        return $result;

    }

    /**
     * Update Or Delete Matching Records
     *
     * @param string $table Table name
     * @param array $filters Required predicates
     * @param ?array $values Column values or null for deletion
     * @param string $database Optional database name
     * @return int
     */
    public function modify(string $table, array $filters, ?array $values, string $database = ""):int {

        # Prepare result
        $result = 0;

        # Require explicit filters and nonempty updates
        if(!$filters || $values === []){

            # Prevent accidental unbounded writes
            throw new CrazyException("PostgreSQL writes require filters and a nonempty change.", 400);

        }

        # Compile the target and predicates
        $target = PostgresqlOperation::identifier($table)." AS a";

        # Preserve parameter ordering across assignments and predicates
        $where = PostgresqlFilter::where($filters, $table);

        # Select the write operation
        if($values === null){

            # Delete matching records
            $sql = "DELETE FROM ".$target;

        }else{

            # Build parameterized assignments
            $assignments = array_map(
                fn($name) => PostgresqlOperation::identifier($name)." = ?",
                array_keys($values)
            );

            # Update matching records
            $sql = "UPDATE ".$target." SET ".implode(", ", $assignments);

        }

        # Bind assignments before filter values
        $parameters = array_merge(array_values($values ?? []), $where["parameters"]);

        # Read the affected row count
        $result = $this->_execute($sql.$where["sql"], $parameters, $database)->rowCount();

        # Return result
        return $result;

    }

    /**
     * Read Filtered And Grouped Rows
     *
     * @param string $table Table name
     * @param string $database Optional database name
     * @param array $options Filters, projections and pagination
     * @return array
     */
    public function find(string $table, string $database = "", array $options = []):array {

        # Prepare result
        $result = [];

        # Allow explicit application SQL only through the driver query option
        if(isset($options["query"])){

            # Execute the caller's statement with separate parameters
            $result = $this->query($options["query"], $options["parameters"] ?? [], $database);

        }else{

            # Compile the shared selection
            $selection = self::_selection($table, $options);

            # Resolve the API's default ID ordering against grouped results
            $sort = $options["sort"] ?? null;

            # Order grouped rows by their keys instead of an ungrouped primary key
            if(
                $selection["group"] &&
                is_string($sort) &&
                in_array(strtolower($sort), [
                    "asc",
                    "desc"
                ], true)
            ){

                # Apply the requested direction to every group key
                $sort = array_map(
                    fn($field) => (strtolower($sort) === "desc" ? "-" : "").$field,
                    (array)($options["group"] ?? $options["grouping"])
                );

            }

            # Validate the ordering
            $order = PostgresqlFilter::order($sort, "a");

            # Resolve the requested page size
            $limit = max(0, (int)($options["limit"] ?? 0));

            # Resolve the absolute offset
            $offset = self::calculateOffsetPage($options);

            # Select the default pagination order
            if($order === "" && ($limit || $offset)){

                # Use the group keys or the primary key
                $order = $selection["group"] ?: "a.id";

            }

            # Assemble validated clauses
            $sql = $selection["sql"]
                .($order ? " ORDER BY ".$order : "")
                .($limit ? " LIMIT ".$limit : "")
                .($offset ? " OFFSET ".$offset : "");

            # Fetch the selected page
            $result = $this->query($sql, $selection["parameters"], $database);

        }

        # Return result
        return $result;

    }

    /**
     * Find The First Matching Record
     *
     * @param string $table Model table
     * @param string $database Optional database name
     * @param array $options Read options
     * @return ?array
     */
    public function findOne(string $table, string $database = "", array $options = []):?array {

        # Prepare result
        $result = null;

        # Restrict the read to one row
        $options["limit"] = 1;

        # Resolve the first match
        $result = $this->find($table, $database, $options)[0] ?? null;

        # Return result
        return $result;

    }

    /**
     * Find The Last Matching Record By ID
     *
     * @param string $table Model table
     * @param string $database Optional database name
     * @param array $options Read options
     * @return ?array
     */
    public function findLastOne(string $table, string $database = "", array $options = []):?array {

        # Prepare result
        $result = null;

        # Start from the greatest identifier
        $options["sort"] = "desc";

        # Fetch the last matching row
        $result = $this->findOne($table, $database, $options);

        # Return result
        return $result;

    }

    /**
     * Count Matching Records Before Pagination
     *
     * @param string $table Table name
     * @param array $options Filters and grouping
     * @param string $database Optional database name
     * @return int
     */
    public function count(string $table, array $options = [], string $database = ""):int {

        # Prepare result
        $result = 0;

        # Reuse the same predicates and grouping as the paginated read
        $selection = self::_selection($table, $options);

        # Count on the server
        $result = (int)$this->_execute(
            "SELECT count(*) FROM (".$selection["sql"].") AS matches",
            $selection["parameters"],
            $database
        )->fetchColumn();

        # Return result
        return $result;

    }

    /**
     * Execute Trusted SQL With Bound Parameters
     *
     * @param string $sql Application SQL
     * @param array $parameters Positional or named values
     * @param string $database Optional database name
     * @return array
     */
    public function query(string $sql, array $parameters = [], string $database = ""):array {

        # Prepare result
        $result = [];

        # Execute a native prepared statement
        $statement = $this->_execute($sql, $parameters, $database);

        # Fetch only statements that return columns
        if($statement->columnCount()){

            # Read rows by column name
            $result = $statement->fetchAll(PDO::FETCH_ASSOC);

        }

        # Return result
        return $result;

    }

    /** Public Static Methods
     ******************************************************
     */

    /**
     * Calculate A One-Based Page Offset
     *
     * @param array $options Page, limit and offset options
     * @return int
     */
    public static function calculateOffsetPage(array $options):int {

        # Add an explicit offset to the requested page
        $result = max(0, (int)($options["offset"] ?? 0))
            + max(0, (int)($options["page"] ?? 1) - 1) * max(0, (int)($options["limit"] ?? 0));

        # Return result
        return $result;

    }

    /**
     * Build PostgreSQL PDO Arguments
     *
     * @param array $options Host, port, database and credentials
     * @return array
     */
    public static function getConnectionArray(#[SensitiveParameter] array $options = []):array {

        # Prepare result
        $result = [];

        # Select the server
        $host = $options["host"] ?? "localhost";

        # Select the configured database
        $database = $options["database"] ?? "";

        # Validate the endpoint port
        $port = filter_var($options["port"] ?? 5432, FILTER_VALIDATE_INT);

        # Reject embedded connection parameters
        if(
            !$port ||
            $port < 1 ||
            $port > 65535 ||
            !is_string($host) ||
            !is_string($database) ||
            !preg_match("/\A[a-zA-Z0-9_.:\/-]+\z/", $host) ||
            !preg_match("/\A[a-zA-Z0-9_.-]+\z/", $database)
        ){

            # Fail before invoking libpq
            throw new CrazyException("Invalid PostgreSQL connection settings.", 500);

        }

        # Keep credentials separate from the DSN
        $result = [
            "pgsql:host=".$host.";port=".$port.";dbname=".$database,
            $options["login"] ?? null,
            $options["password"] ?? null,
            [
                PDO::ATTR_ERRMODE             =>  PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES    =>  false
            ]
        ];

        # Return result
        return $result;

    }

    /**
     * Test The Configured Application Connection
     *
     * @return bool
     */
    public static function test():bool {

        # Prepare result
        $result = false;

        # Check the server with a real query
        try{

            # Verify the application account can execute SQL
            $result = (int)PostgresqlConnection::getInstance()
                ->query("SELECT 1")
                ->fetchColumn() === 1
            ;

        }catch(CrazyException|PDOException $exception){

            # Report an unavailable connection
            $result = false;

        }

        # Return result
        return $result;

    }

    /**
     * Provision Databases And Accounts Explicitly
     *
     * @return void
     */
    public static function setup():void {

        # Load the active configuration
        $driver = new self();

        # Prepare missing databases
        $driver->createDatabase();

        # Apply the configured grants
        $driver->createUserFromConfig();

    }

    /** Private Methods
     ******************************************************
     */

    /**
     * Resolve The Selected Application Connection
     *
     * @param string $database Optional database override
     * @return PDO
     */
    private function _connection(string $database):PDO {

        # Prepare result
        $result = $this->client;

        # Select an explicit database without switching the default connection
        if($database !== ""){

            # Resolve the same account on the requested database
            $result = PostgresqlConnection::getInstance([
                "user"        =>  $this->_user,
                "database"    =>  $database
            ]);

        }else if($result === null){

            # Open the application connection on first use
            $result = $this->newClient()->client;

        }

        # Return result
        return $result;

    }

    /**
     * Execute A Prepared Statement
     *
     * @param string $sql SQL with placeholders
     * @param array $parameters Parameters in statement order
     * @param string $database Optional database name
     * @return PDOStatement
     */
    private function _execute(string $sql, array $parameters, string $database):PDOStatement {

        # Prepare the query
        $result = $this->_connection($database)->prepare($sql);

        # Preserve nulls and booleans during native binding
        foreach($parameters as $key => $value){

            # Convert model values to database literals
            $value = self::_literal($value);

            # Choose the PDO parameter type
            $type = match(true){
                $value === null => PDO::PARAM_NULL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR
            };

            # Account for one-based positional placeholders
            $result->bindValue(is_int($key) ? $key + 1 : $key, $value, $type);

        }

        # Convert server failures to framework errors
        try{

            # Execute the statement
            $result->execute();

        }catch(PDOException $exception){

            # Distinguish invalid inputs and constraint conflicts from server failures
            $status = match(substr((string)$exception->getCode(), 0, 2)){
                "22" => 400,
                "23" => 409,
                default => 500
            };

            # Keep record contents out of the public error message
            throw new CrazyException("PostgreSQL statement failed (".$exception->getCode().").", $status);

        }

        # Return result
        return $result;

    }

    /** Private Static Methods
     ******************************************************
     */

    /**
     * Convert A Value For PostgreSQL
     *
     * @param mixed $value Model value
     * @return mixed
     */
    private static function _literal(mixed $value):mixed {

        # Encode structured columns and preserve false as a PostgreSQL literal
        $result = match(true){
            is_array($value) => json_encode($value, JSON_THROW_ON_ERROR),
            is_bool($value) => $value ? "true" : "false",
            default => $value
        };

        # Return result
        return $result;

    }

    /**
     * Build A Filtered Selection
     *
     * @param string $table Model table
     * @param array $options Read options
     * @return array
     */
    private static function _selection(string $table, array $options):array {

        # Prepare result
        $result = [];

        # Validate and bind all requested conditions
        $where = PostgresqlFilter::where($options["filters"] ?? [], $table);

        # Quote the requested grouping fields
        $group = array_map(
            fn($field) => "a.".PostgresqlOperation::identifier($field),
            (array)($options["group"] ?? $options["grouping"] ?? [])
        );

        # Quote the requested projection
        $fields = array_map(
            fn($field) => "a.".PostgresqlOperation::identifier($field),
            (array)($options["fields"] ?? [])
        );

        # Return grouped totals or ordinary records
        $projection = $group
            ? implode(", ", $group).", COUNT(*) AS count"
            : ($fields ? implode(", ", $fields) : "a.*");

        # Keep the query and its parameters together
        $result = [
            "sql"           =>  "SELECT ".$projection." FROM ".PostgresqlOperation::identifier($table)." AS a"
                .$where["sql"].($group ? " GROUP BY ".implode(", ", $group) : ""),
            "group"         =>  implode(", ", $group),
            "parameters"    =>  $where["parameters"]
        ];

        # Return result
        return $result;

    }

    /**
     * Map Model Types To PostgreSQL Types
     *
     * @param array $attribute Column declaration
     * @return string
     */
    private static function _type(array $attribute):string {

        # Restrict DDL to supported model types
        $result = match(strtoupper($attribute["type"] ?? "")){
            "INT", "INTEGER" => "INTEGER",
            "BIGINT" => "BIGINT",
            "SMALLINT" => "SMALLINT",
            "FLOAT", "DOUBLE" => "DOUBLE PRECISION",
            "DECIMAL", "NUMERIC" => "NUMERIC",
            "VARCHAR", "FILE" => "VARCHAR(".max(1, (int)($attribute["maxlength"] ?? 255)).")",
            "TEXT" => "TEXT",
            "UUID" => "UUID",
            "BOOL", "BOOLEAN" => "BOOLEAN",
            "DATE" => "DATE",
            "DATETIME", "TIMESTAMP" => "TIMESTAMP",
            "TIMESTAMPTZ" => "TIMESTAMPTZ",
            "JSON", "JSONB", "ARRAY" => "JSONB",
            default => throw new CrazyException("Unsupported PostgreSQL model type.", 400)
        };

        # Return result
        return $result;

    }

    /**
     * Resolve The Configured Administrator
     *
     * @param string $database Maintenance or target database
     * @return PDO
     */
    private static function _admin(string $database = "postgres"):PDO {

        # Select the administrator explicitly
        $result = PostgresqlConnection::getInstance([
            "user"        =>  "root",
            "database"    =>  $database
        ]);

        # Return result
        return $result;

    }

    /**
     * Quote An Administrative Identifier
     *
     * @param string $name Database or login
     * @return string
     */
    private static function _adminName(string $name):string {

        # Prepare result
        $result = "";

        # Reject empty or truncated names
        if($name === "" || strlen($name) > 63 || str_contains($name, "\0")){

            # Reject unusable identifiers
            throw new CrazyException("Invalid PostgreSQL database or role name.", 400);

        }

        # Escape embedded double quotes
        $result = '"'.str_replace('"', '""', $name).'"';

        # Return result
        return $result;

    }
}
