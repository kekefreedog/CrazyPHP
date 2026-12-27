<?php declare(strict_types=1);
/**
 * Remote Pool Fixture
 *
 * Observe the optional backend configuration without connecting to a server.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Cache\Fixtures;

/**
 * Dependencies
 */
use Phpfastcache\Core\Pool\ExtendedCacheItemPoolInterface;

/**
 * Remote Pool
 *
 * Record pool creation and the optional MongoDB configuration setters.
 */
final class RemotePool {

    /** Public Static Parameters
     ******************************************************
     */

    /** @var ExtendedCacheItemPoolInterface $pool Inert backend */
    public static ExtendedCacheItemPoolInterface $pool;

    /** @var array $options Options passed to each driver */
    public static array $options = [];

    /** @var bool $redis Simulate native Redis availability */
    public static bool $redis = false;

    /** Public Parameters
     ******************************************************
     */

    /** @var array $values Values passed to the MongoDB configuration */
    public array $values = [];

    /** Public Static Methods
     ******************************************************
     */

    /**
     * Get Instance
     *
     * @param string $driver Selected driver
     * @param object $options Driver-specific settings
     * @return ExtendedCacheItemPoolInterface Test pool
     */
    public static function getInstance(string $driver, object $options):ExtendedCacheItemPoolInterface {

        # Capture the finished options for each driver
        self::$options[$driver] = $options;

        # Select the isolated pool
        $result = self::$pool;

        # Return the pool
        return $result;

    }

    /** Public Methods
     ******************************************************
     */

    /**
     * Capture Setter
     *
     * @param string $name Method name
     * @param array $arguments Supplied value
     * @return self Fluent configuration
     */
    public function __call(string $name, array $arguments):self {

        # Retain the supplied value for the exact method name
        $this->values[$name] = $arguments[0];

        # Continue the chain on this instance
        $result = $this;

        # Return the configuration
        return $result;

    }

}

# Replace the third-party pool factory only in this isolated test
class_alias(RemotePool::class, "Phpfastcache\\CacheManager");

# Supply the optional MongoDB configuration without installing packages
class_alias(RemotePool::class, "Phpfastcache\\Drivers\\Mongodb\\Config");

namespace CrazyPHP\Library\Cache;

/**
 * Dependencies
 */
use Tests\Library\Cache\Fixtures\RemotePool;

/**
 * Check Extension Availability
 *
 * @param string $name Requested extension
 * @return bool Simulated Redis state or native status for unrelated extensions
 */
function extension_loaded(string $name):bool {

    # Select the requested runtime state
    $result = $name === "redis" ? RemotePool::$redis : \extension_loaded($name);

    # Return the availability flag
    return $result;

}
