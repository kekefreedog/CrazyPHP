<?php declare(strict_types=1);
/**
 * Worker Recorder
 *
 * Observe service lifecycle commands without starting a process or binding a socket.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Cli;

/**
 * Worker Recorder
 *
 * Observe service lifecycle commands without starting a process or binding a socket.
 */
final class WorkerRecorder {

    /** @var string Requested command */
    public static string $command = "";

    /** @var int Number of workers */
    public int $count = 0;

    /** @var callable Callback for new connections */
    public $onConnect;

    /** @var callable Message handler */
    public $onMessage;

    /** @var callable Disconnect handler */
    public $onClose;

    /**
     * Record the requested WebSocket command.
     *
     * @return void
     */
    public static function runAll():void {

        # Record the operation selected by the framework
        echo "socket:".self::$command.PHP_EOL;

    }

    /**
     * Record a WebSocket shutdown.
     *
     * @return void
     */
    public static function stopAll():void {

        # Record the shutdown request
        echo "socket:stop".PHP_EOL;

    }

    /**
     * Record an application worker start.
     *
     * @return void
     */
    public function run():void {

        # Signal worker startup
        echo "worker:start".PHP_EOL;

    }

    /**
     * Record an application worker stop.
     *
     * @return void
     */
    public function stop():void {

        # Signal worker shutdown
        echo "worker:stop".PHP_EOL;

    }

}
