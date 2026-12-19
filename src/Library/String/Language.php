<?php declare(strict_types=1);
/**
 * String
 *
 * Usefull class for manipulate strings
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace CrazyPHP\Library\String;

/**
 * Dependances
 */
use CrazyPHP\Library\File\Header;

/**
 * Language
 *
 * Methods for manipulate language
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class Language {

    /** Public static methods
     ******************************************************
     */

    /**
     * Get
     * 
     * Get language
     * 
     * @param bool $shortResponse 
     * @return string
     */
    public static function get(bool $shortResponse = true):string {

        # Keep the application default when no concrete language is requested
        $result = $shortResponse ? "en" : "en-US";

        # Ignore languages explicitly excluded by the browser
        $best = 0.0;

        # Read the available language ranges
        $header = Header::getValue("Accept-Language") ?? "";

        # Preserve the browser's order for equally preferred languages
        foreach(explode(",", $header) as $range){

            # Skip wildcards and malformed preferences
            if(!preg_match('/^([a-z]{1,8}(?:-[a-z0-9]{1,8})*)(?:\s*;\s*q=(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?$/iD', trim($range), $match))

                # Continue with the next language
                continue;

            # The default weight is one
            $weight = (float) ($match[2] ?? 1);

            # Replace only a lower preference
            if($weight > $best){

                # Retain the winning preference
                $best = $weight;

                # Derive the short form from the same language tag
                $result = $shortResponse ? strtolower(explode("-", $match[1], 2)[0]) : $match[1];

            }

        }

        # Return result
        return $result;

    }

}
