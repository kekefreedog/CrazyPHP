<?php declare(strict_types=1);
/**
 * Filesystem Failure Fixture
 *
 * Simulate one unavailable operation per isolated HTTP request.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace CrazyPHP\Core;

# Limit each failure to its test server request
switch($_SERVER["REQUEST_URI"]){

    # Simulate a bundle that disappears between discovery and reading
    case "/browser/dist/page/app/Unavailable.old.js":

        /**
         * Fail Bundle Read
         *
         * @param string $filename Selected bundle
         * @return false
         */
        function file_get_contents(string $filename):false {

            # Report a failed read
            return false;

        }

        # Leave other operations unchanged
        break;

    # Simulate a temporary pool without space for another file
    case "/browser/cache-allocation":

        /**
         * Fail Temporary File Allocation
         *
         * @param string $directory Cache directory
         * @param string $prefix Temporary name prefix
         * @return false
         */
        function tempnam(string $directory, string $prefix):false {

            # Fail before any route bytes are staged
            return false;

        }

        # Leave other operations unchanged
        break;

    # Simulate an interrupted write
    case "/browser/cache-write":

        /**
         * Write Partial Route Data
         *
         * @param string $filename Temporary route file
         * @param string $data Complete table
         * @return int|false
         */
        function file_put_contents(string $filename, string $data):int|false {

            # Stage only the first byte
            $result = \file_put_contents($filename, substr($data, 0, 1));

            # Return the actual short count
            return $result;

        }

        # Leave other operations unchanged
        break;

    # Simulate a filesystem refusing permission changes
    case "/browser/cache-permissions":

        /**
         * Reject File Mode
         *
         * @param string $filename Staged route table
         * @param int $permissions Requested mode
         * @return false
         */
        function chmod(string $filename, int $permissions):false {

            # Refuse the requested mode
            return false;

        }

        # Leave other operations unchanged
        break;

}
