<?php declare(strict_types=1);
/**
 * Crazy Exception Test
 *
 * Verify diagnostic messages and chained framework exceptions.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Exception;

/**
 * Dependances
 */
use CrazyPHP\Exception\CrazyException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Crazy Exception Test
 *
 * Verify diagnostic messages and chained framework exceptions.
 */
class CrazyExceptionTest extends TestCase {

    /** Public Methods
     ******************************************************
     */

    /**
     * Exception Chain
     *
     * Preserve the status, diagnostic and original failure.
     *
     * @return void
     */
    public function testExceptionChain():void {

        # Capture the underlying failure
        $previous = new RuntimeException("Connection unavailable");

        # Build the application exception
        $exception = new CrazyException("Service unavailable", 503, previous: $previous);

        # Preserve the diagnostic
        $this->assertSame("Service unavailable", $exception->getMessage());

        # Preserve the HTTP status
        $this->assertSame(503, $exception->getCode());

        # Preserve the original failure
        $this->assertSame($previous, $exception->getPrevious());

    }

    /**
     * Missing Message
     *
     * Report the exception class when no diagnostic was provided.
     *
     * @return void
     */
    public function testMissingMessage():void {

        # Require a framework exception
        $this->expectException(CrazyException::class);

        # Check the fallback diagnostic
        $this->expectExceptionMessage("Unknown ".CrazyException::class);

        # Omit the message
        new CrazyException();

    }

}
