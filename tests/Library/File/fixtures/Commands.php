<?php declare(strict_types=1);
/**
 * Command Fixtures
 *
 * Capture host, Compose and package manager commands in isolated test processes.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\File\Fixtures;

/**
 * Command Recorder
 *
 * Hold process-local output and status for the simulated shell.
 */
final class Commands {

    /** Public Static Parameters
     ******************************************************
     */

    /** @var string[] $calls Captured command lines */
    public static array $calls = [];

    /** @var int $status Simulated shell status */
    public static int $status = 0;

    /** @var string $output Simulated process output */
    public static string $output = "";

}

namespace CrazyPHP\Library\Cli;

/**
 * Dependencies
 */
use Tests\Library\File\Fixtures\Commands;

/**
 * Capture CLI Execution
 *
 * @param string $command Shell command
 * @param array|null $output Output lines
 * @param mixed $status Exit status
 * @return string Last output line
 */
function exec(string $command, ?array &$output, mixed &$status):string {

    # Record the exact command without launching a process
    Commands::$calls[] = $command;

    # Prepare the final line
    $result = Commands::$output;

    # Supply the output to the calling command runner
    $output = [
        $result
    ];

    # Return the configured exit code by reference
    $status = Commands::$status;

    # Return the final line
    return $result;

}

namespace CrazyPHP\Library\File;

/**
 * Capture Compose Shutdown
 *
 * @param string $command Compose command
 * @param array|null $output Output lines
 * @param mixed $status Exit status
 * @return void
 */
function exec(string $command, ?array &$output, mixed &$status):void {

    # Record direct shutdown calls through the same fixture
    \CrazyPHP\Library\Cli\exec($command, $output, $status);

}

namespace CrazyPHP\Library\System;

/**
 * Dependencies
 */
use Tests\Library\File\Fixtures\Commands;

/**
 * Capture Host Management
 *
 * @param string $command Hosts update
 * @param array|null $output Output lines
 * @param mixed $status Exit status
 * @return void
 */
function exec(string $command, ?array &$output, mixed &$status):void {

    # Record host operations without touching the actual hosts file
    \CrazyPHP\Library\Cli\exec($command, $output, $status);

}

/**
 * Simulate CPU Inspection
 *
 * @param string $command Platform-specific processor count query
 * @return string Simulated processor count
 */
function shell_exec(string $command):string {

    # Save the selected utility
    Commands::$calls[] = $command;

    # Prepare the platform response
    $result = Commands::$output;

    # Return the response
    return $result;

}
