<?php declare(strict_types=1);
/**
 * End-to-end Step
 *
 * Run one generator in its own process, as `bin/CrazyCommand` and `bin/CrazyDocker` do after the
 * wizard: `php step.php <create|docker> <application directory> <options json> [coverage file]`.
 *
 * The library's own autoloader is used so the step also runs when the project requires a newer
 * PHP than the local interpreter (Composer's platform check would reject the project autoloader).
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

# Hide dependency deprecations, like the CLI entrypoints
error_reporting(E_ALL & ~E_DEPRECATED);

# Read the optional line coverage destination supplied by the workspace
$report = $argv[4] ?? null;

# Start before the autoloader can load framework code
if($report !== null)

    # Measure only this generator process
    \pcov\start();

# Load the library under test
require dirname(__DIR__, 3)."/vendor/autoload.php";

/**
 * Dependencies
 */
use CrazyPHP\Model\Docker\Install;
use CrazyPHP\Library\Cli\Runtime;
use CrazyPHP\Model\App\Create;
use CrazyPHP\Model\Env;

# Read arguments
[, $step, $root, $json] = $argv + [
    null,
    null,
    null,
    "{}"
];

# Run tools from the application directory, like the CLI
chdir($root);

# Define env constants like the CLI entrypoints
Env::set([
    "app_root"         =>  getcwd(),
    "crazyphp_root"    =>  getcwd()."/vendor/kzarshenas/crazyphp",
]);

# Use the same confirmation bypass as the CLI's --yes option
Runtime::$assumeYes = true;
$runtime = new Runtime();

# Decode the wizard answers
$options = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

# Build the generator
$instance = match($step){
    "create"    => new Create([
        "application"    =>  $options
    ], $runtime),
    "docker"    => new Install($options, $runtime),
    default     => throw new InvalidArgumentException("Unknown step \"$step\"."),
};

# Execute the storyline step by step, as the CLI does
foreach($instance->getStoryline() as $action){

    # Log the step
    echo "[e2e] $step: $action".PHP_EOL;

    # Run the step
    $instance->{$action}();

}

# Export line data only after every generator action has succeeded
if($report !== null){

    # Stop measuring before writing the report
    \pcov\stop();

    # Read the line map for the framework checkout
    $lines = \pcov\collect();

    # Locate the generator even when the application uses a Composer symlink
    $generator = (new ReflectionClass($instance))->getFileName();

    # Require at least one executed statement from the generator itself
    if(!in_array(1, $lines[$generator] ?? [], true))

        # Reject empty reports or an incorrect PCOV source directory
        throw new RuntimeException("No generator coverage recorded for $step.");

    # Preserve PCOV's file paths and line numbers for PHPUnit
    $coverage = json_encode($lines, JSON_THROW_ON_ERROR);

    # Require the entire report to reach the parent process
    if(file_put_contents($report, $coverage) !== strlen($coverage))

        # Reject a partial report
        throw new RuntimeException("Could not write generator coverage for $step.");

}

# Log success
echo "[e2e] $step: done".PHP_EOL;
