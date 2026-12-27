<?php declare(strict_types=1);
/**
 * Request Input
 *
 * Simulate bounded HTTP streams and temporary storage failures in isolated tests.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace CrazyPHP\Library\Http;

/**
 * Request Input
 *
 * Keep per-request inputs local to a single PHPUnit child process.
 */
final class RequestInput {

    /** Public Parameters
     ******************************************************
     */

    /** @var string|false HTTP body or a read failure */
    public static string|false $body = "";

    /** @var bool Simulate a full temporary volume */
    public static bool $storageAvailable = true;

}

/**
 * Read Request Limits
 *
 * Set small deterministic limits without changing system PHP settings.
 *
 * @param string $key Requested setting
 * @return string|false Local fixture limit or original setting
 */
function ini_get(string $key):string|false {

    # Select limits that can be tested independently
    $result = match($key){
        "post_max_size"               =>  "1K",
        "upload_max_filesize"         =>  "10",
        "max_file_uploads"            =>  "1",
        "max_input_vars"              =>  "2",
        "max_multipart_body_parts"    =>  "3",
        default                       =>  \ini_get($key)
    };

    # Return result
    return $result;

}

/**
 * Read Input Stream
 *
 * @param string $path Stream URI
 * @param bool $includePath Whether to check the PHP include path
 * @param mixed $context Stream context
 * @param int $offset First byte to read
 * @param int $length Maximum number of bytes
 * @return string|false Bounded body data
 */
function file_get_contents(string $path, bool $includePath, mixed $context, int $offset, int $length):string|false {

    # Preserve the read failure sentinel
    $result = false;

    # Apply the requested byte range to the fixture body
    if($path === "php://input" && RequestInput::$body !== false)

        # Bound the read
        $result = substr(RequestInput::$body, $offset, $length);

    # Return result
    return $result;

}

/**
 * Open Temporary Upload Storage
 *
 * Simulate a missing volume or a read-only stream.
 *
 * @return resource|false Temporary storage handle
 */
function tmpfile(){

    # Use a memory stream that cannot accept writes
    $result = RequestInput::$storageAvailable ? fopen("php://memory", "rb") : false;

    # Return result
    return $result;

}
