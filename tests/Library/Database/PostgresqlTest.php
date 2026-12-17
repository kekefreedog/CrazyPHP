<?php declare(strict_types=1);
/**
 * PostgreSQL Driver Tests
 *
 * Check SQL generation and connection settings without a running database.
 *
 * PHP version 8.5
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2026 Kévin Zarshenas
 */
namespace Tests\Library\Database;

/**
 * Dependances
 */
use CrazyPHP\Library\Database\Operation\PostgresqlOperation;
use CrazyPHP\Library\Database\Operation\PostgresqlFilter;
use CrazyPHP\Library\Database\Driver\Postgresql;
use CrazyPHP\Exception\CrazyException;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * PostgreSQL Driver Tests
 *
 * Check SQL generation and connection settings without a running database.
 */
class PostgresqlTest extends TestCase {

    /** Public Methods | Tests
     ******************************************************
     */

    /**
     * Test Native Connection Arguments
     *
     * @return void
     */
    public function testConnectionArguments():void {

        # Prepare a Docker service endpoint
        $arguments = Postgresql::getConnectionArray([
            "host"        =>  "postgresql",
            "database"    =>  "crazy_db",
            "login"       =>  "crazyuser",
            "password"    =>  "test;password"
        ]);

        # Verify the PostgreSQL DSN
        $this->assertSame("pgsql:host=postgresql;port=5432;dbname=crazy_db", $arguments[0]);

        # Keep credentials separate
        $this->assertSame("crazyuser", $arguments[1]);

        # Preserve the complete password
        $this->assertSame("test;password", $arguments[2]);

        # Require native prepared statements
        $this->assertFalse($arguments[3][PDO::ATTR_EMULATE_PREPARES]);

    }

    /**
     * Test Invalid Database Options
     *
     * @return void
     */
    public function testInvalidDatabase():void {

        # Reject embedded DSN fields
        $this->expectException(CrazyException::class);

        # Attempt to override the endpoint
        Postgresql::getConnectionArray([
            "database"    =>  "crazy_db;host=other"
        ]);

    }

    /**
     * Test Bound PostgreSQL Predicates
     *
     * @return void
     */
    public function testPredicates():void {

        # Preserve literal quotes and SQL punctuation
        $literal = "O'Brien' OR 1 = 1 --";

        # Compile column comparisons and literal operands
        $where = PostgresqlFilter::where(
            [
                "name"        =>  $literal,
                "other"       =>  "=name",
                "score"       =>  ">=5",
                "nullable"    =>  null,
                "active"      =>  false
            ],
            "Project"
        );

        # Verify PostgreSQL quotes throughout the expression
        $this->assertSame(
            ' WHERE "a"."name" = ? AND "a"."other" = "name" AND "a"."score" >= ?'
                .' AND "a"."nullable" IS NULL AND "a"."active" = ?',
            $where["sql"]
        );

        # Verify positional bindings
        $this->assertSame(
            [
                $literal,
                5.0,
                false
            ],
            $where["parameters"]
        );

        # Preserve qualified column references
        $this->assertSame('"Project"."name"', PostgresqlOperation::identifier("Project.name", true));

        # Check sort direction
        $this->assertSame('"a"."name" DESC', PostgresqlFilter::order("-name", "a"));

    }

    /**
     * Test Invalid Sort Expressions
     *
     * @return void
     */
    public function testInvalidSort():void {

        # Require an identifier error
        $this->expectException(CrazyException::class);

        # Reject SQL expressions in model sort fields
        PostgresqlFilter::order("name DESC");

    }

    /**
     * Test Overlong Identifiers
     *
     * @return void
     */
    public function testOverlongIdentifier():void {

        # Require a client error
        $this->expectExceptionCode(400);

        # Prevent implicit identifier truncation
        PostgresqlOperation::identifier(str_repeat("a", 64));

    }
}
