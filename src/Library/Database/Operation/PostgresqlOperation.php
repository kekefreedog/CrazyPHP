<?php declare(strict_types=1);
/**
 * PostgreSQL Operations
 *
 * Compile bound comparisons using case-sensitive PostgreSQL identifiers.
 *
 * PHP version 8.5
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2026 Kévin Zarshenas
 */
namespace CrazyPHP\Library\Database\Operation;

/**
 * Dependances
 */
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\Config;

/**
 * PostgreSQL Operations
 *
 * Compile bound comparisons using case-sensitive PostgreSQL identifiers.
 */
class PostgresqlOperation extends SqlOperation {

    /** Public Static Methods
     ******************************************************
     */

    /**
     * Resolve A Related Model Table
     *
     * @param string $entity Related model name
     * @return string
     */
    public static function relatedTable(string $entity):string {

        # Validate the model name before consulting configuration
        $result = self::identifier($entity);

        # Resolve explicit table names without instantiating recursive model drivers
        $models = array_column(Config::getValueOrDefault("Model", []), "driver", "name");

        # Preserve the configured spelling for foreign keys and relation filters
        if(isset($models[$entity]["arguments"]["table"])){

            # Validate the mapped table separately
            $result = self::identifier($models[$entity]["arguments"]["table"]);

        }

        # Return result
        return $result;

    }

    /**
     * Quote Identifier
     *
     * Validate model names before PostgreSQL can truncate them.
     *
     * @param mixed $input Field, table or alias
     * @param bool $qualified Allow one table or alias prefix
     * @return string
     */
    public static function identifier(mixed $input, bool $qualified = false):string {

        # Prepare result
        $result = "";

        # Apply the shared SQL identifier grammar
        parent::identifier($input, $qualified);

        # Split qualified identifiers before checking their length
        $parts = explode(".", $input);

        # Reject names exceeding PostgreSQL's standard identifier limit
        if(max(array_map("strlen", $parts)) > 63){

            # Prevent two long names from resolving to the same column
            throw new CrazyException("PostgreSQL identifiers cannot exceed 63 bytes.", 400);

        }

        # Quote each component separately
        $result = "\"".implode("\".\"", $parts)."\"";

        # Return result
        return $result;

    }
}
