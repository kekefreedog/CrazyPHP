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

}
