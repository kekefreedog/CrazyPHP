<?php declare(strict_types=1);
/**
 * Project File Tests
 *
 * Verify the application file lifecycle in disposable project trees.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\File;

/**
 * Dependances
 */
use CrazyPHP\Model\RouterType\Delete as RemoveRouterType;
use CrazyPHP\Model\Extension\Create as InstallExtension;
use CrazyPHP\Model\Extension\Delete as RemoveExtension;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use CrazyPHP\Model\Config as ApplicationConfig;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\Extension\Extension;
use CrazyPHP\Library\Migration\Migration;
use Tests\Library\File\Fixtures\Commands;
use CrazyPHP\Library\Template\Handlebars;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\Structure;
use CrazyPHP\Core\File as CoreFile;
use CrazyPHP\Library\Router\Router;
use CrazyPHP\Library\File\Composer;
use CrazyPHP\Library\File\Package;
use CrazyPHP\Library\File\Docker;
use CrazyPHP\Library\File\Config;
use CrazyPHP\Library\File\Front;
use CrazyPHP\Core\Media\Favicon;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Asset;
use CrazyPHP\Model\Env;

/**
 * Project Files Test
 *
 * Exercise real templates, asset lookups and manifest changes without touching the checkout.
 */
class ProjectFilesTest extends TestCase {

    /** @var string $_root Isolated application root */
    private string $_root;

    /** @var array|null $_previousConfig Original application cache */
    private ?array $_previousConfig = null;

    /** Protected Methods
     ******************************************************
     */

    /**
     * Set Up
     *
     * Bind path aliases to a private fixture.
     *
     * @return void
     */
    protected function setUp():void {

        # Preserve the surrounding application cache
        $this->_previousConfig = $GLOBALS[Config::PREFIX] ?? null;

        # Start with a clean configuration
        unset($GLOBALS[Config::PREFIX]);

        # Prepare a unique application path
        $this->_root = sys_get_temp_dir()."/crazy-files-".bin2hex(random_bytes(6));

        # Create the configuration directory
        mkdir($this->_root."/config", 0700, true);

        # Keep all generated data in the temporary application
        Env::set([
            "app_root"           =>  $this->_root,
            "crazyphp_root"      =>  dirname(__DIR__, 3),
            "config_location"    =>  "@app_root/config",
            "cache_driver"       =>  "Files"
        ]);

    }

    /**
     * Tear Down
     *
     * Release the temporary environment.
     *
     * @return void
     */
    protected function tearDown():void {

        # Release path aliases
        Env::reset();

        # Restore the previous application cache
        if($this->_previousConfig !== null)

            # Reinstate cached values
            $GLOBALS[Config::PREFIX] = $this->_previousConfig;
        else

            # Remove fixture values
            unset($GLOBALS[Config::PREFIX]);

        # Remove the isolated directory
        File::removeWithin(dirname($this->_root), basename($this->_root));

    }

    /** Public Methods
     ******************************************************
     */

    /**
     * Test Template Lifecycle
     *
     * Compare the preview with the tree created by each supported parser.
     *
     * @param string $extension Template format
     * @return void
     */
    #[TestWith([
        "json"
    ])]
    #[TestWith([
        "yml"
    ])]
    #[TestWith([
        "php"
    ])]
    public function testTemplateLifecycle(string $extension):void {

        # Supply a file for the copy directive
        file_put_contents($this->_root."/seed.txt", "original");

        # Describe a nested tree with a copied file and an empty placeholder
        $schema = [
            "Structure"    =>  [
                "@root"    =>  [
                    "folders"    =>  [
                        "reports"    =>  [
                            "files"    =>  [
                                "notes.txt"    =>  null,
                                "copy.txt"     =>  [
                                    "source"    =>  $this->_root."/seed.txt"
                                ]
                            ],
                            "folders"    =>  [
                                "drafts"    =>  []
                            ]
                        ]
                    ]
                ]
            ]
        ];

        # Serialize equivalent templates in the supported formats
        $template = match($extension){
            "php"    =>  "<?php\nreturn ".var_export($schema, true).";\n",
            "yml"    =>  \Symfony\Component\Yaml\Yaml::dump($schema, 12),
            default  =>  json_encode($schema, JSON_THROW_ON_ERROR)
        };

        # Save the template beside the output directory
        file_put_contents($this->_root."/tree.".$extension, $template);

        # Resolve the root placeholder and normalize the action
        $tree = new Structure($this->_root, "{{root}}/tree.".$extension, "CREATE");

        # Verify the configured source
        $this->assertSame($this->_root."/tree.".$extension, $tree->getTemplate());

        # Confirm the target
        $this->assertSame($this->_root, $tree->getRoot());

        # Normalize the action
        $this->assertSame("create", $tree->getAction());

        # Create the directories and files
        $tree->run();

        # Compare the preview with a recursive filesystem scan
        $preview = Structure::getFileTreeSimple($tree->getStructure());

        # Inspect the generated subtree
        $this->assertEquals($preview["reports"], Structure::getFileTreeSimple($this->_root."/reports"));

        # Confirm the copied contents
        $this->assertSame("original", file_get_contents($this->_root."/reports/copy.txt"));

        # Edit a placeholder as an application developer would
        file_put_contents($this->_root."/reports/notes.txt", "local");

        # Change the source for the next update
        file_put_contents($this->_root."/seed.txt", "revised");

        # Switch to update mode
        $tree->setAction("update");

        # Reapply the template
        $tree->run();

        # Preserve the edited placeholder
        $this->assertSame("local", file_get_contents($this->_root."/reports/notes.txt"));

        # Refresh the copy
        $this->assertSame("revised", file_get_contents($this->_root."/reports/copy.txt"));

        # Remove the disposable tree
        $tree->setAction("delete");

        # Apply the removal
        $tree->run();

        # Confirm that nested directories disappeared
        $this->assertDirectoryDoesNotExist($this->_root."/reports");

        # Preserve the original source outside the generated tree
        $this->assertFileExists($this->_root."/seed.txt");

    }

    /**
     * Test Invalid Template
     *
     * Reject a template without a root declaration before creating files.
     *
     * @param string $extension Template format
     * @param string $content Invalid template
     * @return void
     */
    #[TestWith([
        "json",
        '{"Structure":{}}'
    ])]
    #[TestWith([
        "yml",
        "Structure: {}\n"
    ])]
    #[TestWith([
        "php",
        "<?php return [];"
    ])]
    public function testInvalidTemplate(string $extension, string $content):void {

        # Prepare the invalid template
        $path = $this->_root."/tree.".$extension;

        # Save the fixture
        file_put_contents($path, $content);

        # Require a framework error
        $this->expectException(CrazyException::class);

        # Report the failing template
        $this->expectExceptionMessage($path);

        # Attempt creation
        (new Structure($this->_root, $path))->run();

    }

    /**
     * Test Asset Lookup
     *
     * Read a registered file directly and through a named selection.
     *
     * @return void
     */
    public function testAssetLookup():void {

        # Create two distinct text assets
        file_put_contents($this->_root."/draft.txt", "First draft\n");

        # Supply the final version
        file_put_contents($this->_root."/final.txt", "Approved\n");

        # Register nested paths through the public asset configuration
        file_put_contents($this->_root."/config/Asset.yml", "Asset:\n  docs:\n    draft: '@app_root/draft.txt'\n    final: '@app_root/final.txt'\n");

        # Refresh the manifest
        Asset::registerConfig(true);

        # Use the normal cached lookup
        $asset = new Asset();

        # Select a nested path
        $draft = $asset->get("docs/draft");

        # Verify the calculated metadata
        $this->assertTrue($draft["exists"]);

        # Check the resolved content type
        $this->assertSame("text/plain", $asset->getMimeType());

        # Open the selected file
        $file = $asset->open();

        # Always close the stream
        try{

            # Read the expected bytes
            $this->assertSame("First draft\n", stream_get_contents($file));

        }finally{

            # Release the file handle
            fclose($file);

        }

        # Select the entire group
        $collection = $asset->get("docs");

        # Preserve both entries
        $this->assertCount(2, $collection);

        # Retrieve the final version through its qualified key
        $this->assertSame($this->_root."/final.txt", $asset->getPath("docs.final"));

        # Reject a key outside the selection
        $this->expectException(CrazyException::class);

        # Select a nonexistent item
        $asset->getMimeType("docs.missing");

    }

    /**
     * Test Directory Rescan
     *
     * Detect changed contents across repeated scans in the same process.
     *
     * @return void
     */
    public function testDirectoryRescan():void {

        # Start with an empty directory
        $directory = $this->_root."/config";

        # Read an empty tree
        $this->assertSame([], Structure::getFileTreeSimple($directory));

        # Add a hidden file
        file_put_contents($directory."/.env.test", "mode=fixture");

        # Revisit the same path
        $this->assertSame([
            ".env.test"    =>  null
        ], Structure::getFileTreeSimple($directory));

        # Keep the missing path distinct from the empty directory
        $this->assertFalse(Structure::getFileTreeSimple($directory."/missing"));

    }

    /**
     * Test Manifest Changes
     *
     * Keep npm and Composer dependency edits scoped to the requested manifest.
     *
     * @return void
     */
    public function testManifestChanges():void {

        # Create an npm manifest
        Package::create("package.json");

        # Add an application script and a standard version
        Package::set([
            "version"    =>  "2.0.0",
            "scripts"    =>  [
                "preview"    =>  "vite preview"
            ]
        ]);

        # Replace an existing nested field
        Package::setValue("scripts.preview", "vite preview --open", false);

        # Leave missing scripts alone in update mode
        Package::setValue("scripts.missing", "unused", false);

        # Record the framework version used for bundling
        Package::setValue("devDependencies.crazyphp", "^1.4.3");

        # Check the updated version
        $this->assertSame("2.0.0", Package::read("version"));

        # Confirm that the script is discoverable
        $this->assertContains("preview", Package::getScriptsName());

        # Confirm nested changes survived serialization
        $this->assertSame([
            "preview"    =>  "vite preview --open"
        ], Package::read("scripts"));

        # Check an absent script
        $this->assertFalse(Package::hasScript("missing"));

        # Verify the inserted script
        $this->assertTrue(Package::hasScript("preview"));

        # Prepare an independent Composer manifest
        file_put_contents($this->_root."/composer.json", '{"name":"example/app","require":{"php":"^8.3"}}');

        # Declare the PHP framework without contacting a registry
        Composer::requirePackageWithSpecificVersion("kzarshenas/crazyphp", "^1.4.3", false, false);

        # Verify the version is retained
        $this->assertSame("^1.4.3", Composer::get("require")["kzarshenas/crazyphp"]);

        # Add a second dependency
        Composer::requirePackageWithSpecificVersion("example/test", "", false, false);

        # Remove it while ignoring an absent dependency
        Composer::removePackage([
            "example/test",
            "example/missing"
        ], false);

        # Keep only the existing project requirements
        $this->assertEquals([
            "php"                     =>  "^8.3",
            "kzarshenas/crazyphp"    =>  "^1.4.3"
        ], Composer::get("require"));

        # Preserve the npm manifest across all Composer changes
        $this->assertSame([
            "crazyphp"    =>  "^1.4.3"
        ], Package::read("devDependencies"));

    }

    /**
     * Test Configuration Edits
     *
     * Read cached and persisted values after each configuration update.
     *
     * @return void
     */
    public function testConfigurationEdits():void {

        # Prepare the original project settings
        $path = $this->_root."/config/Reports.json";

        # Store two adjacent options
        file_put_contents($path, '{"Reports":{"format":"pdf","draft":true}}');

        # Resolve the current configuration file
        $this->assertTrue(Config::exists("Reports"));

        # Read a nested value
        $this->assertSame("pdf", Config::getValue("Reports.format"));

        # Include the parent file timestamp
        $this->assertSame(filemtime($path), Config::getLastModified("Reports.format")->getTimestamp());

        # Append an independent setting
        Config::set("Reports.title", "Annual");

        # Change the format
        Config::setValue("Reports.format", "csv");

        # Remove an obsolete option
        Config::removeValue("Reports.draft");

        # Require the in-memory lookup to see the new format
        $this->assertSame("csv", Config::getValue("Reports.format"));

        # Verify the saved document independently
        $this->assertEquals([
            "Reports"    =>  [
                "title"     =>  "Annual",
                "format"    =>  "csv"
            ]
        ], json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));

    }

    /**
     * Test Package Commands
     *
     * Record package management commands without a registry or container runtime.
     *
     * @return void
     */
    public function testPackageCommands():void {

        # Require a Unix shell for the recording executable
        if(DIRECTORY_SEPARATOR !== "/")

            # Omit the shell fixture on other platforms
            $this->markTestSkipped("Requires a POSIX shell");

        # Point the command prefix at the disposable application
        file_put_contents($this->_root."/config/App.json", json_encode([
            "App"    =>  [
                "root"     =>  $this->_root,
                "local"    =>  [
                    "npm"    =>  true
                ]
            ]
        ], JSON_THROW_ON_ERROR));

        # Keep the original process search path
        $path = getenv("PATH");

        # Prepare a recording binary
        $tool = $this->_root."/npm";

        # Capture the arguments from each child process
        file_put_contents($tool, <<<'SH'
#!/bin/sh
printf '%s\n' "$*" >> "$0.calls"
case "$*" in
    *unavailable*) exit 7 ;;
esac
SH
        );

        # Allow local execution
        chmod($tool, 0700);

        # Restrict command resolution to this temporary directory
        putenv("PATH=".$this->_root);

        # Restore the environment even after a failure
        try{

            # Install the project dependencies
            Package::installDependencies();

            # Update the project dependencies
            Package::updateDependencies();

            # Add a development tool
            Package::addDependency("tool", "2.1.0", true);

            # Update by package name
            Package::updateDependency("tool");

            # Request a specific release
            Package::updateDependency("tool", "2.2.0");

            # Remove the package
            Package::removeDependencies("tool");

            # Verify the exact project and flags supplied to npm
            $this->assertSame([
                "--prefix ".$this->_root." i",
                "--prefix ".$this->_root." up",
                "--prefix ".$this->_root." i tool@2.1.0 --save-dev",
                "--prefix ".$this->_root." up tool",
                "--prefix ".$this->_root." i tool@2.2.0",
                "--prefix ".$this->_root." r tool"
            ], file($tool.".calls", FILE_IGNORE_NEW_LINES));

            # Require failed commands to be reported
            $this->expectException(CrazyException::class);

            # Simulate the missing dependency
            Package::addDependency("unavailable");

        }finally{

            # Restore the caller's search path
            putenv($path === false ? "PATH" : "PATH=".$path);

        }

    }

    /**
     * Test Composer Updates
     *
     * Preserve sibling keys while replacing a nested value.
     *
     * @return void
     */
    public function testComposerUpdates():void {

        # Prepare a project with an existing build script
        file_put_contents($this->_root."/composer.json", '{"scripts":{"build":["one","two"],"test":"phpunit"}}');

        # Replace the script with a shorter list
        Composer::setValue("scripts.build", [
            "new"
        ], false);

        # Keep the second script and remove obsolete steps
        $this->assertSame([
            "build"    =>  [
                "new"
            ],
            "test"     =>  "phpunit"
        ], Composer::read("scripts"));

    }

    /**
     * Test Composer Search
     *
     * Reject unsuccessful searches before modifying the application manifest.
     *
     * @return void
     */
    public function testComposerSearch():void {

        # Restrict the executable fixture to POSIX systems
        if(DIRECTORY_SEPARATOR !== "/")

            # Skip systems without a POSIX shell
            self::markTestSkipped("Requires a POSIX shell");

        # Start with a known application manifest
        $file = $this->_root."/composer.json";

        # Preserve the exact bytes for comparison
        $manifest = '{"require":{"php":"^8.3"}}';

        # Write the isolated manifest
        file_put_contents($file, $manifest);

        # Emulate Composer JSON output without contacting a registry
        file_put_contents($this->_root."/composer", <<<'SH'
#!/bin/sh
case "$5" in
    demo/found) echo '[{"name":"demo/found-extra"},{"name":"demo/found","description":"Example"}]' ;;
    demo/failed) echo '[{"name":"demo/failed"}]'; exit 1 ;;
    demo/empty) echo '[]' ;;
    demo/invalid) echo 'Invalid response' ;;
    *) echo '[{"name":"demo/missing-extra","description":"demo/missing"}]' ;;
esac
SH
        );

        # Make the local search command executable
        chmod($this->_root."/composer", 0700);

        # Preserve the current executable path
        $path = getenv("PATH");

        # Isolate all searches
        try{

            # Allow only the local Composer fixture
            putenv("PATH=".$this->_root);

            # Look beyond the first search result
            self::assertTrue(Composer::checkPackageExists("demo/found"));

            # Ignore a partial name and an exact match in a description
            self::assertFalse(Composer::checkPackageExists("demo/missing"));

            # Reject a failed command even when it printed an exact match
            self::assertFalse(Composer::checkPackageExists("demo/failed"));

            # Handle an empty result set
            self::assertFalse(Composer::checkPackageExists("demo/empty"));

            # Reject invalid JSON
            self::assertFalse(Composer::checkPackageExists("demo/invalid"));

            # Check both public dependency entrypoints without updating Composer
            foreach([
                static fn() => Composer::requirePackage("demo/missing", updateComposer: false, file: $file),
                static fn() => Composer::requirePackageWithSpecificVersion("demo/missing", updateComposer: false, file: $file)
            ] as $requirePackage){

                # Require the lookup to fail before a manifest write
                try{

                    # Request the missing dependency
                    $requirePackage();

                    # Reject a silent update
                    self::fail("A missing package was accepted.");

                }catch(CrazyException $exception){

                    # Identify the rejected package
                    self::assertStringContainsString("demo/missing", $exception->getMessage());

                }

                # Preserve the complete manifest
                self::assertSame($manifest, file_get_contents($file));

            }

        }finally{

            # Restore the original executable path
            putenv($path === false ? "PATH" : "PATH=".$path);

        }

    }

    /**
     * Test Extension Lifecycle
     *
     * Install a bundled extension and preserve the edited files on removal.
     *
     * @return void
     */
    public function testExtensionLifecycle():void {

        # Limit the recording binary to supported systems
        if(DIRECTORY_SEPARATOR !== "/")

            # Omit the shell fixture
            $this->markTestSkipped("Requires a POSIX shell");

        # Set up an application with an unrelated extension
        file_put_contents($this->_root."/config/Extension.json", '{"Extension":{"installed":{"Existing":{"name":"Existing"}}}}');

        # Preserve the application's own dependency
        file_put_contents($this->_root."/composer.json", '{"require":{"php":"^8.3"}}');

        # Simulate the Composer registry lookup and record update commands
        file_put_contents($this->_root."/composer", <<<'SH'
#!/bin/sh
printf '%s\n' "$*" >> "$0.calls"
case "$1" in
    search) echo '[{"name":"phpunit/phpunit"}]' ;;
    u) exit 0 ;;
    *) exit 1 ;;
esac
SH
        );

        # Make the recording executable available
        chmod($this->_root."/composer", 0700);

        # Keep the original search path
        $path = getenv("PATH");

        # Use the same input structure as the command wizard
        $inputs = [
            "extension"    =>  [
                [
                    "name"     =>  "name",
                    "value"    =>  [
                        "CrazyTest"
                    ]
                ],
                [
                    "name"     =>  "symlink",
                    "value"    =>  false
                ]
            ]
        ];

        # Keep the process environment local to this test
        try{

            # Allow only the recording command
            putenv("PATH=".$this->_root);

            # Install the bundled test extension with the real lifecycle
            (new InstallExtension($inputs))->run();

            # Inspect the project registry
            $this->assertContains("CrazyTest", Extension::getAllInstalled(true));

            # Require a copy of the bundled script
            $this->assertFileEquals(
                dirname(__DIR__, 3)."/resources/Extensions/CrazyTest/script/DryTest.php",
                $this->_root."/tests/Basic/DryTest.php"
            );

            # Include the extension dependency
            $this->assertArrayHasKey("phpunit/phpunit", Composer::get("require"));

            # Simulate a user edit in the generated application
            file_put_contents($this->_root."/phpunit.xml", "local changes");

            # Prevent an accidental reinstall
            try{

                # Request the installed extension again
                (new InstallExtension($inputs))->run();

                # Require a conflict
                $this->fail("Expected an installed extension conflict");

            }catch(CrazyException $exception){

                # Report the installed extension
                $this->assertStringContainsString("already installed", $exception->getMessage());

            }

            # Remove the extension
            (new RemoveExtension($inputs))->run();

            # Keep unrelated extensions registered
            $this->assertSame([
                "Existing"
            ], Extension::getAllInstalled(true));

            # Preserve the application's own PHP requirement
            $this->assertSame([
                "php"    =>  "^8.3"
            ], Composer::get("require"));

            # Remove the copied script
            $this->assertFileDoesNotExist($this->_root."/tests/Basic/DryTest.php");

            # Find the saved copy of the local edit
            $backups = glob($this->_root."/.trash/Extension/CrazyTest/phpunit.xml_*");

            # Keep a single backup
            $this->assertCount(1, $backups);

            # Preserve the user's edit in the backup
            $this->assertSame("local changes", file_get_contents($backups[0]));

            # Perform only the expected dependency operations
            $this->assertSame([
                "search -N --format=json -- phpunit/phpunit",
                "u",
                "u"
            ], file($this->_root."/composer.calls", FILE_IGNORE_NEW_LINES));

        }finally{

            # Restore the search path
            putenv($path === false ? "PATH" : "PATH=".$path);

        }

    }

    /**
     * Test Asset Access Without A Selection
     *
     * @param string $operation Asset operation
     * @return void
     */
    #[TestWith([
        "open"
    ])]
    #[TestWith([
        "getPath"
    ])]
    #[TestWith([
        "getMimeType"
    ])]
    public function testAssetAccessWithoutSelection(string $operation):void {

        # Start without an active file
        $asset = new Asset();

        # An empty query should leave the selection empty
        $this->assertSame([], $asset->get());

        # Require a framework error before any filesystem access
        $this->expectException(CrazyException::class);

        # Explain the missing selection
        $this->expectExceptionMessage("Please search media");

        # Try to access the current selection
        $asset->{$operation}();

    }

    /**
     * Test Asset Collection
     *
     * @return void
     */
    public function testAssetCollection():void {

        # Create two documents with distinct contents
        file_put_contents($this->_root."/draft.txt", "Draft\n");

        # Add the public document
        file_put_contents($this->_root."/public.txt", "Public\n");

        # Define a group with named entries
        file_put_contents($this->_root."/config/Asset.yml", "Asset:\n  docs:\n    draft: '@app_root/draft.txt'\n    public: '@app_root/public.txt'\n");

        # Rebuild metadata from the temporary project
        Asset::registerConfig(true);

        # Select a custom context for document lookups
        $asset = new Asset();

        # Set the root namespace
        $asset->setContext("Reports");

        # Append the specific document class
        $asset->appendContext("App\\Invoice");

        # Use the short class name in the context
        $this->assertSame("Reports.Collection.Invoice", $asset->getContext());

        # Select a single file by path
        $relative = $asset->get("docs/public");

        # Resolve the current file directly
        $this->assertSame($this->_root."/public.txt", $asset->getPath());

        # A qualified key must advance past the Asset namespace
        $this->assertSame($relative, $asset->get("Asset.docs.public"));

        # Resolve the same file with slash separators
        $asset->get("Asset/docs/public");

        # Keep the qualified selection usable by file operations
        $this->assertSame($this->_root."/public.txt", $asset->getPath());

        # Switch to a collection
        $asset->get("docs");

        # Read metadata for the named member
        $this->assertSame("text/plain", $asset->getMimeType("docs.public"));

        # Open the selected document by its qualified name
        $stream = $asset->open("docs.public");

        # Release the stream even if the contents differ
        try{

            # Read the public version
            $this->assertSame("Public\n", stream_get_contents($stream));

        }finally{

            # Close the temporary document
            fclose($stream);

        }

        # Check both ways of resolving an unknown document
        foreach([
            "getPath",
            "open"
        ] as $operation){

            # Reject missing entries within a valid collection
            try{

                # Request an unknown member
                $asset->{$operation}("docs.unknown");

                # Prevent fallback to the first file
                $this->fail("An unknown document must be rejected");

            }catch(CrazyException $exception){

                # Report the invalid name separately from an empty selection
                $this->assertStringContainsString("not found in result", $exception->getMessage());

            }

        }

    }

    /**
     * Test Invalid Structure Settings
     *
     * @param string $root Relative destination
     * @param string $template Template name
     * @param string $action Requested operation
     * @param string $message Expected diagnostic
     * @return void
     */
    #[TestWith([
        "/absent",
        "tree.txt",
        "create",
        "Root directory"
    ])]
    #[TestWith([
        "",
        "absent.txt",
        "create",
        "doesn't exists"
    ])]
    #[TestWith([
        "",
        "tree.txt",
        "unknown",
        "Action given"
    ])]
    #[TestWith([
        "",
        "tree.txt",
        "create",
        "Template Mime type"
    ])]
    public function testInvalidStructureSettings(string $root, string $template, string $action, string $message):void {

        # Supply a readable but unsupported template
        file_put_contents($this->_root."/tree.txt", "Plain text\n");

        # Require a controlled failure
        $this->expectException(CrazyException::class);

        # Check which input was rejected
        $this->expectExceptionMessage($message);

        # Validate settings before generating the project
        (new Structure($this->_root.$root, $this->_root."/".$template, $action))->run();

    }

    /**
     * Test Invalid Structure Schemas
     *
     * @param string $operation Structure operation
     * @param string|array $schema Configuration or file alias
     * @param string $message Expected diagnostic
     * @return void
     */
    #[TestWith([
        "create",
        [],
        "Schema given"
    ])]
    #[TestWith([
        "check",
        "@app_root/missing.json",
        "Path of the schema"
    ])]
    #[TestWith([
        "check",
        "@app_root/notes.txt",
        "File type of schema"
    ])]
    #[TestWith([
        "create",
        "@app_root/tree.json",
        "Schema content"
    ])]
    #[TestWith([
        "check",
        "@app_root/tree.json",
        "Schema content"
    ])]
    #[TestWith([
        "remove",
        "@app_root/tree.json",
        "Schema content"
    ])]
    public function testInvalidStructureSchemas(string $operation, string|array $schema, string $message):void {

        # Provide an unsupported document
        file_put_contents($this->_root."/notes.txt", "Read me\n");

        # Provide a supported document with the wrong root
        file_put_contents($this->_root."/tree.json", '{"Other":{}}');

        # Guard all operations against unusable schemas
        $this->expectException(CrazyException::class);

        # Distinguish invalid inputs from unreadable files
        $this->expectExceptionMessage($message);

        # Apply the requested operation to the invalid schema
        Structure::{$operation}($schema);

    }

    /**
     * Test Missing Configuration
     *
     * @param string $operation Configuration operation
     * @return void
     */
    #[TestWith([
        "set"
    ])]
    #[TestWith([
        "setValue"
    ])]
    #[TestWith([
        "removeValue"
    ])]
    #[TestWith([
        "getLastModified"
    ])]
    public function testMissingConfiguration(string $operation):void {

        # Expect an application error for the absent file
        $this->expectException(CrazyException::class);

        # Report the missing configuration group
        $this->expectExceptionMessage('No config file found for "Reports"');

        # Access a nested setting with no parent file
        Config::{$operation}("Reports.format");

    }

    /**
     * Test Ambiguous Configuration
     *
     * @param "set"|"setValue"|"removeValue" $operation Write operation
     * @return void
     */
    #[TestWith([
        "set"
    ])]
    #[TestWith([
        "setValue"
    ])]
    #[TestWith([
        "removeValue"
    ])]
    public function testAmbiguousConfiguration(string $operation):void {

        # Prepare independent files with the same configuration name
        $json = '{"Reports":{"format":"pdf"}}';

        # Supply a conflicting file in a second supported format
        $yaml = "Reports:\n  format: csv\n";

        # Register the original file
        file_put_contents($this->_root."/config/Reports.json", $json);

        # Register the conflicting file
        file_put_contents($this->_root."/config/Reports.yml", $yaml);

        # Require explicit resolution before any write
        try{

            # Attempt to change the shared setting
            match($operation){
                "set"            => Config::set("Reports.format"),
                "setValue"       => Config::setValue("Reports.format"),
                "removeValue"    => Config::removeValue("Reports.format")
            };

            # Prevent silent selection based on directory order
            $this->fail("Ambiguous configuration must be rejected");

        }catch(CrazyException $exception){

            # Identify the conflict
            $this->assertStringContainsString('Conflict of config file with the same name for "Reports"', $exception->getMessage());

        }

        # Preserve the JSON document
        $this->assertSame($json, file_get_contents($this->_root."/config/Reports.json"));

        # Preserve the YAML document
        $this->assertSame($yaml, file_get_contents($this->_root."/config/Reports.yml"));

    }

    /**
     * Test Configuration Key Creation
     *
     * @return void
     */
    public function testConfigurationKeyCreation():void {

        # Create a configuration with no export settings
        $path = $this->_root."/config/Reports.json";

        # Start with a single setting
        file_put_contents($path, '{"Reports":{"draft":true}}');

        # Refuse to create an unknown key
        Config::setValue("Reports.export.format", "pdf", false);

        # Keep the original file intact
        $this->assertSame('{"Reports":{"draft":true}}', file_get_contents($path));

        # Allow creation of the missing section
        Config::setValue("Reports.export.format", "csv");

        # Select both a new and an existing value
        $this->assertEquals([
            "Reports"    =>  [
                "draft"     =>  true,
                "export"    =>  [
                    "format"    =>  "csv"
                ]
            ]
        ], Config::get([
            "Reports.export.format",
            "Reports.draft"
        ]));

    }

    /**
     * Test Application Dependencies
     *
     * @return void
     */
    public function testApplicationDependencies():void {

        # Start from an isolated manifest
        file_put_contents($this->_root."/composer.json", '{"require":{"php":"^8.3"}}');

        # Add an unconstrained package without running Composer
        Composer::requirePackage("vendor/first", false, false);

        # Add a second package with an explicit range
        Composer::requirePackageWithSpecificVersion("vendor/second", "^2.1", false, false);

        # Read both constraints
        $this->assertEquals([
            "php"              =>  "^8.3",
            "vendor/first"     =>  "*",
            "vendor/second"    =>  "^2.1"
        ], Composer::get("require"));

        # Remove a package while ignoring unknown entries
        Composer::removePackage([
            "vendor/first",
            "vendor/unknown"
        ], false);

        # Retain unrelated dependencies
        $this->assertEquals([
            "php"              =>  "^8.3",
            "vendor/second"    =>  "^2.1"
        ], Composer::get("require"));

        # Prepare independent frontend settings
        file_put_contents($this->_root."/package.json", '{"name":"example","scripts":{"custom":"echo test"}}');

        # Provide configuration for generated script names
        file_put_contents($this->_root."/config/Front.json", '{"Front":{}}');

        # Track the backend manifest during npm configuration
        $composer = file_get_contents($this->_root."/composer.json");

        # Use the project directory as the caller would
        $directory = getcwd();

        # Confine relative paths to the fixture
        try{

            # Enter the application
            chdir($this->_root);

            # Update the default npm manifest
            Package::update([
                "description"    =>  "Demo project"
            ]);

            # Add the framework as a build dependency
            Package::setCrazyphpPackage("^1.4");

        }finally{

            # Restore the original working directory
            chdir($directory);

        }

        # Do not change the Composer configuration
        $this->assertSame($composer, file_get_contents($this->_root."/composer.json"));

        # Apply the standard scripts
        Package::setDefaultScripts();

        # Inspect the saved application manifest
        $package = json_decode(file_get_contents($this->_root."/package.json"), true, flags: JSON_THROW_ON_ERROR);

        # Keep the update in the frontend manifest
        $this->assertSame("Demo project", $package["description"]);

        # Keep build dependencies in the development group
        $this->assertSame("^1.4", $package["devDependencies"]["crazyphp"]);

        # Retain existing project scripts
        $this->assertSame("echo test", $package["scripts"]["custom"]);

        # Reflect the available scripts in the application configuration
        $this->assertSame(array_keys(Package::DEFAULT_SCRIPTS), Config::getValue("Front.scripts"));

    }

    /**
     * Test Invalid Package Commands
     *
     * @param string $operation Composer method
     * @return void
     */
    #[TestWith([
        "requirePackage"
    ])]
    #[TestWith([
        "requirePackageWithSpecificVersion"
    ])]
    #[TestWith([
        "removePackage"
    ])]
    #[TestWith([
        "exec"
    ])]
    public function testInvalidPackageCommands(string $operation):void {

        # Require explicit package names and operations
        $this->expectException(CrazyException::class);

        # Reject empty input before invoking Composer
        Composer::{$operation}("");

    }

    /**
     * Test Configuration Creation
     *
     * @return void
     */
    public function testConfigurationCreation():void {

        # Define the application package
        file_put_contents($this->_root."/composer.json", '{"name":"example/demo","version":"1.0.0"}');

        # Generate the base settings from Composer metadata
        ApplicationConfig::setup("App");

        # Read the saved application document
        $data = File::open($this->_root."/config/App.yml");

        # Keep the application name
        $this->assertSame("example/demo", $data["App"]["name"]);

        # Use the standard web root
        $this->assertSame("public", $data["App"]["public"]);

        # Start without an extra configuration
        $this->assertFalse(ApplicationConfig::exists("Reports"));

        # Create a named configuration
        $path = ApplicationConfig::create("reports", [
            "limit"    =>  10
        ]);

        # Apply the standard file name
        $this->assertSame($this->_root."/config/Reports.yml", $path);

        # Find it through the public lookup
        $this->assertTrue(ApplicationConfig::exists("Reports"));

        # Verify the serialized settings
        $this->assertSame(10, File::open($path)["Reports"]["limit"]);

        # Prevent overwriting a project configuration
        $this->expectException(CrazyException::class);

        # Confirm which file already exists
        $this->expectExceptionMessage("already exists");

        # Repeat using the normalized name
        ApplicationConfig::create("Reports");

    }

    /**
     * Test Invalid Configuration Target
     *
     * @param string $name Configuration name
     * @param string $folder Destination folder
     * @param string $format Storage format
     * @param string $message Error category
     * @return void
     */
    #[TestWith([
        "Reports",
        "absent",
        "yml",
        "Folder"
    ])]
    #[TestWith([
        "",
        "config",
        "yml",
        "Name"
    ])]
    #[TestWith([
        "Reports",
        "config",
        "invalid",
        "Format"
    ])]
    public function testInvalidConfigurationTarget(string $name, string $folder, string $format, string $message):void {

        # Reject unusable destinations before writing a file
        $this->expectException(CrazyException::class);

        # Verify the failing parameter
        $this->expectExceptionMessage($message);

        # Apply the requested options
        ApplicationConfig::create($name, [], $this->_root."/".$folder, $format);

    }

    /**
     * Test Router Type Removal
     *
     * @return void
     */
    public function testRouterTypeRemoval():void {

        # Register two independent router types
        file_put_contents($this->_root."/config/Router.json", '{"Router":{"type":[{"name":"old"},{"name":"active"}]}}');

        # Locate the generated controllers
        $path = File::path(Router::getRouterTypePath());

        # Create the application folder
        mkdir($path, 0700, true);

        # Provide a controller to remove
        file_put_contents($path."/Old.php", "<?php\n");

        # Provide an unrelated controller
        file_put_contents($path."/Active.php", "<?php\n");

        # Verify both types are available for selection
        $this->assertSame([
            "old"       =>  "Old",
            "active"    =>  "Active"
        ], Router::getRouterTypeSummary());

        # Remove the obsolete type
        (new RemoveRouterType([
            "router"    =>  [
                [
                    "value"    =>  [
                        "old"
                    ]
                ]
            ]
        ]))->run();

        # Remove its controller
        $this->assertFileDoesNotExist($path."/Old.php");

        # Keep the other controller
        $this->assertFileExists($path."/Active.php");

        # Keep only the active configuration
        $this->assertSame([
            "active"    =>  "Active"
        ], Router::getRouterTypeSummary());

    }

    /**
     * Test Dependency Names
     *
     * @return void
     */
    public function testDependencyNames():void {

        # Include names starting with characters also found in node_modules
        $path = $this->_root."/package-lock.json";

        # Include a nested installation and a scoped package
        file_put_contents($path, json_encode([
            "packages"    =>  [
                ""                                           =>  [],
                "node_modules/lodash"                        =>  [
                    "license"    =>  "MIT"
                ],
                "node_modules/other/node_modules/debug"      =>  [
                    "license"    =>  "MIT"
                ],
                "node_modules/@example/data"                 =>  [
                    "license"    =>  "GPL-3.0"
                ]
            ]
        ], JSON_THROW_ON_ERROR));

        # Keep the actual names in dependency reports
        $this->assertSame([
            "lodash",
            "debug",
            "@example/data"
        ], array_column(Package::getDependencies($path), "name"));

        # Attribute the license finding to the correct package
        $this->assertSame([
            "@example/data"
        ], array_column(Package::detectNonCommercialDependecies($path), "name"));

    }

    /**
     * Test Migration Preview
     *
     * @return void
     */
    public function testMigrationPreview():void {

        # Create a configuration with one absolute and one relative path
        $path = $this->_root."/config/Paths.json";

        # Preserve the input for comparison
        $original = json_encode([
            "absolute"    =>  $this->_root."/public",
            "relative"    =>  "public"
        ], JSON_THROW_ON_ERROR);

        # Save the file in the project
        file_put_contents($path, $original);

        # Prepare a migration without executing it
        $migration = new Migration();

        # Inspect multiple candidate keys
        $preview = $migration->previewReducePath([
            $path    =>  [
                "absolute",
                "relative",
                "missing"
            ]
        ], "app_root");

        # Match only the absolute path
        $this->assertCount(1, $preview);

        # Record the correct configuration key
        $this->assertSame("absolute", $preview[0]["parameters"]["key"]);

        # Retain the application alias
        $this->assertSame("app_root", $preview[0]["parameters"]["env"]);

        # Preserve the source file
        $this->assertSame($original, file_get_contents($path));

        # Require a full migration preview before any automatic changes
        $this->expectException(CrazyException::class);

        # Attempt to run without preparing the migration actions
        $migration->run();

    }

    /**
     * Manifest Defaults
     *
     * Preserve the application manifest when bootstrapping twice.
     *
     * @return void
     */
    public function testManifestDefaults():void {

        # Create an application manifest
        $this->assertSame(Composer::DEFAULT_VALUE, Composer::create("composer.json"));

        # Define a script
        Composer::setValue("scripts.build", "compile");

        # Skip undeclared keys
        Composer::setValue("scripts.skip", "unused", false);

        # Leave existing files alone
        $this->assertSame([], Composer::create("composer.json"));

        # Check the retained script
        $this->assertSame(["build" => "compile"], Composer::read("scripts"));

        # Ignore an absent script
        Composer::removeValue("scripts.unknown");

        # Remove a declared script
        Composer::removeValue("scripts.build");

        # Check the resulting section
        $this->assertSame([], json_decode(file_get_contents($this->_root."/composer.json"), true, flags: JSON_THROW_ON_ERROR)["scripts"]);

        # Reject a missing path
        $this->expectException(CrazyException::class);

        # Attempt creation without a filename
        Composer::create("");

    }

    /**
     * Manifest Inputs
     *
     * Map generator inputs to package identifiers and author fields.
     *
     * @return void
     */
    public function testManifestInputs():void {

        # Prepare a new project
        $inputs = ["authors" => [["name" => "alice"]], "name" => "demo"];

        # Prepare the Composer name
        Composer::process($inputs);

        # Prefix the name with the author
        $this->assertSame("alice/demo", $inputs["name"]);

        # Supply the generator fields
        $fields = [["name" => "authors__name"], ["name" => "authors__email"], ["name" => "license"]];

        # Adapt the npm input names
        Package::adaptCreateInputs($fields);

        # Keep the license field intact
        $this->assertSame(["authors_name", "authors_email", "license"], array_column($fields, "name"));

    }

    /**
     * Missing Composer File
     *
     * Report a missing application manifest.
     *
     * @return void
     */
    public function testMissingComposerFile():void {

        # Expect the missing file error
        $this->expectException(CrazyException::class);

        # Attempt to edit a missing file
        Composer::setValue("scripts.test", "phpunit");

    }

    /**
     * Compose Commands
     *
     * Verify Compose arguments without launching any containers.
     *
     * @return void
     */
    public function testComposeCommands():void {

        # Require shell fixtures
        if(DIRECTORY_SEPARATOR !== "/")

            # Skip unsupported platforms
            $this->markTestSkipped("Requires a POSIX shell");

        # Locate the recorder
        $tool = $this->_root."/docker";

        # Record every call locally
        file_put_contents($tool, "#!/bin/sh\nprintf '%s\\n' \"\$*\" >> \"\$0.calls\"\n");

        # Make the recorder executable
        chmod($tool, 0700);

        # Save the original search path
        $path = getenv("PATH");

        try{

            # Resolve only the test tool
            $this->assertTrue(putenv("PATH=".$this->_root));

            # Request a detached start
            Docker::up(true, "project.env");

            # Run a service
            Docker::run("worker task");

            # Stop the project
            $this->assertSame(0, Docker::down("project.env"));

            # Read the requested operations
            $calls = file($tool.".calls", FILE_IGNORE_NEW_LINES);

            # Verify the detached flag
            $this->assertSame("compose --env-file project.env up -d --no-color", $calls[0]);

            # Check the service arguments
            $this->assertSame("compose run worker task", $calls[1]);

            # Use the same environment for shutdown
            $this->assertSame("compose --env-file project.env down", $calls[2]);

        }finally{

            # Restore the executable path
            putenv($path === false ? "PATH" : "PATH=".$path);

        }

    }

    /**
     * Configuration Selection
     *
     * Read multiple nested fields and invalidate removed settings.
     *
     * @return void
     */
    public function testConfigurationSelection():void {

        # Write the configuration
        file_put_contents($this->_root."/config/Editor.json", '{"Editor":{"name":"vim","enabled":false,"count":3}}');

        # Check an empty request
        $this->assertSame([], Config::get());

        # Select two paths
        $data = Config::get(["Editor.name", "Editor/enabled"]);

        # Retain only requested fields
        $this->assertSame(["name" => "vim", "enabled" => false], $data["Editor"]);

        # Remove a selected key
        Config::removeValue("Editor.name");

        # Reload the document
        $this->assertFalse(Config::has("Editor.name"));

        # Preserve sibling values
        $this->assertSame(3, Config::get("Editor.count")["Editor"]["count"]);

        # Expect a missing file error
        $this->expectException(CrazyException::class);

        # Request an unknown modification date
        Config::getLastModified("Unknown");

    }

    /**
     * Extension Manifest
     *
     * Load a real extension manifest and resolve its installation metadata.
     *
     * @return void
     */
    public function testExtensionManifest():void {

        # Create an empty registry
        file_put_contents($this->_root."/config/Extension.json", '{"Extension":{"installed":[]}}');

        # Read the bundled manifest
        $manifest = Extension::getAvailableByName("CrazyTest");

        # Use its declared name
        $extension = new Extension($manifest);

        # Read the declared scripts
        $this->assertSame($manifest["CrazyTest"]["scripts"], $extension->getScripts());

        # Check a minimal extension
        $this->assertSame([], (new Extension(["Local" => ["name" => "Local"]]))->getScripts());

        # Check the initial registry
        $this->assertSame([], $extension->getScriptsInstalled());

        # Check available options
        $this->assertContains("name", array_column(InstallExtension::getRequiredValues(), "name"));

        # Require consistent names
        $this->expectException(CrazyException::class);

        # Reject an inconsistent manifest
        new Extension(["Local" => ["name" => "Other"]]);

    }

    /**
     * Test Extension Destination Conflict
     *
     * Preserve a destination created between validation and installation.
     *
     * @param bool $link Install a symbolic link
     * @return void
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function testExtensionDestinationConflict(bool $link):void {

        # A link fixture needs a POSIX host
        if($link && DIRECTORY_SEPARATOR !== "/")

            # Avoid requesting Windows link privileges
            self::markTestSkipped("Requires POSIX symbolic links");

        # Keep the application registry isolated
        file_put_contents($this->_root."/config/Extension.json", '{"Extension":{"installed":[]}}');

        # Prepare a normal extension installation
        $install = new InstallExtension([
            "extension"    =>  [
                [
                    "name"     =>  "name",
                    "value"    =>  [
                        "CrazyTest"
                    ]
                ],
                [
                    "name"     =>  "symlink",
                    "value"    =>  $link
                ]
            ]
        ]);

        # Verify the original destination is available
        $install->runCheckOs()->runGetExtension()->runCheckPotentialConflict();

        # Simulate another writer claiming the target after validation
        $target = $this->_root."/phpunit.xml";

        # An existing regular file prevents creating a new link
        if($link)

            # Preserve the other writer's content
            file_put_contents($target, "local");

        else

            # A directory cannot be overwritten by a regular file
            mkdir($target);

        # Capture only the expected filesystem warning for this destination
        $operation = $link ? "symlink" : "copy";

        # Let the framework translate the failed filesystem call into its exception
        set_error_handler(static fn(int $level, string $message):bool =>
            $level === E_WARNING && str_starts_with($message, $operation."("), E_WARNING
        );

        # Restore the warning handler even if the operation fails unexpectedly
        try{

            # Attempt the previously validated install
            $install->runInstallScripts();

            # The failed file operation must stop the installation
            self::fail("Expected a destination conflict.");

        }catch(CrazyException $exception){

            # Report the failing operation
            self::assertStringContainsString($link ? "Failed to create symlink" : "Failed to copy", $exception->getMessage());

        }finally{

            # Restore PHPUnit's error handler
            restore_error_handler();

        }

        # Preserve the other writer's destination
        if($link)

            # Leave the regular file intact
            self::assertSame("local", file_get_contents($target));

        else

            # Leave the directory intact
            self::assertDirectoryExists($target);

    }

    /**
     * Linked Extension
     *
     * Install linked files separately from package management and detect script conflicts.
     *
     * @return void
     */
    public function testLinkedExtension():void {

        # Require symbolic link support
        if(DIRECTORY_SEPARATOR !== "/")

            # Skip unsupported platforms
            $this->markTestSkipped("Requires POSIX symbolic links");

        # Prepare an isolated registry
        file_put_contents($this->_root."/config/Extension.json", '{"Extension":{"installed":[]}}');

        # Choose the bundled test extension
        $inputs = ["extension" => [["name" => "name", "value" => ["CrazyTest"]], ["name" => "symlink", "value" => true]]];

        # Collect the extension files
        $install = (new InstallExtension($inputs))->runCheckOs()->runGetExtension();

        # Install the links only
        $install->runCheckPotentialConflict()->runInstallScripts();

        # Verify the installed symbolic link
        $this->assertTrue(is_link($this->_root."/phpunit.xml"));

        try{

            # Refuse to overwrite the generated link
            $install->runCheckPotentialConflict();

            # Require a collision
            $this->fail("Expected a script conflict");

        }catch(CrazyException $exception){

            # Identify a file conflict
            $this->assertStringContainsString("Script conflict", $exception->getMessage());

        }

        # Store the extension metadata
        $install->runAppendExtensionIntoConfig();

        # Check that the link mode was retained
        $this->assertTrue(Extension::getInstalledByName("CrazyTest")["symlink"]);

        # Resolve installed names
        $this->assertSame(["CrazyTest" => "CrazyTest"], Extension::getAllInstalled());

    }

    /**
     * Preview Migration Reset
     *
     * Discard outdated previews and re-evaluate the edited files.
     *
     * @return void
     */
    public function testPreviewMigrationReset():void {

        # Use a temporary migration directory
        mkdir($this->_root."/resources/Yml", 0700, true);

        # Use the same temporary root for definitions and output
        Env::set(["crazyphp_root" => $this->_root]);

        # Install a local action definition
        $definition = $this->_root."/resources/Yml/Migration.yml";

        # Define an action for a single text file
        file_put_contents($definition, "Migration:\n  actions:\n    - name: Edit\n      action: {type: string_replace, from: original, to: current, name: demo.txt, in: '@app_root'}\n");

        # Create the source file
        $file = $this->_root."/demo.txt";

        # Write the original version
        file_put_contents($file, "original");

        # Read action definitions
        $migration = new Migration();

        # Disable interactive output
        $migration->enableCliMessage(false);

        # Check the action name
        $this->assertSame("Edit", $migration->getActions()[0]["name"]);

        # Preview the edit
        $migration->runPreviews();

        # Verify the preview
        $this->assertNotEmpty($migration->getActionByName("Edit")["_fromPreview"]);

        # Refresh the action
        $migration->runPreviews();

        # Discard pending actions
        $migration->resetPreviews();

        # Check the cached preview is gone
        $this->assertArrayNotHasKey("_fromPreview", $migration->getActionByName("Edit"));

        # Edit the target manually
        $this->assertTrue($migration->runStringReplace($file, "/^orig.*$/", "manual"));

        # Insert a header
        $this->assertTrue($migration->runAddLine($file, "header", "start"));

        # Verify the resulting file
        $this->assertSame("header".PHP_EOL."manual", file_get_contents($file));

        # Reject incomplete action sets
        file_put_contents($definition, "Migration: {}\n");

        # Expect a missing actions error
        $this->expectExceptionMessage("Actions is missing");

        # Load the incomplete file
        new Migration();

    }

    /**
     * Template Preview
     *
     * Check that previews leave output untouched and real runs render the data.
     *
     * @return void
     */
    public function testTemplatePreview():void {

        # Define the source
        $source = $this->_root."/name.hbs";

        # Write a template
        file_put_contents($source, "Hello {{name}}");

        # Generate an isolated page
        $directory = $this->_root."/result";

        # Select the engine and permissions
        $page = ["source" => $source, "engine" => Handlebars::class, "permission" => 0600];

        # Create the schema
        $schema = ["Structure" => [$directory => ["permission" => 0700, "files" => ["index.html" => $page]]]];

        # Require both directories and files
        $this->assertFalse(Structure::check($schema));

        # Preview the output
        Structure::create($schema, [], true);

        # Leave the destination untouched
        $this->assertDirectoryDoesNotExist($directory);

        # Render the template
        Structure::create($schema, ["name" => "Demo"]);

        # Confirm creation
        $this->assertTrue(Structure::check($schema));

        # Verify the rendered content
        $this->assertSame("Hello Demo", file_get_contents($directory."/index.html"));

        # Honor the folder permissions
        $this->assertSame(0700, fileperms($directory) & 0777);

        # Honor the file permissions
        $this->assertSame(0600, fileperms($directory."/index.html") & 0777);

    }

    /**
     * Template Errors
     *
     * Report invalid templates and uninitialized renderers.
     *
     * @return void
     */
    public function testTemplateErrors():void {

        # Use a local partial
        $engine = new Handlebars(["partials" => ["row" => "Title"]]);

        # Read the partial map
        $this->assertSame(["row" => "Title"], $engine->getPartials());

        # Use the base name for cache keys
        $this->assertSame("row.hbs", Handlebars::getKey("nested/row.hbs"));

        try{

            # Compile an incomplete block
            Handlebars::compile("{{#if ok}}", []);

            # Require an error
            $this->fail("Expected a template syntax error");

        }catch(CrazyException $exception){

            # Identify the template failure
            $this->assertStringContainsString("hbs file", $exception->getMessage());

        }

        # Require a loaded renderer
        $this->expectExceptionMessage("load template");

        # Render before loading
        $engine->render();

    }

    /**
     * Favicon Selection
     *
     * Read the selected icon through the framework file wrapper.
     *
     * @return void
     */
    public function testFaviconSelection():void {

        # Create a distinct default icon
        file_put_contents($this->_root."/default.svg", "<svg/>");

        # Prepare the requested icon
        file_put_contents($this->_root."/dark.svg", "<svg>\n<title>Dark</title>\n</svg>");

        # Declare both choices
        file_put_contents($this->_root."/config/Asset.yml", "Asset:\n  Media:\n    Favicon:\n      default: '@app_root/default.svg'\n      dark: '@app_root/dark.svg'\n");

        # Refresh the isolated asset collection
        Asset::registerConfig(true);

        # Select the requested variant
        $icon = new Favicon("dark");

        # Verify both media context levels
        $this->assertSame(Asset::class.".Collection.Media.Favicon", $icon->getContext());

        # Resolve the requested icon
        $this->assertSame($this->_root."/dark.svg", $icon->getPath());

        # Open the icon through the file wrapper
        $file = new CoreFile($icon->getPath());

        # Read the opening line
        $this->assertSame("<svg>\n", $file->fgets());

        # Read the variant title
        $this->assertSame("<title>Dark</title>\n", $file->fgets());

        # Return to the beginning
        $file->rewind();

        # Check the current line
        $this->assertSame("<svg>\n", $file->current());

    }

    /**
     * Missing Core File
     *
     * Report missing files without creating them.
     *
     * @return void
     */
    public function testMissingCoreFile():void {

        # Select a missing file inside the isolated root
        $path = $this->_root."/missing.txt";

        # Require the file error
        $this->expectException(\RuntimeException::class);

        # Check that the requested file is identified
        $this->expectExceptionMessage("missing.txt");

        # Attempt to open the missing file
        new CoreFile($path);

    }

    /**
     * Test Configuration Timestamps
     *
     * Compare siblings in both timestamp orders without relying on scan order.
     *
     * @return void
     */
    public function testConfigurationTimestamps():void {

        # Use the standard configuration directory
        Env::remove("config_location");

        # Create two documents describing the same configuration
        $first = $this->_root."/config/Front.yml";

        # Use a second supported extension
        $second = $this->_root."/config/Front.json";

        # Check both possible directory scan orders
        foreach([
            $first     =>  $second,
            $second    =>  $first
        ] as $older => $newer){

            # Make one document older than the other
            touch($older, 1700000000);

            # Give the newest document a deterministic time
            touch($newer, 1700000010);

            # Discard metadata from the previous request
            clearstatcache();

            # Return the newest timestamp even for a nested key
            self::assertSame(1700000010, Config::getLastModified("Front.bundler")->getTimestamp());

        }

    }

    /**
     * Test Unchanged Configuration
     *
     * An absent nested key and an empty write must not modify the source.
     *
     * @return void
     */
    public function testUnchangedConfiguration():void {

        # Select the application configuration
        $path = $this->_root."/config/App.json";

        # Write a working document
        file_put_contents($path, '{"App":{"public":"www"}}');

        # Preserve its original bytes
        $original = file_get_contents($path);

        # Ignore an empty write
        Config::set();

        # Ignore an absent leaf
        Config::removeValue("App.absent");

        # Verify that no rewrite occurred
        self::assertSame($original, file_get_contents($path));

        # Reject empty names
        self::assertFalse(Config::exists());

        # Ignore missing configuration directories
        self::assertFalse(Config::exists("App", "@app_root/missing"));

        # No script discovery is possible without a hash
        self::assertSame([], Front::getScripts(""));

        # No build directory exists yet
        self::assertSame([], Front::getScripts("test"));

    }

    /**
     * Test Null Documents
     *
     * Reject a valid JSON null document before writing a nested value.
     *
     * @param "config-set"|"config-remove"|"composer-set"|"composer-remove" $operation API and operation to exercise
     * @return void
     */
    #[TestWith([
        "config-set"
    ])]
    #[TestWith([
        "config-remove"
    ])]
    #[TestWith([
        "composer-set"
    ])]
    #[TestWith([
        "composer-remove"
    ])]
    public function testNullDocuments(string $operation):void {

        # Choose an isolated manifest
        $path = $this->_root.(str_starts_with($operation, "config") ? "/config/App.json" : "/composer.json");

        # Write a JSON value that is not an object or array
        file_put_contents($path, "null");

        try{

            # Apply the selected mutation
            match($operation){
                "config-set"         => Config::setValue("App.root", "www"),
                "config-remove"      => Config::removeValue("App.root"),
                "composer-set"       => Composer::setValue("require.php", "8.3"),
                "composer-remove"    => Composer::removeValue("require.php")
            };

            # Require a validation failure
            self::fail("A null document cannot accept nested edits");

        }catch(CrazyException $exception){

            # Confirm the validation cause across both handlers
            self::assertStringContainsStringIgnoringCase("array", $exception->getMessage());

            # Keep the original file untouched
            self::assertSame("null", file_get_contents($path));

        }

    }

    /**
     * Test Long Port Mappings
     *
     * Resolve TCP publications independently from UDP and unbound ports.
     *
     * @return void
     */
    public function testLongPortMappings():void {

        # Publish TCP and UDP on different external ports
        file_put_contents($this->_root."/docker-compose.yml", <<<'YAML'
services:
  webserver:
    ports:
      - {target: 80, protocol: udp, published: 8081}
      - {target: 80, published: "8080"}
      - {target: 443}
YAML
        );

        # Resolve the default target
        self::assertSame(8080, Docker::getLocalHostPort());

        # Leave an unbound publication unresolved
        self::assertNull(Docker::getLocalHostPort(443));

    }

    /**
     * Test Manifest Defaults
     *
     * Preserve the supported PHP floor and production dependencies.
     *
     * @return void
     */
    public function testManifestFallbacks():void {

        # Prepare a project with an older runtime
        file_put_contents($this->_root."/composer.json", '{"require":{"php":"^7.4"}}');

        # Require a named lookup
        self::assertNull(Composer::get());

        # Verify nested reads with slash separators
        self::assertSame("^7.4", Composer::get("require/php"));

        # Retain the package minimum
        self::assertSame(Composer::DEFAULT_PHP_VERSION, Composer::getPhpVersion());

        # Reject an empty package search before invoking Composer
        self::assertFalse(Composer::checkPackageExists());

        # Prepare a project without any scripts
        file_put_contents($this->_root."/package.json", "{}");

        # Ignore a missing scripts section
        self::assertNull(Package::getScriptsName());

        # Reject an unnamed script
        self::assertFalse(Package::hasScript());

        # Request the default release as a runtime dependency
        Package::setCrazyphpPackage("", false);

        # Verify the production dependency section
        self::assertSame([
            "crazyphp"    =>  Package::CRAZYPHP_PACKAGE_VALUE_DEFAULT
        ], Package::read("dependencies"));

    }

    /**
     * Test Invalid Npm Defaults
     *
     * @param string $bundler Requested compiler
     * @param string $reason Expected failure description
     * @return void
     */
    #[TestWith([
        "missing",
        "unsupported bundler"
    ])]
    #[TestWith([
        "vite",
        "Invalid npm dependency"
    ])]
    public function testInvalidNpmDefaults(string $bundler, string $reason):void {

        # Resolve only the test defaults
        Env::set([
            "crazyphp_root"    =>  $this->_root
        ]);

        # Supply a numeric dependency constraint instead of a string
        File::create(Package::DEFAULT_DEPENDENCIES_FILE, "Package:\n  devDependencies: {}\n  bundlers:\n    vite: {tool: 3}\n");

        # Require a controlled failure
        $this->expectException(CrazyException::class);

        # Verify the offending input was identified
        $this->expectExceptionMessage($reason);

        # Read defaults before any installation
        Package::getDefaultDevDependencies($bundler);

    }

    /**
     * Test Windows Compose Environment
     *
     * Share project environment values between startup and shutdown.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWindowsComposeEnvironment():void {

        # Intercept both Compose invocations
        require __DIR__."/fixtures/Commands.php";

        # Select Windows without changing the parent process
        putenv("WINDIR=C:\\Windows");

        # Prepare a project variable with spaces
        file_put_contents($this->_root."/project.env", "PROJECT=\"Demo project\"\n");

        # Start without detaching
        Docker::up(false, "@app_root/project.env");

        # Stop the same project
        self::assertSame(0, Docker::down("@app_root/project.env"));

        # Compare the complete command lines
        self::assertSame([
            'set PWD=%CD% & set PROJECT="Demo project" & docker compose up',
            'set PWD=%CD% & set PROJECT="Demo project" & docker compose down'
        ], Commands::$calls);

    }

    /**
     * Test Container Package Commands
     *
     * Keep npm and Composer in their respective configured services.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testContainerPackageCommands():void {

        # Capture commands without starting containers or downloading packages
        require __DIR__."/fixtures/Commands.php";

        # Simulate execution from the host
        putenv("CRAZYPHP_DOCKER");

        # Configure application paths and the two services
        file_put_contents($this->_root."/config/App.json", '{"App":{"root":"/app","local":{"npm":false}}}');

        # Use independent PHP and Node services
        file_put_contents($this->_root."/config/Docker.json", '{"Docker":{"runtime":{"service":"runtime"},"frontend":{"service":"front"}}}');

        # Prepare an empty project manifest
        file_put_contents($this->_root."/composer.json", '{"require":{}}');

        # Ignore unnamed package edits
        Package::addDependency();

        # Ignore unnamed updates
        Package::updateDependency();

        # Ignore unnamed removals
        Package::removeDependencies();

        # Avoid invoking a package manager on empty input
        self::assertSame([], Commands::$calls);

        # Request the frontend installation
        Package::installDependencies();

        # Record automatic Composer updates for each manifest edit
        Composer::requirePackage("vendor/first", false);

        # Require a pinned version of another package
        Composer::requirePackageWithSpecificVersion("vendor/second", "^2.0", false);

        # Drop only the first requirement
        Composer::removePackage("vendor/first");

        # Verify the surviving version
        self::assertSame([
            "vendor/second"    =>  "^2.0"
        ], Composer::get("require"));

        # Check both service selections and each requested update
        self::assertSame([
            "docker compose run --rm --no-deps 'front' npm --prefix /app i",
            "docker compose exec -T 'runtime' composer u",
            "docker compose exec -T 'runtime' composer u",
            "docker compose exec -T 'runtime' composer u"
        ], Commands::$calls);

        # Simulate an unsuccessful update
        Commands::$status = 2;

        # Include a diagnostic from the command
        Commands::$output = "dependency conflict";

        # Require the caller to receive an exception
        $this->expectException(CrazyException::class);

        # Preserve the diagnostic
        $this->expectExceptionMessage("dependency conflict");

        # Request error checking explicitly
        Composer::exec("update");

    }

    /**
     * Test Unsupported Npm Action
     *
     * @return void
     */
    public function testUnsupportedNpmAction():void {

        # Keep a sample project name
        $inputs = [
            "name"    =>  "Démo Project"
        ];

        # Normalize the package identifier
        Package::process($inputs);

        # Preserve the normalized name
        self::assertSame("demo_project", $inputs["name"]);

        # Reject unrecognized operations before command construction
        $this->expectException(CrazyException::class);

        # Check the unsupported operation
        $this->expectExceptionMessage("unknown-action");

        # Exercise the command allowlist
        Package::exec("unknown-action");

    }

    /**
     * Test Alternative Structure Schemas
     *
     * Read the same layout in both formats and restore a missing root during removal.
     *
     * @return void
     */
    public function testAlternativeStructureSchemas():void {

        # Define a layout under the disposable application
        $yaml = $this->_root."/layout.yml";

        # Use a project-relative path in YAML
        file_put_contents($yaml, "Structure:\n  '@app_root/build': {}\n");

        # Prepare an equivalent PHP document
        $php = $this->_root."/layout.php";

        # Keep the PHP file entirely within the test fixture
        file_put_contents($php, <<<'PHP'
<?php
# Supply the equivalent project layout
return [
    "Structure"    =>  [
        "@app_root/build"    =>  []
    ]
];
PHP
        );

        # Compare previews without creating directories
        self::assertSame(Structure::create($yaml, [], true), Structure::create($php, [], true));

        # Confirm preview has no side effects
        self::assertDirectoryDoesNotExist($this->_root."/build");

        # Remove a layout whose root has already been deleted
        Structure::remove($yaml);

        # Keep the root available for future generations
        self::assertDirectoryExists($this->_root."/build");

    }

    /**
     * Test Legacy Template Sources
     *
     * Restore a bundled fallback and tolerate absent sources during regeneration.
     *
     * @return void
     */
    public function testLegacyTemplateSources():void {

        # Keep relative vendor paths inside this application
        $previous = getcwd();

        # Generate a unique source identifier
        $source = "/fixture-".bin2hex(random_bytes(6));

        # Prepare the bundled source only
        File::create($this->_root."/vendor/kekefreedog/luckyphp".$source, "fallback");

        # Describe an optional file and a bundled one
        $tree = [
            "generated"    =>  [
                "files"    =>  [
                    "optional.txt"    =>  [
                        "source"    =>  $source.".missing"
                    ],
                    "template.txt"    =>  [
                        "source"    =>  $source
                    ]
                ]
            ]
        ];

        try{

            # Enter the temporary application
            self::assertTrue(chdir($this->_root));

            # Exercise the legacy generator
            Structure::treeFolderGenerator($tree, $this->_root);

            # Verify only the bundled source is copied
            self::assertSame("fallback", file_get_contents($this->_root."/generated/template.txt"));

            # Skip the unavailable template
            self::assertFileDoesNotExist($this->_root."/generated/optional.txt");

            # Add nested output outside the template definition
            File::create($this->_root."/generated/extra/output.txt", "artifact");

            # Remove the generated tree including its unlisted children
            Structure::treeFolderDeletion($tree, $this->_root."/", true);

            # Repeated cleanup should tolerate an absent folder
            Structure::treeFolderDeletion($tree, $this->_root."/", true);

            # Confirm complete removal
            self::assertDirectoryDoesNotExist($this->_root."/generated");

        }finally{

            # Restore path resolution
            chdir($previous);

        }

    }

}
