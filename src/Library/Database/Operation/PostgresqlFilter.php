<?php declare(strict_types=1);
/**
 * PostgreSQL Filters
 *
 * Use PostgreSQL quoting for filters, relation subqueries and sorting.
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
use CrazyPHP\Library\Database\Operation\PostgresqlOperation;

/**
 * PostgreSQL Filters
 *
 * Use PostgreSQL quoting for filters, relation subqueries and sorting.
 */
class PostgresqlFilter extends SqlFilter {

    /** Protected Constants
     ******************************************************
     */

    /** @var class-string<PostgresqlOperation> PostgreSQL predicate parser */
    protected const OPERATION = PostgresqlOperation::class;
}
