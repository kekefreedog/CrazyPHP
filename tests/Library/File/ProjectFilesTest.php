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
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\Structure;
use CrazyPHP\Library\File\Composer;
use CrazyPHP\Library\File\Package;
use CrazyPHP\Library\File\Config;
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
        $this->assertSame("vite preview --open", Package::read("scripts")["preview"]);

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
        $this->assertSame("^1.4.3", Package::read("devDependencies")["crazyphp"]);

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

}
