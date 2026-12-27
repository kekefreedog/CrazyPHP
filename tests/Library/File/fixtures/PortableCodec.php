<?php declare(strict_types=1);
/**
 * Portable Codec Environment
 *
 * Exercise the installed Composer codec on machines with native MessagePack support.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace CrazyPHP\Library\File;

/**
 * Check Optional Codec Functions
 *
 * @param string $name Function requested by the document handler
 * @return bool Availability without the optional extensions
 */
function function_exists(string $name):bool {

    # Select the PHP implementation without gzip support
    $result = !in_array($name, [
        "msgpack_pack",
        "msgpack_unpack",
        "gzdecode",
        "gzencode"
    ], true) && \function_exists($name);

    # Return the availability flag
    return $result;

}
