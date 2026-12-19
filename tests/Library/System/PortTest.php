<?php declare(strict_types=1);
/**
 * Port Test
 *
 * Check TCP availability with disposable loopback sockets.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\System;

/**
 * Dependances
 */
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\Internet\Internet;
use CrazyPHP\Library\System\Port;
use PHPUnit\Framework\TestCase;

/**
 * Port Test
 *
 * Check TCP availability with disposable loopback sockets.
 */
final class PortTest extends TestCase {

    /** Public Methods
     ******************************************************
     */

    /**
     * Test Local Connectivity
     *
     * Keep the selected port reserved throughout the test to avoid races with other processes.
     *
     * @param bool $listening Whether the socket accepts connections
     * @return void
     */
    #[TestWith([
        true
    ])]
    #[TestWith([
        false
    ])]
    public function testLocalConnectivity(bool $listening):void {

        # Bind both fixtures but listen only in the positive case
        $flags = STREAM_SERVER_BIND | ($listening ? STREAM_SERVER_LISTEN : 0);

        # Request an unused port on the loopback interface
        $socket = stream_socket_server("tcp://127.0.0.1:0", flags: $flags);

        # Require a bound socket
        $this->assertIsResource($socket);

        # Release the port even when an assertion fails
        try{

            # Read the address assigned by the operating system
            $address = stream_socket_get_name($socket, false);

            # Require a valid endpoint
            $this->assertIsString($address);

            # Extract the assigned port
            $port = (int) explode(":", $address)[1];

            # Check the localhost alias
            $this->assertSame($listening, Port::isTaken(port: $port));

            # Check the explicit address
            $this->assertSame($listening, Port::isTaken("127.0.0.1", $port));

            # Exercise the connectivity helper without an external request
            $this->assertSame($listening, Internet::isConnected("127.0.0.1", $port));

        }finally{

            # Release the reserved port
            fclose($socket);

        }

    }

}
