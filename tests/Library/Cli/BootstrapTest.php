<?php declare(strict_types=1);
/**
 * CLI Bootstrap Tests
 *
 * Exercise the real entrypoints with isolated projects and a recorded Docker client.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Cli;

/**
 * Dependances
 */
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use CrazyPHP\Model\Partial\Delete as DeletePartial;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\File\Partial;
use PHPUnit\Runner\CodeCoverage;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Bootstrap Test
 *
 * Verify explicit runtime selection, prompt bypass and literal argument forwarding.
 */
class BootstrapTest extends TestCase {

    /** @var array WINDOWS Select text menus without requiring an interactive terminal */
    private const WINDOWS = [
        "WINDIR"    =>  "C:\\Windows",
        "OS"        =>  "Windows_NT"
    ];

    /** @var string $_root Isolated application directory */
    private string $_root;

    /** Public method | Preparation
     ******************************************************
     */

    /**
     * Set Up
     *
     * @return void
     */
    protected function setUp():void {

        # Reproduce an installed package without installing dependencies again
        $this->_root = sys_get_temp_dir()."/crazy bootstrap ".bin2hex(random_bytes(5));
        mkdir($this->_root."/vendor/kzarshenas", 0755, true);
        mkdir($this->_root."/tools");
        $library = dirname(__DIR__, 3);
        symlink($library, $this->_root."/vendor/kzarshenas/crazyphp");
        file_put_contents($this->_root."/vendor/autoload.php", "<?php require ".var_export($library."/vendor/autoload.php", true).";");
        file_put_contents($this->_root."/composer.json", json_encode([
            "version"    =>  "1.2.3",
            "config"     =>  [
                "platform"    =>  [
                    "php"    =>  "8.5.0"
                ]
            ]
        ]));

        # Record each invocation and control failures without contacting Docker
        file_put_contents($this->_root."/tools/docker", "#!".PHP_BINARY."\n<?php\n". <<<'CLIENT'
file_put_contents(getenv("CALL_LOG"), json_encode(array_slice($argv, 1)).PHP_EOL, FILE_APPEND);
if($argv[1] === "context")
    echo getenv("DOCKER_ENDPOINT");
if(in_array("stat", $argv, true))
    echo "0";
exit($argv[1] === getenv("FAIL_COMMAND") ? 7 : 0);
CLIENT);
        chmod($this->_root."/tools/docker", 0755);

    }

    /**
     * Tear Down
     *
     * @return void
     */
    protected function tearDown():void {

        # Unlink the package without touching the shared library
        File::removeWithin(dirname($this->_root), basename($this->_root));

    }

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Every Application Entrypoint Exposes Global Options
     *
     * @return void
     */
    public function testEveryApplicationEntrypointExposesGlobalOptions():void {

        # Check each entrypoint that runs the application bootstrap
        foreach(glob(dirname(__DIR__, 3)."/bin/Crazy*") as $entry){

            # Leave the standalone repository command to CrazyDevTest
            if(basename($entry) === "CrazyDev"){

                # Skip application-only flags and bootstrap coverage
                continue;

            }

            # Request help without starting the application
            [$status, $output, $error] = $this->_run(
                basename($entry),
                [
                    "--help"
                ]
            );

            # Require successful help output
            $this->assertSame(0, $status, $error);

            # Check runtime selection
            $this->assertStringContainsString("--docker", $output);

            # Check confirmation bypass
            $this->assertStringContainsString("--yes", $output);

            # Reject interactive prompts during help
            $this->assertStringNotContainsString("[y/N]", $output);

        }

        # Verify that help never started Docker
        $this->assertFileDoesNotExist($this->_root."/calls");

    }

    /**
     * Test Startup Confirmation And Bypass
     *
     * @return void
     */
    public function testStartupConfirmationAndBypass():void {

        # Negative and empty responses cancel before the action; EOF fails clearly
        foreach([
            [
                "no\n",
                0,
                false
            ],
            [
                "\n",
                0,
                false
            ],
            [
                "yes\n",
                0,
                true
            ],
            [
                "",
                1,
                false
            ]
        ] as [$answer, $expected, $executed]){
            [$status, $output, $error] = $this->_run("CrazyCommand", [
                "version"
            ], $answer);
            $this->assertSame($expected, $status, $error);
            $this->assertStringContainsString("Run CrazyCommand version?", $output);
            $this->assertSame($executed, str_contains($output.$error, "1.2.3"));
            if($answer === "")
                $this->assertStringContainsString("--yes", $output.$error);
        }

        # Both option spellings work after the command with stdin already closed
        foreach([
            "--yes",
            "-y"
        ] as $option){
            [$status, $output, $error] = $this->_run("CrazyCommand", [
                "version",
                $option
            ]);
            $this->assertSame(0, $status, $error);
            $this->assertStringContainsString("1.2.3", $output.$error);
            $this->assertStringNotContainsString("[y/N]", $output);
        }
        $this->assertFileDoesNotExist($this->_root."/calls");

    }

    /**
     * Test Header Precedes Startup Confirmation
     *
     * @return void
     */
    public function testHeaderPrecedesStartupConfirmation():void {

        # Cancel every action before forms, extension checks or project mutations
        $commands = [
            [
                "CrazyCommand",
                [
                    "version"
                ],
                "🚀 Run version"
            ],
            [
                "CrazyCommand",
                [
                    "new",
                    "project"
                ],
                "🚀 Run new project"
            ],
            [
                "CrazyCommand",
                [
                    "update",
                    "extension"
                ],
                "🍿 Run update extension"
            ],
            [
                "CrazyCommand",
                [
                    "delete",
                    "project"
                ],
                "🚀 Run delete project"
            ],
            [
                "CrazyDocker",
                [
                    "new"
                ],
                "🚀 Run new Docker"
            ],
            [
                "CrazyDocker",
                [
                    "delete"
                ],
                "🚀 Run delete Docker"
            ],
            [
                "CrazyAsset",
                [
                    "register"
                ],
                "🚀 Run Register Config Asset"
            ],
            [
                "CrazyFront",
                [
                    "run",
                    "build"
                ],
                "🚀 Run Frontend Build"
            ],
            [
                "CrazyMigration",
                [
                    "check"
                ],
                "🚀 Run check migration"
            ],
            [
                "CrazyMigration",
                [
                    "run"
                ],
                "🚀 Run migration"
            ],
            [
                "CrazyWebsocket",
                [
                    "run"
                ],
                "🚀 Run Websocket Server"
            ],
            [
                "CrazyWebsocket",
                [
                    "stop"
                ],
                "🚀 Stop Websocket Server"
            ],
            [
                "CrazyWorkers",
                [
                    "run"
                ],
                "🚀 Run Workers Server"
            ],
            [
                "CrazyWorkers",
                [
                    "stop"
                ],
                "🚀 Stop Workers Server"
            ],
        ];

        # The logo and script title must precede the first yes/no prompt
        foreach($commands as [$entry, $arguments, $title]){
            [$status, $output, $error] = $this->_run($entry, $arguments, "no\n");
            $this->assertSame(0, $status, $error);
            $logoPosition = strpos($output, "▄████▄");
            $titlePosition = strpos($output, $title);
            $promptPosition = strpos($output, "✅ Run ".$entry." ".$arguments[0]."? ✅");
            $this->assertNotFalse($logoPosition, $output);
            $this->assertNotFalse($titlePosition, $output);
            $this->assertNotFalse($promptPosition, $output);
            $this->assertLessThan($titlePosition, $logoPosition);
            $this->assertLessThan($promptPosition, $titlePosition);
            $this->assertSame(1, substr_count($output, "▄████▄"));
            $this->assertSame(1, substr_count($output, "[y/N]"));
        }

    }

    /**
     * Test Yes Also Skips Action Confirmation
     *
     * @return void
     */
    public function testYesAlsoSkipsActionConfirmation():void {

        # Asset registration has a second confirmation after its startup prompt
        [$status, $output, $error] = $this->_run("CrazyAsset", [
            "register",
            "--yes"
        ]);
        $this->assertSame(0, $status, $error);
        $this->assertStringContainsString("Asset registered with success", $output);
        $this->assertStringNotContainsString("[y/N]", $output);
        $this->assertSame(1, substr_count($output, "▄████▄"));
        $this->assertSame(1, substr_count($output, "🚀 Run Register Config Asset"));

        # An explicit No at the startup prompt prevents even that second prompt
        [$status, $output, $error] = $this->_run("CrazyAsset", [
            "register"
        ], "no\n");
        $this->assertSame(0, $status, $error);
        $this->assertStringNotContainsString("Asset registered with success", $output);
        $this->assertSame(1, substr_count($output, "[y/N]"));

        # Successive prompts must retain piped answers and display input on the prompt line
        [$status, $output, $error] = $this->_run("CrazyAsset", [
            "register"
        ], "yes\nyes\n");
        $this->assertSame(0, $status, $error);
        $this->assertStringContainsString("Asset registered with success", $output);
        $this->assertSame(2, substr_count($output, "[y/N]"));
        $this->assertStringContainsString("✅ Do you want register asset config ? ✅ [y/N] ", $output);

    }

    /**
     * Test Docker Runs Before Autoload And Preserves Arguments
     *
     * @return void
     */
    public function testDockerRunsBeforeAutoloadAndPreservesArguments():void {

        # A host-side platform check must not execute when Docker is explicitly selected
        file_put_contents($this->_root."/vendor/autoload.php", "<?php exit(93);");
        $flags = [
            "--",
            "--docker",
            "--yes",
            "literal spaces;$(false)"
        ];
        [$status, , $error] = $this->_run("CrazyFront", [
            "run",
            "build",
            "--docker",
            "-y",
            ...$flags
        ]);
        $this->assertSame(0, $status, $error);
        $calls = $this->_calls();
        $this->assertSame([
            "info"
        ], $calls[0]);
        $this->assertSame([
            "build",
            "--build-arg",
            "PHP_VERSION=8.5"
        ], array_slice($calls[1], 0, 3));
        $command = $calls[2];
        $this->assertContains("CRAZY_DOCKER_RUNTIME=1", $command);
        $root = realpath($this->_root);
        $this->assertContains("$root:$root", $command);
        $library = dirname(__DIR__, 3);
        $this->assertContains("$library:$library", $command);
        $this->assertSame([
            "crazyphp-cli:php8.5-node22",
            "php",
            $library."/bin/CrazyFront",
            "--docker",
            "-y",
            "run",
            "build",
            ...$flags
        ], array_slice($command, -11));
        $this->assertNotContains("DOCKER_HOST=unix:///var/run/docker.sock", $command);

    }

    /**
     * Test Unknown Docker CLI Version
     *
     * @return void
     */
    public function testUnknownDockerVersionStopsBeforeBuild():void {

        # Select a PHP version without a pinned CLI stage
        $manifest = [
            "config"    =>  [
                "platform"    =>  [
                    "php"    =>  "99.0.0"
                ]
            ]
        ];

        # Update the isolated application manifest
        file_put_contents($this->_root."/composer.json", json_encode($manifest));

        # Use the normal CLI bootstrap
        [$status, , $error] = $this->_run("CrazyCommand", [
            "--docker",
            "--yes",
            "version"
        ]);

        # Reject the unknown stage
        $this->assertNotSame(0, $status);

        # Explain the missing PHP image
        $this->assertStringContainsString("No pinned Docker CLI image", $error);

        # Permit only the daemon probe
        $this->assertSame([
            [
                "info"
            ]
        ], $this->_calls());

    }

    /**
     * Test Docker Failure Propagation
     *
     * @return void
     */
    public function testDockerFailurePropagation():void {

        # Probe and build failures stop before launching a command; command status reaches callers
        foreach([
            "info"     =>  [
                1,
                1
            ],
            "build"    =>  [
                1,
                2
            ],
            "run"      =>  [
                7,
                3
            ]
        ] as $failure => [$expected, $count]){
            @unlink($this->_root."/calls");
            [$status, , $error] = $this->_run("CrazyCommand", [
                "--docker",
                "--yes",
                "version"
            ], "", [
                "FAIL_COMMAND"    =>  $failure
            ]);
            $this->assertSame($expected, $status, $error);
            $this->assertCount($count, $this->_calls());
        }

    }

    /**
     * Test Container Does Not Reenter Docker
     *
     * @return void
     */
    public function testContainerDoesNotReenterDocker():void {

        # The inner entrypoint keeps the option but runs PHP and Node in its existing container
        [$status, $output, $error] = $this->_run("CrazyCommand", [
            "--docker",
            "--yes",
            "version"
        ], "", [
            "CRAZY_DOCKER_RUNTIME"    =>  "1"
        ]);
        $this->assertSame(0, $status, $error);
        $this->assertStringContainsString("1.2.3", $output.$error);
        $this->assertFileDoesNotExist($this->_root."/calls");

    }

    /**
     * Test Script Flags Do Not Select Docker
     *
     * @return void
     */
    public function testScriptFlagsDoNotSelectDocker():void {

        # Options after the separator belong to the frontend script
        [$status] = $this->_run("CrazyFront", [
            "run",
            "missing",
            "--",
            "--docker",
            "--yes"
        ], "no\n");
        $this->assertSame(0, $status);
        $this->assertFileDoesNotExist($this->_root."/calls");

    }

    /**
     * Test Docker Management Mounts The Selected Socket
     *
     * @return void
     */
    public function testDockerManagementMountsTheSelectedSocket():void {

        # Model a local Docker context without accessing its real daemon
        $path = $this->_root."/daemon.sock";
        $socket = @stream_socket_server("unix://".$path, $code, $message);
        if($socket === false)
            $this->markTestSkipped("The environment does not permit Unix socket fixtures.");

        try{

            # Both stack generation and project deletion need the selected host daemon
            file_put_contents($this->_root."/docker-compose.yml", "services: {}\n");
            foreach([
                [
                    "CrazyDocker",
                    [
                        "new"
                    ]
                ],
                [
                    "CrazyCommand",
                    [
                        "delete",
                        "project"
                    ]
                ]
            ] as [$entry, $arguments]){
                @unlink($this->_root."/calls");
                [$status, , $error] = $this->_run($entry, [
                    ...$arguments,
                    "--docker",
                    "--yes"
                ], "", [
                    "DOCKER_ENDPOINT"    =>  "unix://".$path
                ]);
                $this->assertSame(0, $status, $error);
                $calls = $this->_calls();
                $command = end($calls);
                $source = PHP_OS_FAMILY === "Darwin" ? "/var/run/docker.sock" : $path;
                $this->assertContains("$source:/var/run/docker.sock", $command);
                $this->assertContains("DOCKER_HOST=unix:///var/run/docker.sock", $command);
                $this->assertContains("--group-add", $command);
            }

        }finally{

            # Release only the isolated fixture socket
            fclose($socket);
            unlink($path);

        }

    }

    /**
     * Test Remote Docker Management Requires Local PHP
     *
     * @return void
     */
    public function testRemoteDockerManagementRequiresLocalPhp():void {

        # Reject unsupported daemon mounts before launching the entrypoint
        [$status, , $error] = $this->_run("CrazyDocker", [
            "new",
            "--docker",
            "--yes"
        ], "", [
            "DOCKER_HOST"    =>  "tcp://example.invalid:2375"
        ]);
        $this->assertSame(1, $status);
        $this->assertStringContainsString("requires a local Unix Docker socket", $error);
        $this->assertCount(2, $this->_calls());

    }

    /**
     * Test Incomplete CLI Installation
     *
     * Report missing registration data and an empty migration plan without running a migration.
     *
     * @return void
     */
    public function testIncompleteCliInstallation():void {

        # Keep the actual package outside the writable fixture
        $package = $this->_root."/vendor/kzarshenas/crazyphp";

        # Move only the temporary link before creating isolated package resources
        $this->assertTrue(rename($package, $this->_root."/original"));

        # Prepare a minimal local copy of the CLI configuration
        $resources = $package."/resources/Yml";

        # Create the private configuration tree
        $this->assertTrue(mkdir($resources, 0755, true));

        # Leave the migration entrypoint unregistered
        file_put_contents($resources."/CliRegister.yml", "CliRegister: {}\n");

        # Start the real CLI against the incomplete installation
        [, $output, $error] = $this->_run("CrazyMigration", [
            "check",
            "--yes"
        ]);

        # Identify the missing registration before executing any command
        $this->assertStringContainsString("doesn't have any options associated", $output.$error);

        # Restore the actual command registration and routing tables
        foreach([
            "CliRegister.yml",
            "CliRouter.yml"
        ] as $file){

            # Copy only the metadata required to start the migration command
            $this->assertTrue(copy($this->_root."/original/resources/Yml/".$file, $resources."/".$file));

        }

        # Provide the command banner without copying the framework
        $this->assertTrue(symlink($this->_root."/original/resources/Ascii", $package."/resources/Ascii"));

        # Run the preview with no migration definitions
        [$status, $output, $error] = $this->_run("CrazyMigration", [
            "check",
            "--yes"
        ]);

        # Require a failed preview rather than applying any change
        $this->assertSame(1, $status, $output.$error);

        # Distinguish an empty plan from an unknown command
        $this->assertStringContainsString("No migration action found", $output.$error);

    }

    /**
     * Test Migration Confirmation
     *
     * Preview and cancel a migration before accepting it in the same project.
     *
     * @return void
     */
    public function testMigrationConfirmation():void {

        # Provide a page using the old registration API
        $directory = $this->_root."/app/Environment";

        # Supply the directory scanned by migration previews
        mkdir($directory, 0755, true);

        # Keep the original module for comparison after cancellation
        $original = "window.Crazyobject.pages.register(Example);";

        # Write the page only in the temporary application
        file_put_contents($directory."/Example.ts", $original);

        # Cover the second migration with an independent file
        file_put_contents($this->_root."/tsconfig.json", '{"target":"es2020"}');

        # Preview without authorizing any changes
        [$status, $output, $error] = $this->_run("CrazyMigration", [
            "check",
            "--yes"
        ]);

        # Check that the CLI could load its migration plan
        $this->assertSame(0, $status, $output.$error);

        # Report the need to rebuild the frontend
        $this->assertStringContainsString("Front build will be required", $output);

        # Leave the source untouched during preview
        $this->assertSame($original, file_get_contents($directory."/Example.ts"));

        # Accept startup but decline the actual changes
        [$status, $output, $error] = $this->_run("CrazyMigration", [
            "run"
        ], "yes\nno\n");

        # Treat an explicit cancellation as a successful exit
        $this->assertSame(0, $status, $output.$error);

        # Check that the second confirmation was observed
        $this->assertStringContainsString("Action canceled", $output);

        # Preserve the old API when the user declines
        $this->assertSame($original, file_get_contents($directory."/Example.ts"));

        # Apply the same plan non-interactively
        [$status, $output, $error] = $this->_run("CrazyMigration", [
            "run",
            "--yes"
        ]);

        # Verify completion before inspecting the resulting files
        $this->assertSame(0, $status, $output.$error);

        # Check the migrated registration call
        $this->assertSame("window.Crazyobject.register(Example);", file_get_contents($directory."/Example.ts"));

        # Confirm that the TypeScript target was migrated too
        $this->assertSame('{"target":"es2021"}', file_get_contents($this->_root."/tsconfig.json"));

    }

    /**
     * Test Unknown Command Targets
     *
     * Reject misspelled resource names before entering a creation or deletion wizard.
     *
     * @return void
     */
    public function testUnknownCommandTargets():void {

        # Supply a falsy target that still satisfies the CLI argument count
        [$status, $output, $error] = $this->_run("CrazyCommand", [
            "new",
            "0",
            "--yes"
        ]);

        # Reject the empty resource identifier
        $this->assertSame(1, $status, $output.$error);

        # Reject the target before entering the creation wizard
        $this->assertStringContainsString("valid command and valid arguments", $output.$error);

        # Verify that bypassing confirmations still checks the route
        foreach([
            "new",
            "update",
            "delete"
        ] as $action){

            # Use a target absent from every router
            [$status, $output, $error] = $this->_run("CrazyCommand", [
                $action,
                "unknown-resource",
                "--yes"
            ]);

            # Return a failure to calling scripts
            $this->assertSame(1, $status, $output.$error);

            # Explain the invalid command before prompting for any fields
            $this->assertStringContainsString("valid command and valid arguments", $output.$error);

        }

    }

    /**
     * Test Partial Lifecycle
     *
     * Exercise the interactive command in the temporary application.
     *
     * @return void
     */
    public function testPartialLifecycle():void {

        # Prepare the project's frontend directory
        $front = $this->_root."/app/Front";

        # Prepare the stylesheet directory
        mkdir($front."/style/scss", 0755, true);

        # Keep an existing page registration in the TypeScript entrypoint
        $script = <<<'TYPESCRIPT'
/** Crazy Global Partials
 ******************************************************
 */
import Menu from "../Environment/Partials/Menu";
let globalPartials = {
    "menu": Menu
};
TYPESCRIPT;

        # Save the entrypoint
        file_put_contents($front."/index.ts", $script);

        # Keep an unrelated partial and a subsequent section in the stylesheet
        $styles = "// Partials\n@import './partial/menu';\n// Components\n";

        # Save the stylesheet
        file_put_contents($front."/style/scss/index.scss", $styles);

        # Request a partial through the real CLI
        [$status, $output, $error] = $this->_run("CrazyCommand", [
            "new",
            "partial",
            "--yes"
        ], "badge\n");

        # Confirm successful creation
        $this->assertSame(0, $status, $output.$error);

        # Track the generated assets
        $files = [
            $this->_root."/app/Environment/Partials/Badge.ts",
            $front."/style/scss/partial/_badge.scss",
            $this->_root."/assets/Hbs/partials/badge.hbs"
        ];

        # Check each generated file
        foreach($files as $file)

            # Verify the path in the temporary application
            $this->assertFileExists($file, $output.$error);

        # Check registration in the browser entrypoint
        $this->assertStringContainsString('"badge": Badge', file_get_contents($front."/index.ts"));

        # Confirm stylesheet registration
        $this->assertStringContainsString("./partial/badge", file_get_contents($front."/style/scss/index.scss"));

        # Point the removal command at the generated application
        Env::set([
            "app_root"           =>  $this->_root,
            "trash_path"         =>  $this->_root."/.trash",
            "crazyphp_root"      =>  dirname(__DIR__, 3),
            "phpunit_test"       =>  true,
            "config_location"    =>  "@crazyphp_root/resources/Yml"
        ]);

        # Exercise removal without a terminal-dependent multi-select prompt
        try{

            # Confirm the target belongs to this project
            $this->assertSame($files[0], File::path(Partial::get("Badge")["script"]));

            # Select just the newly generated partial
            $delete = new DeletePartial([
                "partial"    =>  [
                    [
                        "value"    =>  [
                            "Badge"
                        ]
                    ]
                ]
            ]);

            # Remove its registrations and move its files to the application trash
            $delete->run();

            # Check every generated asset
            foreach($files as $file)

                # Require the file to leave its original location
                $this->assertFileDoesNotExist($file);

            # Reopen the TypeScript entrypoint
            $remaining = file_get_contents($front."/index.ts");

            # Preserve the unrelated menu
            $this->assertStringContainsString('"menu": Menu', $remaining);

            # Remove the generated TypeScript registration
            $this->assertStringNotContainsString("Badge", $remaining);

            # Keep unrelated imports
            $this->assertStringContainsString("./partial/menu", file_get_contents($front."/style/scss/index.scss"));

            # Remove the generated stylesheet import
            $this->assertStringNotContainsString("./partial/badge", file_get_contents($front."/style/scss/index.scss"));

        }finally{

            # Remove the temporary application paths
            Env::reset();

        }

    }

    /**
     * Test Command Cancellation
     *
     * Decline the second prompt after accepting startup.
     *
     * @return void
     */
    public function testCommandCancellation():void {

        # Prepare an isolated extension configuration
        mkdir($this->_root."/config");

        # Enable worker prompts without installing a worker
        file_put_contents($this->_root."/config/Extension.json", '{"Extension":{"installed":{"CrazyWorkers":{"name":"CrazyWorkers"}}}}');

        # Preserve a generated project setting
        file_put_contents($this->_root."/.env", "fixture");

        # Check each command that asks for a second confirmation
        foreach([
            [
                "CrazyDocker",
                "delete"
            ],
            [
                "CrazyCommand",
                "delete",
                "trash"
            ],
            [
                "CrazyAsset",
                "register"
            ],
            [
                "CrazyWebsocket",
                "run"
            ],
            [
                "CrazyWebsocket",
                "stop"
            ],
            [
                "CrazyWorkers",
                "run"
            ],
            [
                "CrazyWorkers",
                "stop"
            ]
        ] as $command){

            # Extract the executable
            $entry = array_shift($command);

            # Accept startup and decline the operation
            [$status, $output, $error] = $this->_run($entry, $command, "yes\nno\n");

            # Require a normal exit
            $this->assertSame(0, $status, $output.$error);

            # Verify explicit cancellation
            $this->assertStringContainsString("Action canceled", $output, $entry.$error);

            # Avoid reporting a completed operation
            $this->assertStringNotContainsString("with success", $output);

        }

        # Keep the application settings intact
        $this->assertSame("fixture", file_get_contents($this->_root."/.env"));

        # Avoid starting or stopping a Docker service
        $this->assertFileDoesNotExist($this->_root."/calls");

    }

    /**
     * Test Trash Cleanup
     *
     * Remove only files in the disposable application's trash.
     *
     * @return void
     */
    public function testTrashCleanup():void {

        # Prepare an application trash entry
        mkdir($this->_root."/.trash");

        # Save a discarded file
        file_put_contents($this->_root."/.trash/discard.txt", "old");

        # Save a neighboring file
        file_put_contents($this->_root."/keep.txt", "keep");

        # Run the confirmed command
        [$status, $output, $error] = $this->_run("CrazyCommand", [
            "delete",
            "trash",
            "--yes"
        ]);

        # Verify the command succeeded
        $this->assertSame(0, $status, $output.$error);

        # Remove the discarded file
        $this->assertFileDoesNotExist($this->_root."/.trash/discard.txt", $output);

        # Retain the active file
        $this->assertSame("keep", file_get_contents($this->_root."/keep.txt"));

    }

    /**
     * Test Missing Worker
     *
     * Report both unavailable worker actions without invoking application code.
     *
     * @return void
     */
    public function testMissingWorker():void {

        # Prepare an empty extension registry
        mkdir($this->_root."/config");

        # Supply an application without workers
        file_put_contents($this->_root."/config/Extension.json", '{"Extension":{"installed":[]}}');

        # Exercise both actions
        foreach([
            "run",
            "stop"
        ] as $action){

            # Invoke the requested worker action
            [$status, $output, $error] = $this->_run("CrazyWorkers", [
                $action,
                "--yes"
            ]);

            # Report the missing extension without failing startup
            $this->assertSame(0, $status, $output.$error);

            # Explain the missing extension
            $this->assertStringContainsString("not installed", $output);

        }

    }

    /**
     * Test Docker Removal
     *
     * Only generated files should disappear when stopping the project.
     *
     * @return void
     */
    public function testDockerRemoval():void {

        # Identify this application as a CrazyPHP Docker environment
        mkdir($this->_root."/config");

        # Mark the generated configuration
        file_put_contents($this->_root."/config/Docker.yml", "Docker: {}\n");

        # Add a Compose file for the simulated Docker client
        file_put_contents($this->_root."/docker-compose.yml", "services: {}\n");

        # Preserve the application's environment settings across removal
        file_put_contents($this->_root."/.env", "APP_ENV=test\n");

        # Confirm deletion in the disposable project
        [$status, $output, $error] = $this->_run("CrazyDocker", [
            "delete",
            "--yes"
        ]);

        # Require a successful exit
        $this->assertSame(0, $status, $output.$error);

        # Stop the project without deleting volumes
        $this->assertSame([
            [
                "compose",
                "down"
            ]
        ], $this->_calls());

        # Remove the generated Compose file
        $this->assertFileDoesNotExist($this->_root."/docker-compose.yml");

        # Clear the installation marker
        $this->assertFileDoesNotExist($this->_root."/config/Docker.yml");

        # Retain local environment settings
        $this->assertSame("APP_ENV=test\n", file_get_contents($this->_root."/.env"));

    }

    /**
     * Test Docker Removal Without A Project
     *
     * @return void
     */
    public function testDockerRemovalWithoutProjectMarker():void {

        # Supply a Compose file that does not belong to CrazyPHP
        file_put_contents($this->_root."/docker-compose.yml", "services: {}\n");

        # Try to remove it with automatic confirmation
        [$status, $output, $error] = $this->_run("CrazyDocker", [
            "delete",
            "--yes"
        ]);

        # Require the CLI to reject the operation
        $this->assertNotSame(0, $status, $output.$error);

        # Explain the missing marker
        $this->assertStringContainsString("No config/Docker.yml found", $output.$error);

        # Leave the unrelated Compose configuration intact
        $this->assertSame("services: {}\n", file_get_contents($this->_root."/docker-compose.yml"));

        # Never invoke the Docker client
        $this->assertFileDoesNotExist($this->_root."/calls");

    }

    /**
     * Test Frontend Build
     *
     * @return void
     */
    public function testFrontendBuild():void {

        # Record npm arguments in the existing command recorder
        copy($this->_root."/tools/docker", $this->_root."/tools/npm");

        # Make the recording program executable
        chmod($this->_root."/tools/npm", 0700);

        # Satisfy the runtime's local Node availability check
        symlink(PHP_BINARY, $this->_root."/tools/node");

        # Configure a frontend build
        mkdir($this->_root."/config");

        # Resolve the location for generated assets
        file_put_contents($this->_root."/config/App.json", '{"App":{"public":"public"}}');

        # Supply the selected bundler
        file_put_contents($this->_root."/config/Front.yml", "Front:\n  bundler: webpack\n  lastBuild: {}\n");

        # Provide a script name without executing a real bundler
        file_put_contents($this->_root."/package.json", '{"scripts":{"build":"webpack"}}');

        # Run the entrypoint with explicit bundler flags
        [$status, $output, $error] = $this->_run("CrazyFront", [
            "run",
            "build",
            "--yes",
            "--",
            "--mode",
            "production"
        ]);

        # Verify the command completed
        $this->assertSame(0, $status, $output.$error);

        # Verify argument boundaries after the option separator
        $this->assertSame([
            [
                "install"
            ],
            [
                "run",
                "build",
                "--",
                "--mode",
                "production"
            ]
        ], $this->_calls());

        # Check the updated build settings
        $this->assertStringContainsString("production", file_get_contents($this->_root."/config/Front.yml"));

    }

    /**
     * Test Extension Selection
     *
     * Ensure confirmations and the multiple choice prompt read consecutive lines.
     *
     * @param string $answer Final confirmation
     * @param string $message Expected outcome
     * @return void
     */
    #[TestWith([
        "yes",
        "Extension updated with success"
    ])]
    #[TestWith([
        "no",
        "Action canceled"
    ])]
    public function testExtensionSelection(string $answer, string $message):void {

        # Select the first two available extensions regardless of directory order
        [$status, $output, $error] = $this->_run("CrazyCommand", [
            "update",
            "extension"
        ], "yes\na/b\n$answer\n", self::WINDOWS);

        # Require a normal exit for both confirmation and cancellation
        $this->assertSame(0, $status, $output.$error);

        # This multiple choice field has no default
        $this->assertStringNotContainsString("Undefined array key", $output.$error);

        # Read the names as displayed to the user
        $this->assertSame(1, preg_match('/a\. (\w+)\s+b\. (\w+)/', $output, $names));

        # Check that both selected names reached the summary
        $this->assertStringContainsString('["'.$names[1].'","'.$names[2].'"]', $output);

        # Check that the last answer determines the action
        $this->assertStringContainsString($message, $output);

        # Only a confirmed update can start the backup
        $this->assertSame($answer === "yes", str_contains($output, "Run backup scripts"));

    }

    /**
     * Test Invalid Extension Selection
     *
     * @param string $input Selection or closed input
     * @param string $message Expected validation error
     * @return void
     */
    #[TestWith([
        "\n",
        "Empty value for name"
    ])]
    #[TestWith([
        "invalid\n",
        "Empty value for name"
    ])]
    #[TestWith([
        "",
        "Form requires an answer"
    ])]
    public function testInvalidExtensionSelection(string $input, string $message):void {

        # Skip confirmations only, leaving the required field active
        [$status, $output, $error] = $this->_run("CrazyCommand", [
            "update",
            "extension",
            "--yes"
        ], $input, self::WINDOWS);

        # Fail before running any update step
        $this->assertSame(1, $status, $output.$error);

        # Explain the missing or invalid answer
        $this->assertStringContainsString($message, $output.$error);

        # Prevent side effects
        $this->assertStringNotContainsString("Run backup scripts", $output);

    }

    /**
     * Test Missing Partial Choices
     *
     * @return void
     */
    public function testMissingPartialChoices():void {

        # Request deletion in a project without registered partials
        [$status, $output, $error] = $this->_run("CrazyCommand", [
            "delete",
            "partial",
            "--yes"
        ], "", self::WINDOWS);

        # Expect an empty selection error
        $this->assertSame(1, $status, $output.$error);

        # Report why there was no prompt
        $this->assertStringContainsString("No items found", $output.$error);

    }

    /**
     * Test Docker Form
     *
     * @param string $answer Final confirmation
     * @return void
     */
    #[TestWith([
        "yes"
    ])]
    #[TestWith([
        "no"
    ])]
    public function testDockerForm(string $answer):void {

        # Prepare a project without database services
        mkdir($this->_root."/config");

        # Set the application name and public directory
        file_put_contents($this->_root."/config/App.yml", "App:\n  name: fixture\n  public: public\n");

        # Leave database services empty
        file_put_contents($this->_root."/config/Database.yml", "Database:\n  collection: {}\n");

        # Choose Apache, accept the default HTTP mode and supply a custom port
        [$status, $output, $error] = $this->_run("CrazyDocker", [
            "new"
        ], "yes\nb\n\n8123\n$answer\n", self::WINDOWS);

        # Require a normal exit
        $this->assertSame(0, $status, $output.$error);

        # Check the final preview before either decision
        $this->assertStringContainsString("HTTP port: 8123", $output);

        # Skip HTTPS configuration for HTTP
        $this->assertStringNotContainsString("HTTPS hostname", $output);

        # Locate the generated settings
        $file = $this->_root."/config/Docker.yml";

        # Check the recorded commands without connecting to a Docker daemon
        $built = in_array([
            "compose",
            "build"
        ], $this->_calls(), true);

        # Only run a build after explicit confirmation
        $this->assertSame($answer === "yes", $built);

        # Check the resulting files
        if($answer === "yes"){

            # Read the generated configuration
            $settings = file_get_contents($file);

            # Preserve the selected web server
            $this->assertStringContainsString("type: apache", $settings);

            # Preserve the explicit port instead of silently using the default
            $this->assertStringContainsString("http_port: 8123", $settings);

        }else{

            # Confirm cancellation
            $this->assertStringContainsString("Action canceled", $output);

            # Keep the application configuration untouched
            $this->assertFileDoesNotExist($file);

            # Do not generate a stack
            $this->assertFileDoesNotExist($this->_root."/docker-compose.yml");

        }

    }

    /** Private Methods
     ******************************************************
     */

    /**
     * Run
     *
     * @param string $entry Entrypoint name
     * @param array $arguments CLI arguments
     * @param string $input Confirmation answers
     * @param array $environment Additional environment variables
     * @return array
     */
    private function _run(string $entry, array $arguments, string $input = "", array $environment = []):array {

        # Prepare the result for this invocation
        $result = [];

        # Use files for input so a refused or skipped prompt cannot block the test
        file_put_contents($this->_root."/input", $input);

        # Keep all Docker commands inside the test fixture
        $environment += [
            "PATH"                    =>  $this->_root."/tools",
            "CALL_LOG"                =>  $this->_root."/calls",
            "CRAZY_DOCKER_RUNTIME"    =>  "",
            "DOCKER_HOST"             =>  ""
        ];
        # Preserve normal CLI startup when coverage is disabled
        $php = [
            PHP_BINARY
        ];

        # Use the same coverage driver as the parent test
        $runner = CodeCoverage::instance();

        # Limit the prepend script to the real entrypoint, excluding the mock Docker client
        if($runner->isActive() && $runner->codeCoverage()->driverIsPcov()){

            # Use a fresh path for each command in the disposable project
            $environment["CRAZY_CLI_REPORT"] = $this->_root."/".bin2hex(random_bytes(8)).".json";

            # Allow development environments to load PCOV from an extra ini directory
            if(getenv("PHP_INI_SCAN_DIR") !== false){

                # Pass through the same configuration search path
                $environment["PHP_INI_SCAN_DIR"] = getenv("PHP_INI_SCAN_DIR");

            }

            # Measure framework source outside the temporary working directory
            array_push(
                $php,
                "-d",
                "pcov.directory=".dirname(__DIR__, 3)."/src",
                "-d",
                "auto_prepend_file=".__DIR__."/collect.php"
            );

        }

        # Run the entrypoint without a shell
        $process = proc_open([
            ...$php,
            dirname(__DIR__, 3)."/bin/".$entry,
            ...$arguments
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
        ], $pipes, $this->_root, $environment);
        # Read the command output
        $output = stream_get_contents($pipes[1]);

        # Keep diagnostics separate from the terminal transcript
        $error = stream_get_contents($pipes[2]);

        # Close standard output
        fclose($pipes[1]);

        # Close standard error
        fclose($pipes[2]);

        # Wait for shutdown handlers to finish before reading coverage
        $result = [
            proc_close($process),
            $output,
            $error
        ];

        # Attach subprocess coverage to the active PHPUnit test
        if(isset($environment["CRAZY_CLI_REPORT"])){

            # Read the completed report before fixture teardown
            $lines = json_decode(file_get_contents($environment["CRAZY_CLI_REPORT"]), true, flags: JSON_THROW_ON_ERROR);

            # Confirm the real entrypoint reached the bootstrap
            $this->assertContains(1, $lines[dirname(__DIR__, 3)."/src/Cli/Bootstrap.php"] ?? []);

            # Reuse PHPUnit's executable line filtering
            $runner
                ->codeCoverage()
                ->append(RawCodeCoverageData::fromXdebugWithoutPathCoverage($lines))
            ;

        }

        # Return the exit status and both output streams
        return $result;

    }

    /**
     * Calls
     *
     * @return array
     */
    private function _calls():array {

        # Read complete invocations, preserving every argument boundary
        return array_map(fn($line) => json_decode($line, true), file($this->_root."/calls", FILE_IGNORE_NEW_LINES));

    }

    /**
     * Service Commands
     *
     * Dispatch confirmed commands to the correct service method.
     *
     * @return void
     */
    public function testServiceCommands():void {

        # Create configuration for the fixture application
        mkdir($this->_root."/config");

        # Declare the application worker extension
        file_put_contents($this->_root."/config/Extension.json", '{"Extension":{"installed":{"CrazyWorkers":{"name":"CrazyWorkers"}}}}');

        # Provide router configuration
        file_put_contents($this->_root."/config/Router.yml", "Router: {app: []}\n");

        # Load the recorder only in the temporary application
        $recorder = var_export(__DIR__."/WorkerRecorder.php", true);

        # Register the recorder for both service interfaces
        $bootstrap = "require_once ".$recorder.";";

        # Register a substitute for Workerman
        $bootstrap .= 'class_alias(Tests\Library\Cli\WorkerRecorder::class, "Workerman\Worker");';

        # Register a substitute for the application worker
        $bootstrap .= 'class_alias(Tests\Library\Cli\WorkerRecorder::class, "App\Library\CrazyWorker");';

        # Use the service doubles only in the isolated application
        file_put_contents($this->_root."/vendor/autoload.php", $bootstrap, FILE_APPEND);

        # Exercise both entry points
        foreach(["CrazyWorkers" => "worker", "CrazyWebsocket" => "socket"] as $entry => $service){

            # Exercise each service command
            foreach(["run" => "start", "stop" => "stop"] as $command => $expected){

                # Confirm startup and the requested action
                [$status, $output, $error] = $this->_run($entry, [$command], "yes\nyes\n");

                # Require success
                $this->assertSame(0, $status, $output.$error);

                # Check the observed operation
                $this->assertStringContainsString($service.":".$expected, $output, $error);

            }

        }

    }

    /**
     * Router Type Commands
     *
     * Generate and remove a router type in the temporary application.
     *
     * @return void
     */
    public function testRouterTypeCommands():void {

        # Prepare the application configuration
        mkdir($this->_root."/config");

        # Create an empty registry
        $path = $this->_root."/config/Router.json";

        # Seed the registry
        file_put_contents($path, '{"Router":{"type":[]}}');

        # Choose a name and a regular expression
        [$status, $output, $error] = $this->_run("CrazyCommand", ["new", "routerType", "--yes"], "slug\n([a-z]+)\n", self::WINDOWS);

        # Check the creation command
        $this->assertSame(0, $status, $output.$error);

        # Read the recorded type
        $type = json_decode(file_get_contents($path), true)["Router"]["type"][0];

        # Check its name
        $this->assertSame("slug", $type["name"]);

        # Locate the generated script
        $script = $this->_root."/app/Library/Router/Type/Slug.php";

        # Check the generated class
        $this->assertFileExists($script);

        # Select the generated type
        [$status, $output, $error] = $this->_run("CrazyCommand", ["delete", "routerType", "--yes"], "a\n", self::WINDOWS);

        # Check the deletion command
        $this->assertSame(0, $status, $output.$error);

        # Confirm the script was removed
        $this->assertFileDoesNotExist($script);

        # Confirm the registry is empty
        $this->assertSame([], json_decode(file_get_contents($path), true)["Router"]["type"]);

    }

    /**
     * Test Platform Fallbacks
     *
     * Select the minimum supported image for absent manifests and old PHP versions.
     *
     * @return void
     */
    public function testPlatformFallbacks():void {

        # Prepare an old platform
        $manifest = $this->_root."/composer.json";

        # Pin an old version
        file_put_contents($manifest, '{"config":{"platform":{"php":"7.4.0"}}}');

        # Run both project configurations
        foreach([
            true,
            false
        ] as $hasManifest){

            # Test the default when Composer has not been configured
            if(!$hasManifest)

                # Remove the temporary manifest
                unlink($manifest);

            # Request Docker execution
            [$status, , $error] = $this->_run("CrazyCommand", [
                "--docker",
                "--yes",
                "version"
            ]);

            # Require a successful mock invocation
            $this->assertSame(0, $status, $error);

            # Inspect the most recent container command
            $calls = $this->_calls();

            # Check the minimum version
            $this->assertContains("crazyphp-cli:php8.3-node22", end($calls));

        }

    }

    /**
     * Test Invalid Platform Format
     *
     * Refuse malformed platform versions before building images.
     *
     * @return void
     */
    public function testInvalidPlatformFormat():void {

        # Provide an invalid platform
        file_put_contents($this->_root."/composer.json", '{"config":{"platform":{"php":"next"}}}');

        # Request Docker execution
        [$status, , $error] = $this->_run("CrazyCommand", [
            "--docker",
            "--yes",
            "version"
        ]);

        # Check the exit code
        $this->assertSame(1, $status);

        # Check the diagnostic
        $this->assertStringContainsString("config.platform.php", $error);

        # Verify the mock client never started a build
        $this->assertCount(1, $this->_calls());

    }

    /**
     * Test Missing Docker Socket
     *
     * Reject missing sockets and failed context lookups during container setup.
     *
     * @return void
     */
    public function testMissingDockerSocket():void {

        # Request Docker management
        $arguments = [
            "new",
            "--docker",
            "--yes"
        ];

        # Supply a missing local endpoint
        [$status, , $error] = $this->_run("CrazyDocker", $arguments, "", [
            "DOCKER_HOST"    =>  "unix://".$this->_root."/missing.sock"
        ]);

        # Check missing socket rejection
        $this->assertSame(1, $status);

        # Check the socket diagnostic
        $this->assertStringContainsString("Docker socket not found", $error);

        # Fail endpoint discovery
        [$status, , $error] = $this->_run("CrazyDocker", $arguments, "", [
            "FAIL_COMMAND"    =>  "context"
        ]);

        # Check inspection failure
        $this->assertSame(1, $status);

        # Check the inspection diagnostic
        $this->assertStringContainsString("Could not inspect the Docker runtime", $error);

    }

    /**
     * Test No Selected Command
     *
     * Present CLI help when invoked without an action.
     *
     * @return void
     */
    public function testNoSelectedCommand():void {

        # Invoke the main entrypoint
        [$status, $output, $error] = $this->_run("CrazyCommand", []);

        # Verify normal completion
        $this->assertSame(0, $status, $error);

        # Check help mentions the version command
        $this->assertStringContainsString("version", $output);

    }

    /**
     * Test Windows Extension Symlink
     *
     * Refuse symlink installation when the current platform is Windows.
     *
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testWindowsExtensionSymlink():void {

        # Simulate the Windows host marker in this process only
        putenv("HTTP_USER_AGENT=Windows");

        # Request a linked installation
        $command = new \CrazyPHP\Model\Extension\Create([
            "extension"    =>  [
                [
                    "name"     =>  "symlink",
                    "value"    =>  true
                ]
            ]
        ]);

        # Check the platform restriction
        $this->expectExceptionMessage("Symlink with Windows OS");

        # Validate the selection
        $command->runCheckOs();

    }

    /**
     * Test Static Choices
     *
     * Return configured choices directly without consulting a provider.
     *
     * @return void
     */
    public function testStaticChoices():void {

        # Prepare two options
        $choices = [
            "a"    =>  "First",
            "b"    =>  "Second"
        ];

        # Check static choices
        $this->assertSame($choices, \CrazyPHP\Cli\Form::getChoices([
            "select"    =>  $choices
        ]));

        # Check an empty named result
        $this->assertSame([], (new \CrazyPHP\Cli\Form())->getResult(true));

    }

    /**
     * Test Declined Project Deletion
     *
     * Show the scope of deletion and leave all files untouched after cancellation.
     *
     * @return void
     */
    public function testDeclinedProjectDeletion():void {

        # Keep a project marker
        file_put_contents($this->_root."/.env", "preserved");

        # Accept startup and decline deletion
        [$status, $output, $error] = $this->_run(
            "CrazyCommand",
            [
                "delete",
                "project"
            ],
            "yes\nno\n"
        );

        # Check normal exit
        $this->assertSame(0, $status, $error);

        # Check the cleanup warning
        $this->assertStringContainsString("local database data", $output);

        # Check cancellation
        $this->assertStringContainsString("Action canceled", $output);

        # Check local settings
        $this->assertSame("preserved", file_get_contents($this->_root."/.env"));

    }

    /**
     * Test Declined Partial Creation
     *
     * Cancel after entering a valid partial name.
     *
     * @return void
     */
    public function testDeclinedPartialCreation():void {

        # Provide the name and decline creation
        [$status, $output, $error] = $this->_run(
            "CrazyCommand",
            [
                "new",
                "partial"
            ],
            "yes\nBadge\nno\n"
        );

        # Check normal exit
        $this->assertSame(0, $status, $error);

        # Check cancellation
        $this->assertStringContainsString("Action canceled", $output);

        # Verify no script was created
        $this->assertFileDoesNotExist($this->_root."/app/Environment/Partials/Badge.ts");

    }

}
