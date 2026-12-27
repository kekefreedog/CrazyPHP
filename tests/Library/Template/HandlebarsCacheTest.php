<?php declare(strict_types=1);
/**
 * Handlebars Cache Tests
 *
 * Verify production template rendering with local presets and unavailable storage.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Template;

/**
 * Dependances
 */
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use Phpfastcache\Drivers\Files\Config as FilesConfig;
use Phpfastcache\Exceptions\PhpfastcacheIOException;
use CrazyPHP\Library\Template\Handlebars;
use CrazyPHP\Library\Cache\Cache;
use CrazyPHP\Library\File\Config;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Handlebars Cache
 *
 * Isolate the application configuration and shared PHP cache pools.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class HandlebarsCacheTest extends TestCase {

    /** Private Parameters
     ******************************************************
     */

    /** @var string $_root Application and cache directory */
    private string $_root;

    /** Protected Methods
     ******************************************************
     */

    /**
     * Prepare Production Build
     *
     * @return void
     */
    protected function setUp():void {

        # Choose a dedicated cache directory
        $this->_root = sys_get_temp_dir()."/crazy-handlebars-".bin2hex(random_bytes(6));

        # Restrict the fixture to the current user
        mkdir($this->_root, 0700);

        # Keep template discovery local to this application
        Env::set([
            "app_root"    =>  $this->_root
        ]);

        # Enable production cache lookups for the same build across requests
        $GLOBALS[Config::PREFIX]["Front"] = [
            "Front"    =>  [
                "lastBuild"    =>  [
                    "mode"    =>  "production",
                    "hash"    =>  "fixture"
                ]
            ]
        ];

        # Provide a reusable template with escaped request data
        file_put_contents($this->_root."/title.hbs", "<h1>{{name}}</h1>");

    }

    /**
     * Remove Application
     *
     * @return void
     */
    protected function tearDown():void {

        # Delete only the temporary application
        File::removeWithin(dirname($this->_root), basename($this->_root));

    }

    /** Public Methods
     ******************************************************
     */

    /**
     * Test Request Specific Partials
     *
     * @return void
     */
    public function testRequestSpecificPartials():void {

        # Share the build cache between two requests
        $cache = Cache::files($this->_root);

        # Request the partial through the normal template syntax
        file_put_contents($this->_root."/page.hbs", "{{> greeting}}");

        # Change only the resolver captured by the compiler preset
        foreach([
            "Hello",
            "Bonjour"
        ] as $greeting){

            # Supply a closure that cannot be serialized into the cache key
            $template = new Handlebars([
                "template"    =>  Handlebars::CRAZY_PRESET + [
                    "partialresolver"    =>  static fn(array $context, string $name):string => $greeting." {{name}}"
                ]
            ], $cache);

            # Compile against the current request's resolver
            $template->loadWithAppPartials($this->_root."/page.hbs");

            # Keep each greeting independent despite the shared build and source
            self::assertSame($greeting." Ada", $template->render([
                "name"    =>  "Ada"
            ]));

        }

    }

    /**
     * Test Unavailable Cache Directory
     *
     * @return void
     */
    public function testUnavailableCacheDirectory():void {

        # Preserve the Files pool while failing only the renderer directory lookup
        $cache = $this->getMockBuilder(Cache::class)
            ->setConstructorArgs([
                "Files",
                (new FilesConfig())->setPath($this->_root)
            ])
            ->onlyMethods([
                "getFileCacheDirectory"
            ])
            ->getMock()
        ;

        # Simulate lost access after fetching the compiled program
        $cache->expects(self::once())
            ->method("getFileCacheDirectory")
            ->willThrowException(new PhpfastcacheIOException("Cache directory unavailable"))
        ;

        # Render the document through the affected pool
        $template = new Handlebars([], $cache);

        # Load the template without a persistent renderer file
        $template->loadWithAppPartials($this->_root."/title.hbs");

        # Render the escaped request data from the in-memory program
        self::assertSame("<h1>A &amp; B</h1>", $template->render([
            "name"    =>  "A & B"
        ]));

    }

    /**
     * Test Renderer Publication Failure
     *
     * @return void
     */
    public function testRendererPublicationFailure():void {

        # Open an independent Files pool
        $cache = Cache::files($this->_root);

        # Populate it with a real compiled program
        $template = new Handlebars([], $cache);

        # Publish the initial renderer
        $template->loadWithAppPartials($this->_root."/title.hbs");

        # Resolve the pool's actual directory
        $directory = $cache->getFileCacheDirectory();

        # Locate the generated PHP artifact
        $files = glob($directory."/handlebars-*.php");

        # Require a single renderer for this source
        self::assertCount(1, $files);

        # Remove the generated program while retaining the compiled cache entry
        unlink($files[0]);

        # Block publication with an existing directory at the destination
        mkdir($files[0]);

        # Request the same template through a fresh renderer
        $retry = new Handlebars([], $cache);

        # Try publishing the cached program
        $retry->loadWithAppPartials($this->_root."/title.hbs");

        # Keep rendering from memory after publication fails
        self::assertSame("<h1>Retry</h1>", $retry->render([
            "name"    =>  "Retry"
        ]));

        # Preserve the conflicting directory
        self::assertDirectoryExists($files[0]);

        # Remove the unpublished temporary program
        self::assertSame([], glob($directory."/.handlebars-*"));

    }

}
