<?php declare(strict_types=1);
/**
 * PostgreSQL Connection
 *
 * Reuse PDO connections for the same endpoint, database and credentials.
 *
 * PHP version 8.5
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2026 Kévin Zarshenas
 */
namespace CrazyPHP\Library\Database\Singleton;

/**
 * Dependances
 */
use CrazyPHP\Library\Database\Driver\Postgresql;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Interface\CrazySingleton;
use CrazyPHP\Library\File\Config;
use PDOException;
use PDO;

/**
 * PostgreSQL Connection
 *
 * Reuse PDO connections for the same endpoint, database and credentials.
 */
class PostgresqlConnection implements CrazySingleton {

    /** Private Static Parameters
     ******************************************************
     */

    /** @var array<string, PDO> Process-local connections */
    private static array $_instances = [];

    /** Public Static Methods
     ******************************************************
     */

    /**
     * Get Or Open A Connection
     *
     * @param array $options User index or login and optional database
     * @return PDO
     */
    public static function getInstance(array $options = []):PDO {

        # Prepare result
        $result = null;

        # Resolve the current configuration before selecting a cached connection
        $arguments = self::_arguments($options);

        # Keep credentials out of the cache key
        $key = hash("sha256", serialize($arguments));

        # Reuse the connection including any active transaction
        $result = self::$_instances[$key] ??= self::_open($arguments);

        # Return result
        return $result;

    }

    /**
     * Replace A Connection
     *
     * @param array $options User and database selection
     * @return void
     */
    public static function connect(array $options = []):void {

        # Resolve the requested endpoint
        $arguments = self::_arguments($options);

        # Replace only the matching connection
        self::$_instances[hash("sha256", serialize($arguments))] = self::_open($arguments);

    }

    /**
     * Release A Connection
     *
     * @param array $options User and database selection
     * @return void
     */
    public static function disconnect(array $options = []):void {

        # Resolve the requested endpoint
        $arguments = self::_arguments($options);

        # Drop the singleton reference without affecting other users
        unset(self::$_instances[hash("sha256", serialize($arguments))]);

    }

    /** Private Static Methods
     ******************************************************
     */

    /**
     * Resolve PDO Arguments
     *
     * @param array $options User and database selection
     * @return array
     */
    private static function _arguments(array $options):array {

        # Prepare result
        $result = [];

        # Read the runtime configuration including the mounted Docker overlay
        $config = Config::getValue(self::CONFIG_KEY);

        # Require PostgreSQL to be configured
        if(!is_array($config) || empty($config["database"][0])){

            # Report a configuration error without exposing credentials
            throw new CrazyException("No PostgreSQL database configured.", 500);

        }

        # Select the first configured login by default
        $user = $options["user"] ?? 0;

        # Normalize the database driver interface's empty selection
        $user = $user === "" ? 0 : $user;

        # Resolve named administrators and indexed accounts
        $account = $user === "root"
            ? ($config["root"] ?? $config["users"][0] ?? null)
            : ($config["users"][$user] ?? null);

        # Resolve a login when no configuration index matches
        if($account === null && is_string($user)){

            # Index the configured accounts by login
            $account = array_column($config["users"] ?? [], null, "login")[$user] ?? null;

        }

        # Reject unknown accounts before contacting the server
        if(empty($account["login"])){

            # Explain the missing account
            throw new CrazyException("Unknown PostgreSQL user.", 500);

        }

        # Select the maintenance database only for explicit administration
        $database = $options["database"] ?? ($user === "root" ? "postgres" : $config["database"][0]);

        # Build native PDO arguments without persisting passwords to disk
        $result = Postgresql::getConnectionArray([
            "host"        =>  $config["host"] ?? "localhost",
            "port"        =>  $config["port"] ?? 5432,
            "database"    =>  $database,
            "login"       =>  $account["login"],
            "password"    =>  $account["password"] ?? ""
        ]);

        # Return result
        return $result;

    }

    /**
     * Open A Native PostgreSQL Connection
     *
     * @param array $arguments Validated PDO constructor arguments
     * @return PDO
     */
    private static function _open(array $arguments):PDO {

        # Prepare result
        $result = null;

        # Establish the connection
        try{

            # Open the selected database
            $result = new PDO(...$arguments);

        }catch(PDOException $exception){

            # Keep endpoint details and credentials out of the error response
            throw new CrazyException("PostgreSQL connection failed.", 500);

        }

        # Return result
        return $result;

    }

    /** Public Constants
     ******************************************************
     */

    /** @var string Database configuration key */
    public const CONFIG_KEY = Postgresql::CONFIG_KEY;

    /** @var string Application database configuration file */
    public const CONFIG_PATH = "@app_root/config/Database.yml";
}
