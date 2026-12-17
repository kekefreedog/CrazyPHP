<?php declare(strict_types=1);
/**
 * PostgreSQL Model Driver
 *
 * Translate CrazyPHP model operations into PostgreSQL queries.
 *
 * PHP version 8.5
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2026 Kévin Zarshenas
 */
namespace CrazyPHP\Driver\Model;

/**
 * Dependances
 */
use CrazyPHP\Library\Database\Driver\Postgresql as Database;
use CrazyPHP\Interface\CrazyDriverModel;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\Model\Schema;
use CrazyPHP\Library\Array\Arrays;
use CrazyPHP\Core\Model;

/**
 * PostgreSQL Model Driver
 *
 * Translate CrazyPHP model operations into PostgreSQL queries.
 */
class Postgresql implements CrazyDriverModel {

    /** Public Parameters
     ******************************************************
     */

    /** @var Database Selected PostgreSQL driver */
    public Database $postgresql;

    /** Private Parameters
     ******************************************************
     */

    /** @var string Model table */
    private string $_table;

    /** @var array Attributes keyed by name */
    private array $_attributes;

    /** @var array Configured read defaults */
    private array $_defaults;

    /** @var array State for a single facade operation */
    private array $_request = [];

    /** Public Methods
     ******************************************************
     */

    /**
     * Initialize The Model From Core Model Arguments
     *
     * @param mixed $inputs Table, entity, attributes and connection options
     */
    public function __construct(mixed ...$inputs){

        # Default to the configured model name
        $this->_table = $inputs["table"] ?? $inputs["entity"] ?? "";

        # Resolve the attributes supplied by the facade
        $attributes = $inputs["attributes"] ?? $inputs["schema"] ?? [];

        # Require a usable table and model definition
        if(!$this->_table || !Schema::validate($attributes)){

            # Reject incomplete models
            throw new CrazyException("PostgreSQL requires a table and model attributes.", 500);

        }

        # Index declarations by field name
        $this->_attributes = array_column($attributes, null, "name");

        # Retain model-specific read defaults
        $this->_defaults = $inputs;

        # Select the configured account and database
        $this->postgresql = (new Database())->newClient(
            $inputs["user"] ?? 0,
            $inputs["database"] ?? ""
        );

        # Follow the SQL model lifecycle unless the schema is externally managed
        if($inputs["createTable"] ?? true){

            # Create only missing tables
            $this->createTable();

        }

    }

    /**
     * Ensure The Model Table Exists
     *
     * @return self
     */
    public function createTable():self {

        # Prepare result
        $result = $this;

        # Avoid requiring DDL privileges for an existing table
        if(!$this->postgresql->hasTable($this->_table)){

            # Create the configured columns
            $this->postgresql->createTable($this->_table, $this->_attributes);

        }

        # Return result
        return $result;

    }

    /**
     * Resolve The Collection Contract To A Table
     *
     * @return self
     */
    public function createCollection():self {

        # Ensure the SQL collection exists
        $result = $this->createTable();

        # Return result
        return $result;

    }

    /**
     * Select Attribute Declarations
     *
     * @return self
     */
    public function setAttributesAsValues():self {

        # Prepare result
        $result = $this;

        # Request model metadata
        $this->_request["attributes"] = true;

        # Return result
        return $result;

    }

    /**
     * Select One Literal Identifier
     *
     * @param string|int $id Record identifier
     * @param ?array $options Read options
     * @return self
     */
    public function parseId(string|int $id, ?array $options = null):self {

        # Avoid interpreting identifiers as filter operators
        $result = $this->parseFilter(
            [
                "id"    =>  [
                    $id
                ]
            ],
            $options
        );

        # Return result
        return $result;

    }

    /**
     * Select Matching Records
     *
     * @param ?array $filters Model predicates
     * @param ?array $options Query options
     * @return self
     */
    public function parseFilter(?array $filters, ?array $options = null):self {

        # Prepare result
        $result = $this;

        # Distinguish an empty filtered write from an insert
        $this->_request["filters"] = $filters ?? [];

        # Store only read options
        $this->_options($options);

        # Return result
        return $result;

    }

    /**
     * Select Sort Fields
     *
     * @param null|array|string $sort Field names and directions
     * @param ?array $options Read options
     * @return self
     */
    public function parseSort(null|array|string $sort, ?array $options = null):self {

        # Prepare result
        $result = $this;

        # Store read options
        $this->_options($options);

        # Preserve the requested order
        $this->_request["sort"] = $sort;

        # Return result
        return $result;

    }

    /**
     * Select Grouping Fields
     *
     * @param ?array $group Field names
     * @param ?array $options Read options
     * @return self
     */
    public function parseGroup(?array $group, ?array $options = null):self {

        # Prepare result
        $result = $this;

        # Store read options
        $this->_options($options);

        # Preserve grouping supplied by either API form
        $this->_request["group"] = $group ?? $this->_request["grouping"] ?? [];

        # Return result
        return $result;

    }

    /**
     * Select A Trusted Application Statement
     *
     * @param string $sql SQL with placeholders
     * @param ?array $options Parameter values
     * @return self
     */
    public function parseSql(string $sql, ?array $options = null):self {

        # Prepare result
        $result = $this;

        # Store SQL only through the explicit server-side API
        $this->_request["sql"] = $sql;

        # Keep caller values separate
        $this->_request["parameters"] = $options["parameters"] ?? [];

        # Return result
        return $result;

    }

    /**
     * Collect A Write Payload
     *
     * @param array $data Record or statement parameters
     * @param ?array $options Write options
     * @return self
     */
    public function ingestData(array $data, ?array $options = null):self {

        # Prepare result
        $result = $this;

        # Defer validation until execution so failed operations also clear state
        $this->_request["data"] = $data;

        # Return result
        return $result;

    }

    /**
     * Mark Matching Records For Deletion
     *
     * @param ?array $options Delete options
     * @return self
     */
    public function pushToTrash(?array $options = null):self {

        # Prepare result
        $result = $this;

        # Require explicit deletion
        $this->_request["delete"] = true;

        # Return result
        return $result;

    }

    /**
     * Choose A Summary Or Detailed Attribute Output
     *
     * @param null|bool|array $input Summary flag or projected field list
     * @return self
     */
    public function forceSummary(null|bool|array $input = true):self {

        # Prepare result
        $result = $this;

        # Apply an explicit summary preference
        if($input !== null){

            # Keep the requested output mode
            $this->_request["summary"] = $input;

        }

        # Return result
        return $result;

    }

    /**
     * Execute One Model Operation
     *
     * @return array
     */
    public function run():array {

        # Prepare result
        $result = [];

        # Isolate each operation on reused model instances
        try{

            # Execute only explicitly supplied application SQL
            if(isset($this->_request["sql"])){

                # Bind the raw SQL method's data and options
                $result = $this->postgresql->query(
                    $this->_request["sql"],
                    array_merge($this->_request["parameters"], $this->_request["data"] ?? [])
                );

            }else if(isset($this->_request["attributes"])){

                # Return declarations or their name-to-type mapping
                $result = ($this->_request["summary"] ?? true)
                    ? array_column($this->_attributes, "type", "name")
                    : array_values($this->_attributes);

            }else if(isset($this->_request["delete"])){

                # Delete matching records
                $result[] = $this->postgresql->modify($this->_table, $this->_request["filters"] ?? [], null);

            }else if(isset($this->_request["data"])){

                # Determine whether the caller selected an update
                $update = isset($this->_request["filters"]);

                # Validate submitted attributes
                $values = $this->_values($this->_request["data"], $update);

                # Return the affected count or the inserted ID
                $result[] = $update
                    ? $this->postgresql->modify($this->_table, $this->_request["filters"], $values)
                    : $this->postgresql->insertToTable($this->_table, $values);

            }else{

                # Apply configured read defaults
                $this->_options(null);

                # Resolve an explicit summary projection
                if(is_array($this->_request["summary"] ?? null)){

                    # Select only the requested fields
                    $this->_request["fields"] = $this->_request["summary"];

                }

                # Read and format matching rows
                $result = $this->_format($this->postgresql->find($this->_table, "", $this->_request));

                # Wrap paginated API responses when requested
                if($this->_enabled("pageStateProcess")){

                    # Include totals for the same filtered query
                    $result = $this->_pageStateProcess($result);

                }

            }

        }finally{

            # Discard predicates and write flags after success or failure
            $this->_request = [];

        }

        # Return result
        return $result;

    }

    /**
     * Count Matching Records
     *
     * @return int
     */
    public function count():int {

        # Prepare result
        $result = 0;

        # Count without reading entire records
        try{

            # Apply filters but ignore pagination
            $result = $this->postgresql->count($this->_table, $this->_request);

        }finally{

            # Release the operation state
            $this->_request = [];

        }

        # Return result
        return $result;

    }

    /**
     * Prepare API Records And Pagination Metadata
     *
     * @param array $input Formatted page
     * @return array
     */
    public function _pageStateProcess(array $input):array {

        # Prepare result
        $result = [
            "records"      =>  $input,
            "_metadata"    =>  [
                "records_total"    =>  count($input)
            ]
        ];

        # Read the page size
        $limit = max(0, (int)($this->_request["limit"] ?? 0));

        # Count all matches when returning only part of the selection
        if($limit || !empty($this->_request["offset"])){

            # Calculate the filtered total
            $result["_metadata"]["records_total"] = $this->postgresql->count($this->_table, $this->_request);

            # Include the effective offset
            $result["_metadata"]["page_offset"] = Database::calculateOffsetPage($this->_request);

        }

        # Add page details when the size is known
        if($limit){

            # Complete the framework metadata
            $result["_metadata"] += [
                "page"          =>  max(1, (int)($this->_request["page"] ?? 1)),
                "pagination"    =>  $limit,
                "page_count"    =>  (int)ceil($result["_metadata"]["records_total"] / $limit)
            ];

        }

        # Return result
        return $result;

    }

    /** Private Methods
     ******************************************************
     */

    /**
     * Keep Only Client-Selectable Read Options
     *
     * @param ?array $options Caller options
     * @return void
     */
    private function _options(?array $options):void {

        # Separate public read options from driver commands
        $keys = [
            "fields",
            "limit",
            "offset",
            "page",
            "grouping",
            "pageStateProcess",
            "loadReference",
            "sqlPrefix",
            "unflatten",
            "extended",
            "summary"
        ];

        # Preserve earlier selections and ignore untrusted SQL or write flags
        $this->_request += array_intersect_key(($options ?? []) + $this->_defaults, array_flip($keys));

    }

    /**
     * Read A Boolean Option
     *
     * @param string $name Option name
     * @return bool
     */
    private function _enabled(string $name):bool {

        # Normalize query string booleans
        $result = filter_var($this->_request[$name] ?? false, FILTER_VALIDATE_BOOLEAN);

        # Return result
        return $result;

    }

    /**
     * Process Declared Write Fields
     *
     * @param array $data Submitted record
     * @param bool $update Partial update flag
     * @return array
     */
    private function _values(array $data, bool $update):array {

        # Prepare result
        $result = [];

        # Collect fields requiring model processing
        $attributes = [];

        # Inspect declared fields only
        foreach($this->_attributes as $name => $attribute){

            # Leave generated identifiers and update keys untouched
            if(
                $name === "id" &&
                ($update || in_array(strtoupper($attribute["type"]), [
                    "INT",
                    "INTEGER",
                    "BIGINT",
                    "SMALLINT"
                ], true))
            ){

                # Skip the primary key
                continue;

            }

            # Reject missing required values before submitting the statement
            if(
                !empty($attribute["required"]) &&
                !isset($data[$name]) &&
                (array_key_exists($name, $data) || (!$update && !isset($attribute["default"])))
            ){

                # Identify the required attribute
                throw new CrazyException("Missing required field ".$name.".", 400);

            }

            # Preserve database defaults for absent values
            if(!array_key_exists($name, $data)){

                # Leave the column unchanged
                continue;

            }

            # Preserve explicit nulls on nullable fields
            if($data[$name] === null){

                # Bind SQL NULL directly
                $result[$name] = null;

            }else{

                # Convert structured JSON to the schema validator's string format
                if(str_starts_with(strtoupper($attribute["type"]), "JSON") && is_array($data[$name])){

                    # Encode the document once
                    $data[$name] = json_encode($data[$name], JSON_THROW_ON_ERROR);

                }

                # Keep supplied false values independent of insert defaults
                unset($attribute["default"]);

                # Schedule processing and validation
                $attributes[] = $attribute;

            }

        }

        # Process supplied fields through CrazyPHP's schema pipeline
        if($attributes){

            # Keep JSON documents intact
            $schema = new Schema(
                $attributes,
                [
                    $data
                ]
            );

            # Merge the validated values with explicit nulls
            $result += array_column($schema->getResult()[0], "value", "name");

        }

        # Return result
        return $result;

    }

    /**
     * Format Records And Resolve Requested References
     *
     * @param array $rows Database result rows
     * @return array
     */
    private function _format(array $rows):array {

        # Prepare result
        $result = [];

        # Resolve the extended view once
        $extended = $this->_enabled("extended");

        # Resolve prefix exceptions once per result set
        $prefix = $extended || $this->_enabled("sqlPrefix");

        # Load related model names only for prefixed records
        $models = $prefix ? Model::getListAllModelNames() : [];

        # Cache related rows for this selection
        $references = [];

        # Process one record at a time
        foreach($rows as $row){

            # Preserve the primary key for prefixed records
            $id = $row["id"] ?? null;

            # Apply model types and reference metadata
            foreach($row as $name => $value){

                # Resolve the column declaration
                $attribute = $this->_attributes[$name] ?? [];

                # Decode PostgreSQL JSON documents
                if(is_string($value) && in_array(strtoupper($attribute["type"] ?? ""), [
                    "JSON",
                    "JSONB",
                    "ARRAY"
                ], true)){

                    # Preserve nested objects and arrays
                    $row[$name] = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

                }

                # Expand configured references on demand
                if(
                    ($extended || $this->_enabled("loadReference")) &&
                    !empty($attribute["reference"]) &&
                    $value !== null
                ){

                    # Identify the related model
                    $entity = $attribute["reference"];

                    # Load each related record once
                    $related = $references[$entity][$value] ??= (new Model($entity))->readById(
                        $value,
                        [
                            "extended"            =>  false,
                            "loadReference"       =>  false,
                            "pageStateProcess"    =>  false
                        ]
                    );

                    # Merge resolved foreign keys
                    if(isset($related[0])){

                        # Remove the foreign key before adding prefixed fields
                        unset($row[$name]);

                        # Add fields from the referenced model
                        $row += Arrays::addPrefixToKeys($related[0], $entity);

                    }

                }

            }

            # Apply the SQL entity prefix
            if($prefix){

                # Preserve fields already prefixed by a related entity
                $row = Arrays::addPrefixToKeysWithException(
                    $row,
                    $this->_table,
                    $models,
                    true
                );

                # Include the original record identity
                if($id !== null){

                    # Set the unprefixed identifier
                    $row["id"] = $id;

                }

                # Identify the source table
                $row["entity"] = $this->_table;

            }

            # Expand prefixed field names
            if($extended || $this->_enabled("unflatten")){

                # Build nested entities
                $row = Arrays::unflatten($row, "_");

            }

            # Preserve detailed schema output when explicitly requested
            if(($this->_request["summary"] ?? true) === false){

                # Attach declared metadata to each returned value
                $row = array_map(
                    fn($name, $value) => [
                        "name"     =>  $name,
                        "value"    =>  $value
                    ] + ($this->_attributes[$name] ?? []),
                    array_keys($row),
                    array_values($row)
                );

            }

            # Append the formatted record
            $result[] = $row;

        }

        # Return result
        return $result;

    }
}
