<?php declare(strict_types=1);
/**
 * Structure Test
 *
 * Exercise HTML document overrides, language fallbacks and rejected body templates.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Html;

/**
 * Dependances
 */
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\Html\Structure;
use CrazyPHP\Library\File\Config;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Context;
use CrazyPHP\Model\Env;

/**
 * Structure Test
 *
 * Use fresh processes to isolate configuration globals, request data and caches.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StructureTest extends TestCase {

    /** Private Parameters
     ******************************************************
     */

    /** @var string $_root Disposable application directory */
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

        # Choose an isolated application root
        $this->_root = sys_get_temp_dir()."/crazy-structure-".bin2hex(random_bytes(6));

        # Create the application root
        mkdir($this->_root);

        # Use the application's real Files pool
        Env::set([
            "crazyphp_root"    =>  dirname(__DIR__, 3),
            "cache_driver"     =>  "Files",
            "app_root"         =>  $this->_root
        ]);

        # Provide a default color source
        $GLOBALS[Config::PREFIX]["Style"] = [
            "Style"    =>  [
                "materialDynamicColors"    =>  [
                    "source"    =>  "#112233"
                ]
            ]
        ];

        # Simulate a recorded production build
        $GLOBALS[Config::PREFIX]["Front"] = [
            "Front"    =>  [
                "lastBuild"    =>  [
                    "watch"    =>  false,
                    "mode"     =>  "production",
                    "hash"     =>  "abc123"
                ]
            ]
        ];

        # Select a route without request parameters
        Context::set([
            "group"    =>  "app",
            "name"     =>  "fixture"
        ], "routes.current");

        # Clear request parameters
        $_REQUEST = [];

        # Provide a supported body template
        file_put_contents($this->_root."/page.hbs", "<p>Template body</p>");

    }

    /**
     * Tear Down
     *
     * @return void
     */
    protected function tearDown():void {

        # Remove only this fixture
        File::removeWithin(dirname($this->_root), basename($this->_root));

    }

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Render Custom Response
     *
     * Merge caller data into the document only for the rendered output.
     *
     * @return void
     */
    public function testRenderCustomResponse():void {

        # Prepare a document in English
        $structure = (new Structure(false))
            ->setDoctype()
            ->setLanguage("en")
            ->setBodyContent("Original")
            ->prepare()
        ;

        # Override the language for one render
        $document = $structure->render([
            "elements"    =>  [
                [
                    "attributes"    =>  [
                        "lang"    =>  "de"
                    ]
                ]
            ]
        ]);

        # Render the overriding language
        $this->assertStringContainsString('lang="de"', $document);

        # Keep the body content
        $this->assertStringContainsString("Original", $document);

        # Keep the stored response for the next render
        $this->assertStringContainsString('lang="en"', $structure->render());

    }

    /**
     * Test Missing Language
     *
     * Leave the html tag without a language when none can be resolved.
     *
     * @param bool $withKeys Search the default request keys
     * @return void
     */
    #[TestWith([
        true
    ])]
    #[TestWith([
        false
    ])]
    public function testMissingLanguage(bool $withKeys):void {

        # Provide an unrelated request parameter
        $_REQUEST["locale"] = "fr";

        # Prepare a document
        $structure = new Structure(false);

        # Resolve the language with or without lookup keys
        $result = $withKeys
            ? $structure->setLanguage()
            : $structure->setLanguage(null, [])
        ;

        # Keep the fluent interface
        $this->assertSame($structure, $result);

        # Render the document
        $document = $structure->setBodyContent("Body")->prepare()->render();

        # Omit the language attribute
        $this->assertStringNotContainsString("lang=", $document);

    }

    /**
     * Test Request Language
     *
     * Read a custom lookup key from the request without case sensitivity.
     *
     * @return void
     */
    public function testRequestLanguage():void {

        # Provide a lower-case request parameter
        $_REQUEST["locale"] = "it";

        # Render with a custom lookup key
        $document = (new Structure(false))
            ->setLanguage(null, [
                "Locale"
            ])
            ->setBodyContent("Body")
            ->prepare()
            ->render()
        ;

        # Use the request language
        $this->assertStringContainsString('lang="it"', $document);

    }

    /**
     * Test Rejected Body Template
     *
     * Keep the current body when any template source is unsupported.
     *
     * @param array $template Template sources
     * @return void
     */
    #[TestWith([
        [
            "page.txt"
        ]
    ])]
    #[TestWith([
        [
            "page.hbs",
            "page.txt"
        ]
    ])]
    #[TestWith([
        [
            "page.hbs",
            7
        ]
    ])]
    public function testRejectedBodyTemplate(array $template):void {

        # Resolve fixture paths
        $sources = array_map(fn(mixed $source):mixed => is_string($source) ? $this->_root."/".$source : $source, $template);

        # Render the document
        $document = (new Structure(false))
            ->setBodyContent("Previous body")
            ->setBodyTemplate($sources, null, [], "rejected")
            ->prepare()
            ->render()
        ;

        # Keep the previous content
        $this->assertStringContainsString("Previous body", $document);

        # Skip the supported template in the rejected collection
        $this->assertStringNotContainsString("Template body", $document);

    }

    /**
     * Test Accepted Body Template
     *
     * Append a supported template collection after the existing body content.
     *
     * @return void
     */
    public function testAcceptedBodyTemplate():void {

        # Render the document
        $document = (new Structure(false))
            ->setBodyContent("Previous body")
            ->setBodyTemplate([
                $this->_root."/page.hbs"
            ], null, [], "accepted")
            ->prepare()
            ->render()
        ;

        # Render the template after the previous content
        $this->assertStringContainsString("<body>Previous body<p>Template body</p></body>", $document);

    }

}
