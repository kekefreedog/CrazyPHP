<?php declare(strict_types=1);
/**
 * MongoDB test doubles loaded only inside an isolated PHPUnit process.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Database\Fixtures;

use MongoDB\BSON\ObjectId;

/**
 * Mongo Client
 *
 * Keep connection options and database selections observable.
 */
class MongoClient {

    /** @var MongoDatabase Default provisioning target */
    public MongoDatabase $admin;

    /** @var MongoDatabase Database selected by the driver */
    public MongoDatabase $demo;

    /**
     * Construct
     *
     * @param string $uri Connection URI
     */
    public function __construct(public string $uri){

        # Reproduce a client rejecting an invalid cached endpoint
        if($uri === "invalid")

            # Surface the invalid argument
            throw new \InvalidArgumentException("Invalid client URI.");

        # Keep the maintenance database separate
        $this->admin = new MongoDatabase();

        # Prepare an isolated database
        $this->demo = new MongoDatabase();

    }

    /**
     * List Databases
     *
     * @return array Fixture database names
     */
    public function listDatabases():array {

        # Identify fixture databases by their public properties
        $result = array_keys(array_filter(
            get_object_vars($this),
            static fn(mixed $value):bool => $value instanceof MongoDatabase
        ));

        # Return result
        return $result;

    }

    /**
     * Select Database
     *
     * @param string $name Database name
     * @return MongoDatabase
     */
    public function selectDatabase(string $name):MongoDatabase {

        # Resolve the selected database
        $result = $this->{$name};

        # Return result
        return $result;

    }

}

/**
 * Mongo Database
 */
class MongoDatabase {

    /** @var string Server error to return for account commands */
    public string $commandError = "";

    /** @var array Collections created during the test */
    public array $collections = [];

    /** @var array Account commands received by this database */
    public array $commands = [];

    /** @var MongoCollection Recorded task operations */
    public MongoCollection $Task;

    /**
     * List Collection Names
     *
     * @return array
     */
    public function listCollectionNames():array {

        # Return the current inventory
        $result = array_keys($this->collections);

        # Return result
        return $result;

    }

    /**
     * Create Collection
     *
     * @param string $name Collection name
     * @param array $options Collection settings
     * @return void
     */
    public function createCollection(string $name, array $options = []):void {

        # Record the supplied options
        $this->collections[$name] = $options;

        # Provide a task collection for model operations
        if($name === "Task")

            # Start with a new recorder
            $this->Task = new MongoCollection();

    }

    /**
     * Command
     *
     * @param array $command Requested account settings
     * @return void
     */
    public function command(array $command):void {

        # Record without applying any permissions
        $this->commands[] = $command;

        # Replay an optional server-side refusal
        if($this->commandError !== "")

            # Use the driver's exception contract
            throw new \MongoDB\Driver\Exception\CommandException($this->commandError);

    }

}

/**
 * Mongo Collection
 *
 * Record arguments without duplicating database behavior.
 */
class MongoCollection {

    /** @var array Last operation arguments */
    public array $arguments = [];

    /** @var bool Acknowledgement returned to the adapter */
    public bool $success = true;

    /** @var array Query results */
    public array $documents = [];

    /**
     * Record A Driver Operation
     *
     * @param string $method MongoDB operation
     * @param array $arguments Driver arguments
     * @return mixed
     */
    public function __call(string $method, array $arguments):mixed {

        # Capture the actual command
        $result = null;

        # Record arguments for assertions
        $this->arguments[$method] = $arguments;

        # Supply only the response requested by the driver
        $result = match($method){
            "insertOne", "updateOne", "deleteOne"    =>  $this,
            "findOne"                                =>  $this->documents[0] ?? null,
            "find"                                   =>  $this->documents,
            "isAcknowledged"                         =>  $this->success,
            "getInsertedId"                          =>  new ObjectId("000000000000000000000017"),
            "getInsertedCount", "getDeletedCount"    =>  (int) $this->success
        };

        # Return result
        return $result;

    }

}

/**
 * Mongo Argument
 *
 * Preserve constructor arguments when the optional native extension is absent.
 */
class MongoArgument {

    /**
     * Construct
     *
     * @param string $value URI, identifier or regular expression
     * @param string $flags Regular expression modifiers
     */
    public function __construct(private string $value, private string $flags = ""){}

    /**
     * Get Pattern
     *
     * @return string Recorded regular expression
     */
    public function getPattern():string {

        # Read the supplied pattern
        $result = $this->value;

        # Return result
        return $result;

    }

    /**
     * Get Flags
     *
     * @return string Recorded regular expression flags
     */
    public function getFlags():string {

        # Read the supplied flags
        $result = $this->flags;

        # Return result
        return $result;

    }

    /**
     * Get The Supplied Value
     *
     * @return string
     */
    public function __toString():string {

        # Read the stored value
        $result = $this->value;

        # Return result
        return $result;

    }

}

/**
 * Mongo Command Failure
 *
 * Supply the optional exception type on runners without ext-mongodb.
 */
class MongoCommandFailure extends \RuntimeException {}

# Prefer the installed driver exception
if(!class_exists("MongoDB\\Driver\\Exception\\CommandException", false))

    # Substitute a catchable command failure
    class_alias(MongoCommandFailure::class, "MongoDB\\Driver\\Exception\\CommandException");

# Avoid loading application client code in the isolated process
class_alias(MongoClient::class, "MongoDB\\Client");

# Accept the same database argument types as the production driver
class_alias(MongoDatabase::class, "MongoDB\\Database");

# Preserve native argument validation when the extension is installed
foreach([
    "MongoDB\\Driver\\Manager",
    "MongoDB\\BSON\\ObjectId",
    "MongoDB\\BSON\\Regex"
] as $class){

    # Fill in only unavailable native classes
    if(!class_exists($class, false))

        # Keep the optional extension out of the installation requirements
        class_alias(MongoArgument::class, $class);

}
