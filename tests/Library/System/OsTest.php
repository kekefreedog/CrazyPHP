<?php declare(strict_types=1);
/**
 * Operating System Test
 *
 * Exercise platform detection and host aliases with local fixtures.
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
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Library\File\Fixtures\Commands;
use CrazyPHP\Exception\CrazyException;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Library\System\Os;

/**
 * Operating System Test
 *
 * Exercise platform detection and host aliases with local fixtures.
 */
class OsTest extends TestCase {

    /**
     * Operating System
     *
     * Resolve the host path from isolated platform hints.
     *
     * @return void
     */
    public function testOperatingSystem():void {

        # Capture the current process environment
        $variables = ["HTTP_USER_AGENT", "VSCODE_GIT_ASKPASS_NODE", "WINDIR", "OS"];

        # Save each original value
        $previous = array_map("getenv", $variables);

        try {

            # Reset each platform hint
            foreach($variables as $key)

                # Clear this value
                putenv($key);

            # Use Linux by default
            $this->assertSame("linux", Os::getOs());

            # Select the Unix path
            $this->assertSame(Os::LINUX_HOST_PATH, Os::getHostPath());

            # Simulate a Windows directory
            putenv("WINDIR=C:\\Windows");

            # Detect Windows
            $this->assertSame("windows", Os::getOs());

            # Select the Windows path
            $this->assertSame(Os::WINDOWS_HOST_PATH, Os::getHostPath());

            # Clear the Windows hint
            putenv("WINDIR");

            # Supply a macOS editor path without a user agent
            putenv("VSCODE_GIT_ASKPASS_NODE=/fixture/MacOS/node");

            # Identify the editor runtime
            self::assertTrue(Os::isMac());

            # Remove the editor hint
            putenv("VSCODE_GIT_ASKPASS_NODE");

            # Simulate a Mac browser
            putenv("HTTP_USER_AGENT=Macintosh");

            # Detect macOS
            $this->assertSame("mac", Os::getOs());

            # Select the Mac path
            $this->assertSame(Os::MAC_HOST_PATH, Os::getHostPath());

        }finally{

            # Restore every original value
            foreach($variables as $index => $key)

                # Preserve unset variables
                putenv($previous[$index] === false ? $key : $key."=".$previous[$index]);

        }

    }

    /**
     * Host Aliases
     *
     * Ignore comments and accept indented host aliases.
     *
     * @return void
     */
    public function testHostAliases():void {

        # Use a temporary file instead of the system hosts file
        $hosts = new class extends Os {

            /** @var string Local fixture path */
            public static string $file;

            /**
             * Get the path of the temporary hosts file.
             *
             * @return string
             */
            public static function getHostPath():string {

                # Read the fixture path
                $result = self::$file;

                # Return result
                return $result;

            }

        };

        # Create an isolated fixture
        $hosts::$file = tempnam(sys_get_temp_dir(), "hosts");

        try {

            # Include disabled and active names
            file_put_contents($hosts::$file, "# 127.0.0.1 old\n  127.0.0.1\tlocal alias # retired\n");

            # Find the second alias
            $this->assertTrue($hosts::isInHostsFile("127.0.0.1", "alias"));

            # Ignore disabled names
            $this->assertFalse($hosts::isInHostsFile("127.0.0.1", "old"));

            # Ignore trailing comments
            $this->assertFalse($hosts::isInHostsFile("127.0.0.1", "retired"));

            # Require the same address
            $this->assertFalse($hosts::isInHostsFile("127.0.0.2", "alias"));

        }finally{

            # Delete the local fixture
            unlink($hosts::$file);

        }

        # Expect a missing file error
        $this->expectException(CrazyException::class);

        # Read the deleted fixture
        $hosts::isInHostsFile("127.0.0.1", "local");

    }

    /**
     * Test Platform Commands
     *
     * Record host updates and processor queries without accessing the system.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPlatformCommands():void {

        # Capture command execution in this process only
        require __DIR__."/../File/fixtures/Commands.php";

        # Use a fixture path on all platforms
        $platform = new class extends Os {

            /** @var string $platform Selected operating system */
            public static string $platform = "linux";

            /**
             * Get OS
             *
             * @return string Selected platform
             */
            public static function getOs():string {

                # Resolve the fixture platform
                $result = self::$platform;

                # Return the platform
                return $result;

            }

            /**
             * Get Host Path
             *
             * @return string Fixture hosts path
             */
            public static function getHostPath():string {

                # Use a synthetic file name
                $result = "hosts.fixture";

                # Return the fixture path
                return $result;

            }

        };

        # Simulate the output of the platform utility
        Commands::$output = "8\n";

        # Parse a positive Linux processor count
        self::assertSame(8, $platform::getCpuNumber());

        # Check the Linux utility
        self::assertSame("nproc", Commands::$calls[0]);

        # Report a successful Unix update
        self::assertTrue($platform::appendToHostsFile("127.0.0.1", "demo.test"));

        # Confirm both the alias and the selected hosts file
        self::assertSame("echo '127.0.0.1\tdemo.test' | sudo tee -a hosts.fixture", Commands::$calls[1]);

        # Simulate an empty response
        Commands::$output = "";

        # Select the macOS command
        $platform::$platform = "mac";

        # Keep at least one processor available
        self::assertSame(1, $platform::getCpuNumber());

        # Check the macOS utility
        self::assertSame("sysctl -n hw.ncpu", Commands::$calls[2]);

        # Simulate Windows
        $platform::$platform = "windows";

        # Supply a Windows line ending
        Commands::$output = "12\r\n";

        # Parse the returned count
        self::assertSame(12, $platform::getCpuNumber());

        # Verify the Windows processor query
        self::assertStringContainsString("wmic cpu", Commands::$calls[3]);

        # Simulate a write denial
        Commands::$status = 1;

        # Propagate the failed shell status
        self::assertFalse($platform::appendToHostsFile("127.0.0.1", "demo.test"));

        # Use Windows redirection
        self::assertSame("echo 127.0.0.1\tdemo.test >> hosts.fixture", Commands::$calls[4]);

    }

}
