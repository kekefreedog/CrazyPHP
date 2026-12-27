<?php declare(strict_types=1);
/**
 * Test Mongodb Exception
 *
 * Test the standard MongoDB exception constructor
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace Tests\Exception;

/**
 * Dependances
 */
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Exception\MongodbException;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;
use RuntimeException;

/**
 * Mongodb Exception Test
 *
 * Test the standard MongoDB exception constructor
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class MongodbExceptionTest extends TestCase{

    /** Public method | Preparation
     ******************************************************
     */

    /**
     * Set Up Before Class
     *
     * This method is called before the first test of this test class is run.
     *
     * @return void
     */
    public static function setUpBeforeClass():void {

        # Setup env
        Env::set([
            "phpunit_test"    =>  true,
        ]);

    }


    /**
     * Tear Down After Class
     *
     * This method is called after the last test of this test class is run.
     *
     * @return void
     */
    public static function tearDownAfterClass():void {

        # Reset env
        Env::reset();

    }

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Standard Exception Constructor
     *
     * Regression coverage for inherited property types and constructor compatibility.
     *
     * @return void
     */
    public function testPreservesStandardExceptionConstructor():void {

        # Set previous exception
        $previous = new RuntimeException("Previous failure");

        # Create exception with the standard third argument
        $exception = new MongodbException("Database setup failed", 255, $previous);

        # Assert message
        $this->assertSame("Database setup failed", $exception->getMessage());
        
        # Assert get code
        $this->assertSame(255, $exception->getCode());
        
        # Assert get previous
        $this->assertSame($previous, $exception->getPrevious());

    }

    /**
     * Test Database Setup Exception
     *
     * Match the two-argument constructor used by Docker database setup.
     *
     * @return void
     */
    public function testDatabaseSetupException():void {

        # Create exception without a previous exception
        $exception = new MongodbException("Database setup failed", 255);

        # Assert get message
        $this->assertSame("Database setup failed", $exception->getMessage());
        
        # Assert get code
        $this->assertSame(255, $exception->getCode());
        
        # Assert get previous
        $this->assertNull($exception->getPrevious());

    }

    /**
     * Test Terminal Diagnostic
     *
     * Verify the setup hint and termination behavior for each code.
     *
     * @param int $code Reported error code
     * @param bool $stops Whether the terminal command should stop
     * @return void
     */
    #[TestWith([
        255,
        true
    ])]
    #[TestWith([
        42,
        false
    ])]
    public function testTerminalDiagnostic(int $code, bool $stops):void {

        # Capture the actual command output
        $output = $this->_terminalOutput($code);

        # Show the numeric code
        $this->assertStringContainsString("Code Error : ".$code, $output);

        # Preserve the diagnostic
        $this->assertStringContainsString("Database setup failed", $output);

        # Limit the retry hint to the setup error
        $this->assertSame($stops, str_contains($output, "docker compose up -d"));

        # Confirm whether the caller resumed after the diagnostic
        $this->assertSame(!$stops, str_contains($output, "continued"));

    }

    /** Private Methods
     ******************************************************
     */

    /**
     * Terminal Output
     *
     * Run the CLI in isolation so exit cannot terminate PHPUnit.
     *
     * @param int $code MongoDB setup code
     * @return string Terminal transcript
     */
    private function _terminalOutput(int $code):string {

        # Locate the framework
        $root = dirname(__DIR__, 2);

        # Select the current PHP binary
        $command = [
            PHP_BINARY
        ];

        # Inherit the normal CLI environment outside coverage runs
        $environment = null;

        # Inspect the test coverage driver
        $runner = CodeCoverage::instance();

        # Reuse the CLI shutdown collector when measuring coverage
        if($runner->isActive() && $runner->codeCoverage()->driverIsPcov()){

            # Allocate an automatically removed report
            $report = tmpfile();

            # Require a usable stream
            $this->assertIsResource($report);

            # Share the report only with the child
            $environment["CRAZY_CLI_REPORT"] = stream_get_meta_data($report)["uri"];

            # Preserve custom PCOV installation paths
            if(getenv("PHP_INI_SCAN_DIR") !== false)

                # Load the same PHP extensions as the parent
                $environment["PHP_INI_SCAN_DIR"] = getenv("PHP_INI_SCAN_DIR");

            # Measure framework code until the child exits
            array_push(
                $command,
                "-d",
                "pcov.directory=".$root."/src",
                "-d",
                "auto_prepend_file=".$root."/tests/Library/Cli/collect.php"
            );

        }

        # Capture both terminal streams without invoking a shell
        $process = proc_open(
            [
                ...$command,
                __DIR__."/fixtures/mongo-terminal.php",
                (string) $code
            ],
            [
                1    =>  [
                    "pipe",
                    "w"
                ],
                2    =>  [
                    "redirect",
                    1
                ]
            ],
            $pipes,
            $root,
            $environment
        );

        # Require a running process
        $this->assertIsResource($process);

        # Read the complete transcript
        $result = stream_get_contents($pipes[1]);

        # Close the output pipe
        fclose($pipes[1]);

        # Wait for the shutdown collector
        $status = proc_close($process);

        # Require a readable transcript
        $this->assertIsString($result);

        # Require a clean exit
        $this->assertSame(0, $status, $result);

        # Attribute executed source lines to this test
        if(isset($report)){

            # Decode the captured execution counts
            $lines = json_decode(stream_get_contents($report), true, flags: JSON_THROW_ON_ERROR);

            # Release the temporary file
            fclose($report);

            # Verify that the collector observed the exception
            $this->assertContains(1, $lines[$root."/src/Exception/MongodbException.php"] ?? []);

            # Merge the recorded lines using the active source filters
            $runner
                ->codeCoverage()
                ->append(RawCodeCoverageData::fromXdebugWithoutPathCoverage($lines))
            ;

        }

        # Return the terminal output
        return $result;

    }

}
