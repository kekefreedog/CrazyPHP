<?php declare(strict_types=1);
/**
 * Runtime Tests
 *
 * Verify local execution and explicit confirmation without starting containers.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Cli;

/**
 * Dependencies
 */
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\Cli\Command;
use CrazyPHP\Library\Cli\Runtime;
use PHPUnit\Runner\CodeCoverage;
use splitbrain\phpcli\Options;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Cli\Core;
use CrazyPHP\Model\Env;

/**
 * Runtime Test
 *
 * Exercise command construction and real subprocess exit statuses.
 */
class RuntimeTest extends TestCase {

    /** @var string $_root Temporary project with spaces in its path */
    private string $_root;

    /**
     * Set Up
     *
     * @return void
     */
    protected function setUp():void {

        # Create a separate application root for each test
        $this->_root = sys_get_temp_dir()."/crazy runtime ".bin2hex(random_bytes(5));

        # Create the test directory
        mkdir($this->_root);

        # Configure the runtime's host mounts
        Env::set([
            "app_root"         =>  $this->_root,
            "crazyphp_root"    =>  dirname(__DIR__, 3)
        ]);

    }

    /**
     * Tear Down
     *
     * @return void
     */
    protected function tearDown():void {

        # Remove this test's fixture only
        File::removeAll($this->_root);

        # Reset explicit unattended mode
        Runtime::$assumeYes = false;

        # Reset application environment state
        Env::reset();

    }

    /**
     * Test Command Registration
     *
     * Parse a custom option and an argument registered for a single command.
     *
     * @return void
     */
    public function testCommandRegistration():void {

        # Supply application metadata for the CLI help screen
        file_put_contents($this->_root."/composer.json", '{"description":"Example application"}');

        # Register a command with a scalar command name on its required argument
        file_put_contents($this->_root."/commands.yml", <<<'YAML'
CliRegister:
  Example:
    - { type: option, long: preview, short: p, help: Preview changes }
    - { type: command, long: show, help: Show a report }
    - { type: argument, command: show, long: report, help: Report name }
YAML
        );

        # Preserve PHPUnit's arguments
        $arguments = $GLOBALS["argv"];

        # Preserve the script name used by the runner
        $script = $_SERVER["SCRIPT_NAME"];

        # Limit the temporary command line to this test
        try{

            # Select the registered script
            $_SERVER["SCRIPT_NAME"] = "Example.php";

            # Invoke the command with its short option
            $GLOBALS["argv"] = [
                "Example.php",
                "-p",
                "show",
                "Quarterly"
            ];

            # Exercise the actual parser without running the command
            $options = new Options();

            # Register this application's local commands
            (new ExampleCli(false))->setup($options);

            # Resolve the selected command and its arguments
            $options->parseOptions();

            # Verify the option alias
            self::assertTrue($options->getOpt("preview"));

            # Select the expected command
            self::assertSame("show", $options->getCmd());

            # Retain the single registered argument
            self::assertSame([
                "Quarterly"
            ], $options->getArgs());

        }finally{

            # Restore the original arguments
            $GLOBALS["argv"] = $arguments;

            # Restore the active script
            $_SERVER["SCRIPT_NAME"] = $script;

        }

    }

    /**
     * Test Invalid Router Document
     *
     * @return void
     */
    public function testInvalidRouterDocument():void {

        # Provide a readable document that contains no route table
        file_put_contents($this->_root."/routes.txt", "unstructured content");

        # Expose the reason the CLI cannot dispatch a command
        self::expectException(CrazyException::class);

        # Name the failing configuration
        self::expectExceptionMessage("routes.txt");

        # Read through the public router API
        ExampleCli::getRouters();

    }

    /**
     * Test Local Tools Win
     *
     * @return void
     */
    public function testLocalToolsWin():void {

        # Provide local tools and an available Docker executable
        $runtime = new ProbedRuntime();

        # Simulate all local tools being installed
        $runtime->available = [
            "composer",
            "node",
            "npm",
            "docker"
        ];

        # Preserve each argument including shell metacharacters
        $this->assertSame([
            PHP_BINARY,
            "/tools/composer",
            "update",
            "a b;$(false)"
        ], $runtime->command("composer", [
            "update",
            "a b;$(false)"
        ]));

        # Prefer local npm as well
        $this->assertSame([
            "/tools/npm",
            "install"
        ], $runtime->command("npm", [
            "install"
        ]));

        # Docker must not even be probed when local tools exist
        $this->assertSame([], $runtime->probes);

    }

    /**
     * Test Docker Management Uses Local Client
     *
     * @return void
     */
    public function testDockerManagementUsesLocalClient():void {

        # Make Docker available without Node or Composer
        $runtime = new ProbedRuntime();

        # Expose only the Docker client
        $runtime->available = [
            "docker"
        ];

        # Preserve Compose arguments without entering the tool fallback
        $this->assertSame([
            "/tools/docker",
            "compose",
            "config",
            "--quiet"
        ], $runtime->command("docker", [
            "compose",
            "config",
            "--quiet"
        ]));

        # Docker management must not recursively build a PHP container
        $this->assertSame([], $runtime->probes);

        # Remove the client to exercise the actionable missing-tool failure
        $runtime->available = [];

        # Require the Docker installation message
        $this->expectExceptionMessage("Install Docker and its Compose plugin");

        # Resolve Docker without falling back to Docker itself
        $runtime->command("docker", [
            "info"
        ]);

    }




    /**
     * Test Missing Tools Do Not Fall Back To Docker
     *
     * @return void
     */
    public function testMissingToolsDoNotFallBackToDocker():void {

        # A local command must not start Docker even when its client is installed
        $runtime = new ProbedRuntime();
        $runtime->available = [
            "docker"
        ];
        foreach([
            "composer",
            "npm"
        ] as $tool){
            try{
                $runtime->command($tool);
                $this->fail("Missing tool should require explicit --docker.");
            }catch(CrazyException $exception){
                $this->assertStringContainsString("--docker", $exception->getMessage());
            }
        }
        $this->assertSame([], $runtime->probes);

    }

    /**
     * Test Explicit Yes Skips Input
     *
     * @return void
     */
    public function testExplicitYesSkipsInput():void {

        # Share the CLI bypass with model-level confirmation prompts
        Runtime::$assumeYes = true;
        $this->assertTrue((new Runtime())->confirm("Continue?"));

    }

    /**
     * Test Subprocess Exit Code
     *
     * @return void
     */
    public function testSubprocessExitCode():void {

        # Require a real nonzero child status to become an exception
        $this->expectException(CrazyException::class);

        # Keep the original exit status visible in the error
        $this->expectExceptionMessage("exit code 7");

        # Run a harmless PHP subprocess that fails deliberately
        (new Runtime())->execute("php", [
            "-r",
            "exit(7);"
        ]);

    }

    /**
     * Test Argument Boundaries And Working Directory
     *
     * @return void
     */
    public function testArgumentBoundariesAndWorkingDirectory():void {

        # Include characters a shell would otherwise interpret
        $argument = "spaces ' quotes ; $(false)";

        # Write the received arguments from a real child process
        (new Runtime())->execute("php", [
            "-r",
            'file_put_contents("arguments.json", json_encode([$argv[1], getcwd()]));',
            $argument
        ]);

        # Verify literal input and the selected working directory
        $this->assertSame([
            $argument,
            realpath($this->_root)
        ], json_decode(file_get_contents($this->_root."/arguments.json"), true));

    }

    /**
     * Test Confirmation Requires An Explicit Answer
     *
     * @return void
     */
    public function testConfirmationRequiresAnExplicitAnswer():void {

        # Exercise the real terminal input path without blocking the test runner
        foreach([
            [
                "yes\n",
                "YES",
                0
            ],
            [
                "no\n",
                "NO",
                0
            ],
            [
                "\n",
                "NO",
                0
            ],
            [
                "maybe\nyes\n",
                "YES",
                0
            ],
            [
                "",
                "CLOSED",
                2
            ]
        ] as [$input, $expected, $status]){

            # Supply a controlled stream, including the closed-input case
            file_put_contents($this->_root."/input", $input);

            # Run the actual confirmation method in an isolated PHP process
            $code = 'require $argv[1]; try { echo (new \\CrazyPHP\\Library\\Cli\\Runtime())->confirm("Passwords updated?") ? "YES" : "NO"; } catch (\\CrazyPHP\\Exception\\CrazyException $exception) { echo "CLOSED"; exit(2); }';

            # Keep the bootstrap path separate from executable code
            $process = proc_open([
                PHP_BINARY,
                "-r",
                $code,
                dirname(__DIR__, 3)."/vendor/autoload.php"
            ], [
                [
                    "file",
                    $this->_root."/input",
                    "r"
                ],
                [
                    "pipe",
                    "w"
                ],
                [
                    "pipe",
                    "w"
                ],
            ], $pipes);

            # Read the displayed prompt and the observed answer
            $output = stream_get_contents($pipes[1]);

            # Collect unexpected PHP errors separately
            $errors = stream_get_contents($pipes[2]);

            # Close the output stream before collecting the child status
            fclose($pipes[1]);

            # Close the error stream too
            fclose($pipes[2]);

            # Require a nonzero exit for closed input instead of an infinite prompt loop
            $this->assertSame($status, proc_close($process), $errors);

            # Only an explicit affirmative response may approve the confirmation
            $this->assertStringEndsWith($expected, $output);

        }

    }

    /**
     * Test Command Results
     *
     * Check lookup, output lines and a failing exit status without invoking Docker.
     *
     * @return void
     */
    public function testCommandResults():void {

        # Reject an empty lookup
        $this->assertFalse(Command::exists());

        # Skip an empty command
        $this->assertNull(Command::exec());

        # Locate the PHP executable
        $this->assertTrue(Command::exists("php"));

        # Run a deterministic child process
        $result = Command::exec(escapeshellarg(PHP_BINARY), "-r ".escapeshellarg('echo "first\nsecond\n"; exit(7);'));

        # Keep both output lines
        $this->assertSame([
            "first",
            "second"
        ], $result["output"]);

        # Keep the exit status
        $this->assertSame(7, $result["result_code"]);

    }

    /**
     * Test Live Command Output
     *
     * Run outside PHPUnit's output buffers because live mode flushes all buffers.
     *
     * @return void
     */
    public function testLiveCommandOutput():void {

        # Generate more data than a single read can hold
        $expected = str_repeat("0123456789", 1000).PHP_EOL;

        # Run the actual live command and keep its collected output separate
        $script = <<<'PHP'
# Load the application dependencies
require $argv[1];

# Collect coverage only when enabled by the parent test
require $argv[2];

# Run a local PHP command with deterministic output
$response = CrazyPHP\Library\Cli\Command::exec(
    escapeshellarg(PHP_BINARY),
    "-r ".escapeshellarg('echo str_repeat("0123456789", 1000), PHP_EOL;'),
    true
);

# Retain the chunks returned to the caller
file_put_contents("collected", implode("", $response["output"]));
PHP;

        # Limit the child process to the current PHP configuration
        $environment = [];

        # Reuse the CLI coverage collector when PCOV is active
        $runner = CodeCoverage::instance();

        # Collect the live command in the same report as other CLI tests
        if($runner->isActive() && $runner->codeCoverage()->driverIsPcov()){

            # Keep coverage inside the disposable project
            $environment["CRAZY_CLI_REPORT"] = $this->_root."/live.json";

            # Preserve optional PCOV configuration
            if(getenv("PHP_INI_SCAN_DIR") !== false)

                # Pass custom configuration to the child
                $environment["PHP_INI_SCAN_DIR"] = getenv("PHP_INI_SCAN_DIR");

        }

        # Send stdout and diagnostics to separate files so neither stream can block
        $process = proc_open([
            PHP_BINARY,
            "-d",
            "pcov.directory=".dirname(__DIR__, 3)."/src",
            "-r",
            $script,
            dirname(__DIR__, 3)."/vendor/autoload.php",
            __DIR__."/collect.php"
        ], [
            1    =>  [
                "file",
                $this->_root."/displayed",
                "w"
            ],
            2    =>  [
                "file",
                $this->_root."/errors",
                "w"
            ]
        ], $pipes, $this->_root, $environment);

        # Wait for the child to finish writing all three files
        $status = proc_close($process);

        # Report any command failure with its diagnostics
        self::assertSame(0, $status, file_get_contents($this->_root."/errors"));

        # Preserve every byte displayed to the terminal
        self::assertStringEqualsFile($this->_root."/displayed", $expected);

        # Return the same output to callers
        self::assertStringEqualsFile($this->_root."/collected", $expected);

        # Attach subprocess coverage to the active test
        if(isset($environment["CRAZY_CLI_REPORT"])){

            # Read the completed report
            $lines = json_decode(file_get_contents($environment["CRAZY_CLI_REPORT"]), true, flags: JSON_THROW_ON_ERROR);

            # Reuse PHPUnit's source filtering
            $runner->codeCoverage()->append(RawCodeCoverageData::fromXdebugWithoutPathCoverage($lines));

        }

    }

    /**
     * Test Local Tool Validation
     *
     * Reject missing commands and unsupported project tools before execution.
     *
     * @return void
     */
    public function testLocalToolValidation():void {

        # Check the versioned CLI image
        $this->assertSame("crazyphp-cli:php8.5-node22", Runtime::image("8.5"));

        # Require a known project tool
        $this->expectExceptionMessage("Unsupported project tool");

        # Request an unavailable tool
        (new Runtime())->command("unlisted");

    }

    /**
     * Test Occupied Port
     *
     * Distinguish an occupied local TCP port from a free one.
     *
     * @return void
     */
    public function testOccupiedPort():void {

        # Reserve an ephemeral port
        $listener = stream_socket_server("tcp://127.0.0.1:0");

        # Check listener allocation
        $this->assertIsResource($listener);

        # Probe the bound socket
        try{

            # Get the assigned port
            $port = (int) explode(":", stream_socket_get_name($listener, false))[1];

            # Verify the live listener is detected
            $this->assertFalse((new Runtime())->isPortAvailable($port));

        }finally{

            # Release the listener
            fclose($listener);

        }

    }

}

/**
 * Probed Runtime
 *
 * Simulate executable discovery and Docker availability.
 */
class ProbedRuntime extends Runtime {

    /** @var array $available Available executable names */
    public array $available = [];

    /** @var array $probes Recorded availability and build commands */
    public array $probes = [];

    /** @var int $status Simulated subprocess status */
    public int $status = 0;

    /**
     * Find
     *
     * @param string $name Executable name
     * @return string|null
     */
    protected function find(string $name):?string {

        # Return a predictable executable path when installed
        return in_array($name, $this->available, true) ? "/tools/".$name : null;

    }

    /**
     * Invoke
     *
     * @param array $command Requested command
     * @param string|null $directory Requested directory
     * @param bool $quiet Probe output mode
     * @return int
     */
    protected function invoke(array $command, ?string $directory = null, bool $quiet = false):int {

        # Record the command without contacting Docker
        $this->probes[] = $command;

        # Return the selected probe result
        return $this->status;

    }

}

/**
 * Example CLI
 *
 * Expose registration with configuration from the isolated application.
 */
final class ExampleCli extends Core {

    /** @var string Local command registration */
    public const CLI_REGISTERED_PATH = "@app_root/commands.yml";

    /** @var string Local router document */
    public const ROUTERS_PATH = "@app_root/routes.txt";

    /**
     * Register Options
     *
     * @param Options $options Command parser
     * @return void
     */
    public function setup(Options $options):void {

        # Use the framework's command registration
        parent::setup($options);

    }

}
