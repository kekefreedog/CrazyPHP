<?php declare(strict_types=1);
/**
 * Form
 *
 * Useful class for manipulate form
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace CrazyPHP\Library\Form;

/**
 * Dependances
 */
use CrazyPHP\Exception\CrazyException;

/**
 * Query
 *
 * Useful class for manipulate query from request
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class Query {

    /** Public Static Methods
     ******************************************************
     */

    /**
     * Get
     * 
     * Get query parameters
     *
     * @return array
     */
    public static function get():array {

        # Set result
        $result = $_GET;

        # Return result
        return $result;

    }

    /**
     * Canonical Filter Query
     *
     * Repair one extra layer of URL encoding on selected filters after PHP
     * has parsed a GET request. Ordinary fields take precedence on conflicts.
     *
     * @param array $parameters Parsed query parameters
     * @param string[] $groups Form identifiers eligible for correction
     * @return string|null Query without a leading question mark, or null when unchanged
     */
    public static function canonicalFilterQuery(array $parameters, array $groups):?string {

        # Leave ordinary links and explicitly cleared forms alone
        $result = null;

        # Collect repaired fields separately from regular parameters
        $filters = [];

        # Inspect only the top-level names left by the first decoding pass
        foreach($parameters as $key => $value){

            # Accept a single field or one indexed operand from an allowed form
            if(
                is_string($key) &&
                is_string($value) &&
                str_starts_with($key, "filters%") &&
                preg_match('/^filters\[(\w+)\]\[([\w.-]+)\](?:\[(\d+)\])?$/D', rawurldecode($key), $match) &&
                in_array($match[1], $groups, true)
            ){

                # Keep the form and field names separate from their value
                [, $group, $field] = $match;

                # Preserve the explicit indexes of comparison operators and operands
                if(isset($match[3])){

                    # Follow PHP's handling of an indexed field after a scalar
                    if(!is_array($filters[$group][$field] ?? []))

                        # Start a new list for the indexed values
                        $filters[$group][$field] = [];

                    # Decode only the operand so delimiters remain part of the value
                    $filters[$group][$field][$match[3]] = urldecode($value);

                }else{

                    # Restore a scalar control
                    $filters[$group][$field] = urldecode($value);

                }

                # Drop the obsolete key from the local copy
                unset($parameters[$key]);

            }

        }

        # Rebuild the query only when at least one field was repaired
        if($filters){

            # Prefer ordinary values without emitting duplicate keys
            $canonical = array_replace_recursive([
                "filters"    =>  $filters
            ], $parameters);

            # Encode keys and values individually for a query-only URL
            $result = http_build_query($canonical, "", "&", PHP_QUERY_RFC3986);

        }

        # Return result
        return $result;

    }

    /**
     * Get For Filters
     * 
     * Get query parameters for controller filters
     * 
     * @return array
     */
    public static function getForFilters():array {

        # Set result
        $result = [
            0    =>  $_GET["filters"] ?? $_GET["filter"] ?? null,    # Filters
            1    =>  $_GET["sort"] ?? $_GET["sorting"] ?? "asc",     # Sort
            2    =>  $_GET["group"] ?? $_GET["grouping"] ?? null,    # Group
            3    =>  $_GET["option"] ?? $_GET["options"] ?? null,    # Option
        ];

        # Check 0 is array or null
        if(!is_array($result[0]) || is_null($result[0]))

            # Set filter
            $result[0] = null;

        # Return result
        return $result;

    }

    /**
     * Get For Id
     * 
     * Get query parameters for controller id
     * 
     * @return array
     */
    public static function getForId():array {

        # Set result
        $result = [
            0    =>  $_GET["option"] ?? $_GET["options"] ?? null,    # Option
        ];

        # Return result
        return $result;

    }

    /**
     * Get For Filters From Array
     * 
     * Get query parameters for controller filters from array given
     * 
     * @return array
     */
    public static function getForFiltersFromArray(array $array = []):array {

        # Set result
        $result = [
            0    =>  $array["filters"] ?? $array["filter"] ?? null,    # Filters
            1    =>  $array["sort"] ?? $array["sorting"] ?? "asc",     # Sort
            2    =>  $array["group"] ?? $array["grouping"] ?? null,    # Group
            3    =>  $array["option"] ?? $array["options"] ?? null,    # Option
        ];

        # Return result
        return $result;

    }

    /**
     * Get Arguments
     * 
     * Get specific arguments for Router... request
     * 
     * @return array
     */
    public static function getArguments():array {

        # Set result
        $result = [];

        # Get options
        $options = $_GET["option"] ?? $_GET["options"] ?? [];

        # Get arguments
        $result = $options["argument"] ?? $options["arguments"] ?? $result;

        # Check result if array
        if(!is_array($result))

            # New error
            throw new CrazyException(
                "Given options.arguments must be an collection / array", 
                500,
                [
                    "custom_code"    =>  "query-001",
                ]
            );

        # Return result
        return $result;

    }

    /** Public Constants
     ******************************************************
     */

    /** @var array FILTERS_NAMES */
    public const FILTERS_NAMES = [
        "filters",
        "filter"
    ];

    /** @var array SORT_NAMES */
    public const SORT_NAMES = [
        "sort",
        "sorting"
    ];

    /** @var array GROUP_NAMES */
    public const GROUP_NAMES = [
        "group",
        "grouping"
    ];

    /** @var array OPTIONS_NAMES */
    public const OPTIONS_NAMES = [
        "option",
        "options"
    ];

}
