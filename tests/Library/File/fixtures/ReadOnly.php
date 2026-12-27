<?php declare(strict_types=1);
/**
 * Read-Only Storage
 *
 * Simulate denied filesystem operations in a separate process, including on root runners.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace CrazyPHP\Library\File;

/**
 * Reject Directory Creation Checks
 *
 * @param string $path Directory under test
 * @return bool Whether the folder is writable
 */
function is_writable(string $path):bool {

    # Simulate a read-only mount
    $result = false;

    # Return the write permission
    return $result;

}

/**
 * Reject File Writes
 *
 * @param string $path Target document
 * @param mixed $content Data to write
 * @return false Write failure
 */
function file_put_contents(string $path, mixed $content):false {

    # Simulate a storage failure
    $result = false;

    # Return the failure
    return $result;

}

/**
 * Reject File Removal
 *
 * @param string $path Target file
 * @return bool Whether removal succeeded
 */
function unlink(string $path):bool {

    # Keep fixture cleanup available outside of the protected target
    $result = basename($path) !== "locked.txt" && \unlink($path);

    # Return the failure
    return $result;

}

/**
 * Reject Directory Removal
 *
 * @param string $path Target directory
 * @return bool Whether removal succeeded
 */
function rmdir(string $path):bool {

    # Keep fixture cleanup available outside of the protected target
    $result = basename($path) !== "locked" && \rmdir($path);

    # Return the failure
    return $result;

}
