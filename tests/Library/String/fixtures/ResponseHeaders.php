<?php declare(strict_types=1);
/**
 * Response Headers
 *
 * Simulate a response without a valid HTTP status line in an isolated process.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace CrazyPHP\Library\String;

/**
 * Read Response Headers
 *
 * @param string $url Requested URL
 * @return string[]
 */
function get_headers(string $url):array {

    # Include a status-like value and the requested location
    $result = [
        "X-Status: HTTP/1.1 200 OK",
        "Location: ".$url
    ];

    # Return result
    return $result;

}
