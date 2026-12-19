<?php declare(strict_types=1);
/**
 * Mongo Bootstrap
 *
 * Record provisioning commands in a dedicated PHP process.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Database\Fixtures;

/**
 * Dependances
 */
use RuntimeException;

/**
 * Mongo Bootstrap
 *
 * Record provisioning commands in a dedicated PHP process.
 */
class MongoBootstrap {

    /** @var array $calls Observed commands */
    public static array $calls = [];

    /** @var bool $ready Existing collection and account */
    public static bool $ready = false;

    /** @var bool $fail Simulate a connection failure */
    public static bool $fail = false;

    /** @var array $_rows Response documents */
    private array $_rows = [];

    /**
     * Construct
     *
     * @param array|string $input Connection address or command document
     */
    public function __construct(public array|string $input){}

    /**
     * Execute Command
     *
     * @param string $name Database name
     * @param self $command Requested operation
     * @return self
     */
    public function executeCommand(string $name, self $command):self {

        # Record the operation at the driver boundary
        self::$calls[] = [
            $name,
            $command->input
        ];

        # Simulate a failure containing sensitive connection details
        if(self::$fail)

            # Provide a diagnostic code for the public error
            throw new RuntimeException($this->input, 42);

        # Return a matching document only on subsequent runs
        $this->_rows = self::$ready ? [
            (object) [
                "users"    =>  [
                    "editor"
                ]
            ]
        ] : [];

        # Return the cursor
        return $this;

    }

    /**
     * To Array
     *
     * @return array Response documents
     */
    public function toArray():array {

        # Capture the result
        $result = $this->_rows;

        # Return the documents
        return $result;

    }

}

# Substitute only the database manager in this process
class_alias(MongoBootstrap::class, "MongoDB\\Driver\\Manager");

# Retain the command document for assertions
class_alias(MongoBootstrap::class, "MongoDB\\Driver\\Command");
