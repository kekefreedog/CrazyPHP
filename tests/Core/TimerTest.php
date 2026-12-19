<?php declare(strict_types=1);
/**
 * Timer Test
 *
 * Exercise timer lifecycle commands without starting a background service.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Core;

/**
 * Dependances
 */
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use Tests\Library\Cli\WorkerRecorder;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Core\Timer;
use Workerman\Worker;

/**
 * Timer Test
 *
 * Exercise timer lifecycle commands without starting a background service.
 */
final class TimerTest extends TestCase {

    /** Public Methods
     ******************************************************
     */

    /**
     * Test Service Lifecycle
     *
     * Verify the order of start, restart and shutdown requests in a separate process.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testServiceLifecycle():void {

        # Load the same recorder used by the CLI tests
        require_once dirname(__DIR__)."/Library/Cli/WorkerRecorder.php";

        # Substitute the optional Workerman dependency in this process only
        $this->assertTrue(class_alias(WorkerRecorder::class, Worker::class));

        # Require one command for each lifecycle operation
        $this->expectOutputString("socket:start".PHP_EOL."socket:restart".PHP_EOL."socket:stop".PHP_EOL);

        # Initialize the timer
        $timer = new Timer();

        # Start the worker
        $timer->run();

        # Request a restart
        $timer->restart();

        # Stop the worker
        $timer->stop();

    }

}
