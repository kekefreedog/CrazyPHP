<?php declare(strict_types=1);
/**
 * Storage Test
 *
 * Verify local file and log operations in an isolated application.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\File;

/**
 * Dependencies
 */
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\File\MessagePack;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\System\Logger;
use CrazyPHP\Library\System\Server;
use CrazyPHP\Library\Time\DateTime;
use CrazyPHP\Library\Cache\Cache;
use CrazyPHP\Library\File\Yaml;
use CrazyPHP\Library\File\Json;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Storage Test
 */
class StorageTest extends TestCase {

    /** @var string Isolated application root */
    private string $_root;

    /** @var array Previous environment */
    private array $_previous;

    /**
     * Set Up
     *
     * @return void
     */
    protected function setUp():void {

        # Save the environment
        $this->_previous = $GLOBALS[Env::PREFIX] ?? [];

        # Isolate application files
        $this->_root = sys_get_temp_dir()."/crazy-storage-".bin2hex(random_bytes(6));

        # Restrict access to the current user
        mkdir($this->_root, 0700);

        # Keep files and logs in the test project
        Env::set([
            "app_root"        =>  $this->_root,
            "cache_driver"    =>  "Files"
        ]);

    }

    /**
     * Tear Down
     *
     * @return void
     */
    protected function tearDown():void {

        # Restore the application environment
        $GLOBALS[Env::PREFIX] = $this->_previous;

        # Remove the disposable root
        File::removeWithin(dirname($this->_root), basename($this->_root));

    }

    /**
     * Test Document Lifecycle
     *
     * @param class-string $format Document handler
     * @return void
     */
    #[TestWith([
        Json::class
    ])]
    #[TestWith([
        Yaml::class
    ])]
    #[TestWith([
        MessagePack::class
    ])]
    public function testDocumentLifecycle(string $format):void {

        # Select a matching extension
        $path = $this->_root."/document.".$format::FILE_EXT;

        # Keep false and zero distinct
        $data = [
            "title"      =>  "Résumé",
            "enabled"    =>  false,
            "count"      =>  0
        ];

        # Validate nested values
        $this->assertTrue($format::isConvertible($data));

        # Validate the actual serialized bytes
        $this->assertTrue($format::check($format::encode($data)));

        # Create a new document
        $format::create($path, $data);

        # Confirm file creation
        $this->assertTrue($format::fileExists($path));

        # Check the result independently
        $this->assertSame($data, $format::open($path));

        # Check key discovery
        $this->assertTrue($format::has($path, "title"));

        # Update an existing property
        $format::update($path, [
            "count"    =>  3
        ]);

        # Apply defaults without overwriting existing values
        $format::set($path, [
            "count"    =>  9,
            "draft"    =>  true
        ], true);

        # Preserve the explicit count
        $this->assertSame(3, $format::open($path)["count"]);

        # Remove one key
        $format::delete($path, "title");

        # Remove several keys at once
        $format::delete($path, [
            "enabled",
            "draft"
        ]);

        # Confirm only the retained field remains
        $this->assertSame([
            "count"    =>  3
        ], $format::open($path));

    }

    /**
     * Test YAML Keys And Links
     *
     * @return void
     */
    public function testYamlKeysAndLinks():void {

        # Prepare a document with a header
        $path = $this->_root."/settings.yml";

        # Write the initial configuration
        Yaml::create($path, [
            "mode"    =>  "test"
        ], "# Project settings\n");

        # Update the configuration
        Yaml::update($path, [
            "mode"    =>  "local"
        ]);

        # Preserve the comment header
        $this->assertSame("# Project settings\n", Yaml::extractHeader($path));

        # Access the key through the generic reader
        $this->assertTrue(File::hasKey($path, "mode"));

        # Read the changed value
        $this->assertSame("local", File::getKey($path, "mode"));

        # Copy into an independent location
        $copy = $this->_root."/copy.yml";

        # Copy the configuration
        $this->assertTrue(File::copy($path, $copy));

        # Link the selected configuration
        $link = $this->_root."/current/settings.yml";

        # Create the containing directory
        $this->assertTrue(File::symlink($path, $link));

        # Change only the copy
        Yaml::set($copy, [
            "mode"    =>  "staging"
        ]);

        # Retarget the existing link
        $this->assertTrue(File::symlink($copy, $link));

        # Resolve the selected configuration
        $this->assertSame("staging", File::getKey($link, "mode"));

        # Keep the original unchanged
        $this->assertSame("local", File::getKey($path, "mode"));

        # Reject malformed YAML
        $this->assertFalse(Yaml::check("invalid: ["));

        # Reject a missing document through the cache fallback
        $this->expectException(CrazyException::class);

        # Open an unknown file
        Yaml::openCached($this->_root."/absent.yml");

    }

    /**
     * Test Compressed MessagePack
     *
     * @return void
     */
    public function testCompressedMessagePack():void {

        # Reject a nested callback
        $this->assertFalse(MessagePack::isConvertible([
            "callback"    =>  static fn() => true
        ]));

        # Use a multilingual payload
        $data = [
            "message"    =>  "Résumé"
        ];

        # Compress the serialized document
        $encoded = MessagePack::encode($data, true);

        # Recognize the gzip stream
        $this->assertTrue(MessagePack::check($encoded, true));

        # Decode the compressed data
        $this->assertSame($data, MessagePack::decode($encoded, false, true));

    }

    /**
     * Test Logging
     *
     * @return void
     */
    public function testLogging():void {

        # Write to the application's rotating log
        $logger = new Logger("reports");

        # Verify every severity supported by the public logger
        $levels = [
            "debug",
            "info",
            "notice",
            "warning",
            "error",
            "critical",
            "alert",
            "emergency"
        ];

        # Route each level with contextual information
        foreach($levels as $level)

            # Include a unique message for each severity
            $logger->{$level}("Report ".$level, [
                "id"    =>  17
            ]);

        # Locate the active file regardless of the current date
        $paths = glob($this->_root."/logs/back/reports*.log");

        # Require a single log stream
        $this->assertCount(1, $paths);

        # Read the completed entries
        $log = file_get_contents($paths[0]);

        # Check each emitted severity
        foreach($levels as $level)

            # Match both the channel and the message
            $this->assertStringContainsString("reports.".strtoupper($level).": Report ".$level, $log);

        # Preserve the supplied context
        $this->assertStringContainsString('"id":17', $log);

        # Reject an unnamed log
        $this->expectException(CrazyException::class);

        # Attempt creation without a name
        new Logger();

    }

    /**
     * Test Cache Freshness
     *
     * @return void
     */
    public function testCacheFreshness():void {

        # Use a private file pool
        $cache = new Cache();

        # Store a zero value
        $cache->set("reports.total", 0);

        # Accept the value when the source is older
        $this->assertTrue($cache->isUpToDate("reports.total", new DateTime("yesterday")));

        # Reject stale results
        $this->assertFalse($cache->hasUpToDate("reports.total", new DateTime("tomorrow")));

        # Keep a zero value distinct from a cache miss
        $this->assertSame(0, $cache->get("reports.total"));

        # Reject invalid cache keys
        $this->expectException(CrazyException::class);

        # Trigger the reserved character check
        $cache->hasUpToDate("reports:total", new DateTime());

    }

    /**
     * Test Request Metadata
     *
     * @return void
     */
    public function testRequestMetadata():void {

        # Save the CLI environment
        $original = $_SERVER;

        # Isolate all simulated requests
        try{

            # Prepare a minimal request
            $_SERVER = [
                "SCRIPT_FILENAME"    =>  $this->_root."/index.php",
                "HTTP_HOST"          =>  "app.test"
            ];

            # Resolve the front controller root
            $this->assertSame($this->_root."/", Server::getIndexRoot());

            # Use the direct host by default
            $this->assertSame("http://app.test", Server::getWebRoot());

            # Avoid inventing a CLI request path
            $this->assertSame("/", Server::getWebRequest());

            # Recognize missing types
            $this->assertFalse(Server::hasContentType());

            # Return no media type by default
            $this->assertNull(Server::getContentType());

            # Distinguish top-level navigation
            $this->assertFalse(Server::isIframe());

            # Simulate the values supplied by the reverse proxy
            $_SERVER += [
                "HTTP_X_FORWARDED_HOST"     =>  "public.test",
                "HTTP_X_FORWARDED_PROTO"    =>  "https",
                "HTTP_SEC_FETCH_DEST"       =>  "iframe",
                "CONTENT_TYPE"              =>  "application/json"
            ];

            # Resolve the public address
            $this->assertSame("https://public.test", Server::getWebRoot());

            # Recognize embedded navigation
            $this->assertTrue(Server::isIframe());

            # Read the content type
            $this->assertTrue(Server::hasContentType());

            # Preserve the supplied media type
            $this->assertSame("application/json", Server::getContentType());

        }finally{

            # Restore the original server values
            $_SERVER = $original;

        }

    }

    /**
     * Test Temporary Request Files
     *
     * @return void
     */
    public function testTemporaryRequestFiles():void {

        # Prepare a temporary local source without contacting a remote service
        $path = $this->_root."/report.json";

        # Supply representative content
        file_put_contents($path, '{"report":"ready"}');

        # Collect read errors explicitly
        $errors = [];

        # Copy the local URL through the download helper
        $copy = File::downloadToTmp("file://".$path, "report", $errors);

        # Always release the temporary download
        try{

            # Verify successful transfer
            $this->assertSame([], $errors);

            # Preserve the input bytes
            $this->assertSame(file_get_contents($path), file_get_contents($copy));

            # Resolve the known extension
            $this->assertSame("application/json", File::getMimeByFileExtension($path));

            # Recognize simple text in memory
            $this->assertSame("text/plain", File::getMimeFromBuffer("Plain text\n"));

            # Supply an existing file with an unsupported extension
            touch($this->_root."/report.absent");

            # Allow optional extension lookup
            $this->assertFalse(File::getMimeByFileExtension($this->_root."/report.absent", false));

            # Reject unsupported content in strict mode
            $this->expectException(CrazyException::class);

            # Identify the unsupported media type
            $this->expectExceptionCode(415);

            # Enforce the extension check
            File::getMimeByFileExtension($this->_root."/report.absent");

        }finally{

            # Remove the temporary transfer
            unlink($copy);

        }

    }

    /**
     * Environment Defaults
     *
     * Keep explicitly configured values when loading defaults.
     *
     * @return void
     */
    public function testEnvironmentDefaults():void {

        # Seed a custom default
        Env::setDefault(["example_editor" => "vim"]);

        # Read the variable using a placeholder
        $this->assertSame("vim", Env::get("@example_editor"));

        # Keep the existing root
        $this->assertSame($this->_root, Env::get("app_root"));

        # Clear application settings only
        Env::reset(true);

        # Retain root variables
        $this->assertSame($this->_root, Env::get("APP_ROOT"));

        # Drop the editor setting
        $this->assertNull(Env::get("example_editor", true));

        # Require a declared variable by default
        $this->expectException(CrazyException::class);

        # Request an unknown variable
        Env::get("example_editor");

    }

    /**
     * Invalid Environment Name
     *
     * Reject numeric names before writing any defaults.
     *
     * @return void
     */
    public function testInvalidEnvironmentName():void {

        # Expect an invalid variable name
        $this->expectException(CrazyException::class);

        # Submit an indexed list
        Env::setDefault(["invalid"]);

    }

    /**
     * Empty Documents
     *
     * Check absent document paths and scalar conversions.
     *
     * @return void
     */
    public function testEmptyDocuments():void {

        # Avoid writing to an empty path
        $this->assertNull(Json::create());

        # Skip a missing YAML path
        $this->assertNull(Yaml::create());

        # Skip a missing binary path
        $this->assertNull(MessagePack::create());

        # Read no JSON data
        $this->assertNull(Json::open(""));

        # Read no YAML data
        $this->assertSame([], Yaml::open(""));

        # Reject structured input during syntax checks
        $this->assertFalse(Json::check([]));

        # Leave serialized text alone
        $this->assertFalse(Json::isConvertible("text"));

        # Leave numeric YAML values alone
        $this->assertFalse(Yaml::isConvertible(3));

        # Keep scalar JSON values in a list
        $this->assertSame("[false]", Json::encode(false));

        # Check a scalar YAML entry
        $this->assertTrue(Yaml::check(Yaml::encode("entry")));

        # Substitute invalid bytes before returning JSON
        $this->assertTrue(Json::check(Json::encode("\xFF")));

        # Avoid adding a header to JSON
        $this->assertSame("", Json::extractHeader());

        # Reject a non-string compressed message
        $this->assertFalse(MessagePack::check([], true));

    }

    /**
     * Malformed Document
     *
     * Report a malformed document rather than loading partial settings.
     *
     * @return void
     */
    public function testMalformedDocument():void {

        # Resolve the document path
        $path = $this->_root."/broken.json";

        # Write an incomplete document
        file_put_contents($path, "{");

        # Expect a parsing error
        $this->expectException(CrazyException::class);

        # Read the invalid JSON
        Json::open($path);

    }

    /**
     * Missing Document
     *
     * Report missing documents separately.
     *
     * @return void
     */
    public function testMissingDocument():void {

        # Expect the missing filename
        $this->expectExceptionMessage("missing.json");

        # Read a missing file
        Json::open($this->_root."/missing.json");

    }

    /**
     * Temporary Download
     *
     * Copy a local resource and collect errors for an absent resource.
     *
     * @return void
     */
    public function testTemporaryDownload():void {

        # Create a local source
        $source = $this->_root."/source.txt";

        # Write a sample payload
        file_put_contents($source, "example");

        # Collect errors from both operations
        $errors = [];

        # Copy the sample file
        $copy = File::downloadToTmp("file://".$source, "test", $errors);

        try {

            # Verify the copied bytes
            $this->assertSame("example", file_get_contents($copy));

            # Check the success path
            $this->assertSame([], $errors);

        }finally{

            # Remove the temporary copy
            unlink($copy);

        }

        # Request an absent file
        $missing = File::downloadToTmp("file://".$source.".missing", "", $errors);

        try {

            # Report the failed read
            $this->assertSame("file-002", $errors[0][2]["custom_code"]);

        }finally{

            # Remove the empty copy
            unlink($missing);

        }

    }

    /**
     * Tree Cleanup
     *
     * Keep files owned by the application during generated tree removal.
     *
     * @return void
     */
    public function testTreeCleanup():void {

        # Create a nested source directory
        mkdir($this->_root."/original");

        # Prepare a generated file
        file_put_contents($this->_root."/original/app.txt", "copy");

        # Copy the generated tree
        $this->assertTrue(File::copy($this->_root."/original", $this->_root."/nested/output"));

        # Add a custom file
        file_put_contents($this->_root."/nested/output/custom.txt", "keep");

        # Describe the generated content
        $tree = ["files" => ["app.txt" => null]];

        # Remove only generated files
        File::removeStructure($this->_root."/nested", ["folders" => ["output" => $tree]]);

        # Check the generated file
        $this->assertFileDoesNotExist($this->_root."/nested/output/app.txt");

        # Check the retained file
        $this->assertSame("keep", file_get_contents($this->_root."/nested/output/custom.txt"));

        # Reject an empty root
        $this->expectException(CrazyException::class);

        # Avoid a relative deletion
        File::removeWithin("", "output");

    }

    /**
     * Iframe Metadata
     *
     * Distinguish embedded requests from normal same-origin navigation.
     *
     * @return void
     */
    public function testIframeMetadata():void {

        # Save request headers
        $previous = $_SERVER;

        try{

            # Prepare a same-origin request
            $_SERVER = ["HTTP_HOST" => "example.test", "HTTP_SEC_FETCH_MODE" => "navigate", "HTTP_REFERER" => "https://example.test/"];

            # Check ordinary navigation
            $this->assertFalse(Server::isIframe());

            # Supply an explicit destination
            $_SERVER["HTTP_SEC_FETCH_DEST"] = "iframe";

            # Recognize the embedded page
            $this->assertTrue(Server::isIframe());

            # Remove the destination
            unset($_SERVER["HTTP_SEC_FETCH_DEST"]);

            # Simulate an explicit frame context
            $_SERVER["HTTP_X_FRAME_CONTEXT"] = "true";

            # Recognize the explicit header
            $this->assertTrue(Server::isIframe());

        }finally{

            # Restore the original request
            $_SERVER = $previous;

        }

    }

}
