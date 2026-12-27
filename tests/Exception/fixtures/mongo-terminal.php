<?php declare(strict_types=1);
/**
 * MongoDB Terminal Fixture
 *
 * Exercise terminal output and process termination without connecting to a database.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
use CrazyPHP\Exception\MongodbException;

# Load the framework in the child process
require dirname(__DIR__, 3)."/vendor/autoload.php";

# Report the supplied setup error
(new MongodbException("Database setup failed", (int) $argv[1]))->getMessageForTerminal();

# Identify codes that return control to the caller
echo "continued".PHP_EOL;
