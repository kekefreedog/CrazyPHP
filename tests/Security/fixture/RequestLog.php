<?php declare(strict_types=1);
/**
 * Request Log
 *
 * Expose the model arguments received by the fixture without writing to a database.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace App\Driver\Model;

/**
 * Dependances
 */
use CrazyPHP\Driver\Model\Config;

/**
 * Request Log
 *
 * Expose the model arguments received by the fixture without writing to a database.
 */
final class RequestLog extends Config {

    /** @var array $_request Arguments captured for the current model operation */
    private array $_request = [];

    /** Public Methods
     ******************************************************
     */

    /**
     * Parse Id
     *
     * Record the requested identifier.
     *
     * @param string|int $id Model input
     * @param ?array $options Driver options
     * @return self
     */
    public function parseId(string|int $id, ?array $options = null):self {

        # Store the operation argument
        $this->_request["id"] = $id;

        # Preserve the driver chain
        return $this;

    }

    /**
     * Ingest Data
     *
     * Keep the decoded body for assertions.
     *
     * @param array $data Model input
     * @param ?array $options Driver options
     * @return self
     */
    public function ingestData(array $data, ?array $options = null):self {

        # Store the operation argument
        $this->_request["data"] = $data;

        # Preserve the driver chain
        return $this;

    }

    /**
     * Push To Trash
     *
     * Record a deletion without removing a record.
     *
     * @param ?array $options Driver options
     * @return self
     */
    public function pushToTrash(?array $options = null):self {

        # Store the operation argument
        $this->_request["delete"] = true;

        # Preserve the driver chain
        return $this;

    }

    /**
     * Run
     *
     * Return only arguments captured by this instance.
     *
     * @return array
     */
    public function run():array {

        # Prepare result
        $result = $this->_request;

        # Return result
        return $result;

    }

}
