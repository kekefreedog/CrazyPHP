<?php declare(strict_types=1);
/**
 * CLI Test Coverage
 *
 * Measure the CLI entrypoint until it exits, including canceled commands.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

# Keep the destination private to the instrumented entrypoint
$destination = getenv("CRAZY_CLI_REPORT");

# Collect only when PHPUnit provided a destination
if($destination){

    # Begin before the entrypoint chooses a runtime
    \pcov\start();

    # Capture lines even when the CLI terminates with exit()
    register_shutdown_function(static function() use($destination):void {

        # Freeze the line map before exporting it
        \pcov\stop();

        # Preserve the file names and execution counts for PHPUnit
        file_put_contents($destination, json_encode(\pcov\collect(), JSON_THROW_ON_ERROR));

    });

}
