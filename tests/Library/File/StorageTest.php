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
use Ramsey\Uuid\Exception\InvalidUuidStringException;
use CrazyPHP\Library\System\Uuid;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use CrazyPHP\Library\File\PythonCollection;
use CrazyPHP\Library\File\Structure;
use CrazyPHP\Library\File\Header;
use CrazyPHP\Library\File\Trash;
use CrazyPHP\Library\File\Edl;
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

    /**
     * Test Missing Files
     *
     * Verify the distinct defaults for absent paths and unknown document keys.
     *
     * @return void
     */
    public function testMissingFiles():void {

        # Select a missing file inside the fixture
        $path = $this->_root."/absent.json";

        # Skip absent paths during concatenation
        self::assertSame("", File::read($path));

        # Keep document lookup nullable
        self::assertNull(File::open($path));

        # Require a real file for extension detection
        self::assertFalse(File::getFileExtension($path));

        # Require an available handler
        self::assertFalse(File::hasIntance($path));

        # Report absent keys without opening the document
        self::assertFalse(File::hasKey($path, "key"));

        # Preserve the key lookup sentinel
        self::assertFalse(File::getKey($path, "key"));

        # Do not treat missing directories as empty directories
        self::assertFalse(File::isEmpty($path));

        # Skip missing decision lists
        self::assertNull(Edl::open($path));

        # Allow repeated removal of absent files
        self::assertTrue(File::remove($path));

    }

    /**
     * Test Upload Metadata
     *
     * Read the actual media type from a data URI and reject a malformed size.
     *
     * @return void
     */
    public function testUploadMetadata():void {

        # Prepare a small text payload with a misleading declared type
        $text = "Plain text file\n";

        # Detect the content of the decoded bytes
        self::assertSame("text/plain", File::getMimeFromBuffer("data:image/png;base64,".base64_encode($text)));

        # Reject numeric strings when checking native upload metadata
        self::assertFalse(File::isFileArray([
            "name"        =>  "text.txt",
            "type"        =>  "text/plain",
            "tmp_name"    =>  "text.tmp",
            "error"       =>  UPLOAD_ERR_OK,
            "size"        =>  (string) strlen($text)
        ], true));

    }

    /**
     * Test Custom Document Handler
     *
     * Resolve a project alias and open a document without relying on its extension.
     *
     * @return void
     */
    public function testCustomDocumentHandler():void {

        # Create a JSON document without an extension
        $path = $this->_root."/settings";

        # Write the document
        Json::create($path, [
            "version"    =>  7
        ]);

        # Convert the absolute path back to a project alias
        self::assertSame("@app_root/settings", File::pathReverse($path, "app_root"));

        # Choose the JSON reader explicitly
        self::assertSame(7, File::open("@app_root/settings", Json::class)["version"]);

        # Create a link to the original document
        self::assertTrue(File::symlink($path, $path.".link"));

        # Require collision protection when replacement is disabled
        $this->expectException(CrazyException::class);

        # Verify the collision reason
        $this->expectExceptionMessage("Symlink already exists");

        # Attempt to overwrite the link
        File::symlink($path, $path.".link", false);

    }

    /**
     * Test Unsafe Removal
     *
     * @return void
     */
    public function testUnsafeRemoval():void {

        # Reject traversal before touching any filesystem entry
        $this->expectException(CrazyException::class);

        # Check the relative path requirement
        $this->expectExceptionMessage("must be relative to root");

        # Pass an invalid relative path within the fixture
        File::removeWithin($this->_root, "dir/../settings");

    }

    /**
     * Test Empty Trash
     *
     * Keep an application-specific directory and its contents isolated.
     *
     * @return void
     */
    public function testEmptyTrash():void {

        # Configure a dedicated project-relative folder
        Env::set([
            "trash_path"    =>  "@app_root/trash"
        ]);

        # Resolve the selected path
        self::assertSame($this->_root."/trash", Trash::getPath(true));

        # Create the empty directory
        mkdir(Trash::getPath(true));

        # Check the initial state
        self::assertTrue(Trash::isEmpty());

        # Store a temporary item
        File::create(Trash::getPath()."/entry", "sample");

        # Ignore an empty cleanup target
        File::removeAll("");

        # Confirm the existing item remains
        self::assertFalse(Trash::isEmpty());

    }

    /**
     * Test Request Hints
     *
     * Verify navigation, referrer, cookie and query fallbacks independently.
     *
     * @return void
     */
    public function testRequestHints():void {

        # Save the request arrays
        $previous = [
            $_SERVER,
            $_COOKIE,
            $_GET
        ];

        try{

            # Start a cross-site navigation without a destination
            $_SERVER = [
                "HTTP_SEC_FETCH_MODE"    =>  "navigate",
                "HTTP_SEC_FETCH_SITE"    =>  "cross-site",
                "HTTP_HOST"              =>  "local.test",
                "HTTP_REFERER"           =>  "https://local.test/"
            ];

            # Remove inherited flags
            unset($_COOKIE["iframe"], $_GET["iframe"]);

            # Recognize the navigation hint
            self::assertTrue(Server::isIframe());

            # Keep only the navigation mode
            unset($_SERVER["HTTP_SEC_FETCH_SITE"]);

            # Check ordinary same-origin navigation
            self::assertFalse(Server::isIframe());

            # Supply a foreign referrer
            $_SERVER["HTTP_REFERER"] = "https://remote.test/";

            # Recognize the host mismatch
            self::assertTrue(Server::isIframe());

            # Return to the local page
            $_SERVER["HTTP_REFERER"] = "https://local.test/";

            # Set the cookie hint
            $_COOKIE["iframe"] = "1";

            # Recognize the cookie
            self::assertTrue(Server::isIframe());

            # Clear the cookie hint
            unset($_COOKIE["iframe"]);

            # Set the query hint
            $_GET["iframe"] = "1";

            # Recognize the explicit query value
            self::assertTrue(Server::isIframe());

        }finally{

            # Restore all request arrays
            [$_SERVER, $_COOKIE, $_GET] = $previous;

        }

    }

    /**
     * Test Message Pack Replacement
     *
     * Verify full replacement removes obsolete values and rejects invalid input.
     *
     * @return void
     */
    public function testMessagePackReplacement():void {

        # Create a document with one stale key
        $path = $this->_root."/data.msgpack";

        # Persist an initial document
        MessagePack::create($path, [
            "old"    =>  true
        ]);

        # Prepare a complete replacement
        $replacement = [
            "current"    =>  true
        ];

        # Bypass merging
        MessagePack::set($path, $replacement, false, false);

        # Check the persisted data
        self::assertSame($replacement, MessagePack::open($path));

        # Reject non-binary input
        self::assertFalse(MessagePack::check([]));

    }

    /**
     * Test Read-Only Storage
     *
     * Exercise write failures independently of the current user's privileges.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testReadOnlyStorage():void {

        # Deny writes at the filesystem boundary
        require __DIR__."/fixtures/ReadOnly.php";

        # Select a fixture path
        $target = $this->_root."/settings";

        # Check each document writer
        foreach([
            Json::class,
            Yaml::class
        ] as $handler){

            try{

                # Attempt a document write
                $handler::create($target);

                # Require the write failure to surface
                self::fail("A read-only target must fail");

            }catch(CrazyException $exception){

                # Identify the target in the error
                self::assertStringContainsString('file "settings"', $exception->getMessage());

            }

        }

        # Binary documents report failed persistence as null
        self::assertNull(MessagePack::create($target));

        # Check that none of the writers created an empty file
        self::assertFileDoesNotExist($target);

        # Keep download diagnostics for the caller
        $errors = [];

        # Read the test file locally without a network request
        $temp = File::downloadToTmp(__FILE__, "test", $errors);

        try{

            # Identify the failed temporary write
            self::assertSame("Could not write to the temporary file: ".$temp, $errors[0][0]);

        }finally{

            # Remove the empty file created by tempnam
            unlink($temp);

        }

        # Reject the root before reading project templates
        $this->expectException(CrazyException::class);

        # Verify the permission error
        $this->expectExceptionMessage("isn't writable");

        # Initialize structure creation on a read-only mount
        new Structure($this->_root);

    }

    /**
     * Test Removal Failures
     *
     * Preserve the target when the underlying filesystem rejects deletion.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRemovalFailures():void {

        # Prepare a file and an empty directory under the same root
        $directory = $this->_root."/locked";

        # Prepare a protected directory
        mkdir($directory);

        # Prepare the file
        $path = $this->_root."/locked.txt";

        # Write the protected contents
        file_put_contents($path, "original");

        # Deny removal of the two targets only
        require __DIR__."/fixtures/ReadOnly.php";

        try{

            # Recursive removal must stop at a failed unlink
            self::assertFalse(File::remove($this->_root));

            # Test the protected deletion variants
            foreach([
                "locked.txt"    =>  fn() => File::removeWithin($this->_root, "locked.txt"),
                "locked"        =>  fn() => File::removeWithin($this->_root, "locked"),
                "structure"     =>  fn() => File::removeStructure($this->_root, [
                    "folders"    =>  [
                        "locked"    =>  []
                    ]
                ])
            ] as $operation => $remove){

                try{

                    # Attempt the selected operation
                    $remove();

                    # Require an explicit error
                    self::fail("Unexpected removal by ".$operation);

                }catch(CrazyException $exception){

                    # Identify the failed target
                    self::assertStringContainsString("Could not remove", $exception->getMessage());

                }

            }

            # Keep the original file
            self::assertSame("original", file_get_contents($path));

            # Keep the original directory
            self::assertDirectoryExists($directory);

        }finally{

            # Remove the protected fixture via native functions
            unlink($path);

            # Release the directory
            rmdir($directory);

        }

    }

    /**
     * Test Comment-Free Formats
     *
     * Leave unrecognized or JSON documents free of generated comments.
     *
     * @return void
     */
    public function testCommentFreeFormats():void {

        # An absent extension has no comment format
        self::assertSame("", Header::get());

        # JSON must remain parseable
        self::assertSame("", Header::get("json"));

        # An arbitrary scalar is not a Python collection
        self::assertNull(PythonCollection::decode("example"));

    }

    /**
     * Test Portable Message Pack
     *
     * Validate the Composer codec against a known byte sequence without gzip.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPortableMessagePack():void {

        # Simulate the absence of both optional native codecs
        require __DIR__."/fixtures/PortableCodec.php";

        # Prepare a map with a single integer
        $data = [
            "id"    =>  7
        ];

        # Use the MessagePack map, fixed string and positive integer encodings
        $encoded = "\x81\xa2id\x07";

        # Confirm interoperability with the expected binary form
        self::assertSame($encoded, MessagePack::encode($data));

        # Recognize the complete payload
        self::assertTrue(MessagePack::check($encoded));

        # Reject the truncated map
        self::assertFalse(MessagePack::check(substr($encoded, 0, -1)));

        # Decode the entire map
        self::assertSame($data, MessagePack::decode($encoded));

        # Refuse to persist unsupported callbacks
        self::assertNull(MessagePack::create($this->_root."/callback.msgpack", [
            "callback"    =>  static fn() => true
        ]));

        # Keep an encoding failure from leaving a partial file
        self::assertFileDoesNotExist($this->_root."/callback.msgpack");

        # Reject requests for unavailable decompression
        self::assertFalse(MessagePack::check($encoded, true));

        # Keep the error explicit on a direct decode
        $this->expectException(CrazyException::class);

        # Identify the missing function
        $this->expectExceptionMessage("gzdecode");

        # Attempt to read a compressed document
        MessagePack::decode($encoded, false, true);

    }

    /**
     * Test Web Request Path
     *
     * Preserve the original query and omit host and fragment in an HTTP runtime.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWebRequestPath():void {

        # Select a web runtime in the isolated server namespace
        define("CrazyPHP\\Library\\System\\PHP_SAPI", "fpm-fcgi");

        # Simulate a proxy supplying an absolute URI
        $_SERVER["REQUEST_URI"] = "https://app.test/form?a=1&b=two%20words#tab";

        # Keep only the route and encoded query
        self::assertSame("/form?a=1&b=two%20words", Server::getWebRequest());

        # Remove the optional URI
        unset($_SERVER["REQUEST_URI"]);

        # Default to the site root
        self::assertSame("/", Server::getWebRequest());

    }

    /**
     * Test Existing Request ID
     *
     * Preserve correlation when a request already has a valid identifier.
     *
     * @return void
     */
    public function testExistingRequestId():void {

        # Create a unique identifier for this request
        $id = Uuid::create();

        # Prepare the incoming request
        $request = new ServerRequest("GET", "/", [
            Uuid::HEADER    =>  $id
        ]);

        # Avoid replacing a known request ID
        self::assertSame($id, Uuid::append($request)->getHeaderLine(Uuid::HEADER));

        # Reject malformed identifiers
        $this->expectException(InvalidUuidStringException::class);

        # Exercise the strict parser
        Uuid::isValid("not-a-uuid");

    }

}
