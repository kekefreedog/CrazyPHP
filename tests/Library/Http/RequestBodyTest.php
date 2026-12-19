<?php declare(strict_types=1);
/**
 * Request Body Tests
 *
 * Check field ordering, upload contents and multipart error responses.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Http;

/**
 * Dependances
 */
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\Http\RequestBody;
use CrazyPHP\Exception\CrazyException;
use PHPUnit\Framework\TestCase;

/**
 * Request Body
 *
 * Check field ordering, upload contents and multipart error responses.
 */
class RequestBodyTest extends TestCase {

    /** Public Methods | Tests
     ******************************************************
     */

    /**
     * Test Multipart Fields And Files
     *
     * Preserve binary data, repeated fields and the PHP upload array shape.
     *
     * @return void
     */
    public function testMultipartFieldsAndFiles():void {

        # Include bytes that a text parser could truncate
        $bytes = "a\0b\r\nc";

        # Simulate a form with two upload slots and only one selected file
        $data = RequestBody::multipart(
            "--sample\r\nContent-Disposition: form-data; name=\"title\"\r\n\r\nExample\r\n".
            "--sample\r\nContent-Disposition: form-data; name=\"tags[]\"\r\n\r\nfirst\r\n".
            "--sample\r\nContent-Disposition: form-data; name=\"tags[]\"\r\n\r\nsecond\r\n".
            "--sample\r\nContent-Disposition: form-data; name=\"docs[]\"; filename=\"a.bin\"\r\n".
            "Content-Type: application/octet-stream\r\n\r\n".$bytes."\r\n".
            "--sample\r\nContent-Disposition: form-data; name=\"docs[]\"; filename=\"\"\r\n\r\n\r\n".
            "--sample--\r\n"
        );

        # Keep scalar fields and ordered arrays separate
        $this->assertSame([
            "title"    =>  "Example",
            "tags"     =>  [
                "first",
                "second"
            ]
        ], $data["post"]);

        # Read both upload slots through the PHP file metadata layout
        $files = $data["files"]["docs"];

        # Retain the supplied name
        $this->assertSame("a.bin", $files["name"][0]);

        # Retain the declared MIME type
        $this->assertSame("application/octet-stream", $files["type"][0]);

        # Keep the second slot distinct from a successful zero-byte file
        $this->assertSame([
            UPLOAD_ERR_OK,
            UPLOAD_ERR_NO_FILE
        ], $files["error"]);

        # Store only the part payload in the temporary file
        $this->assertSame($bytes, file_get_contents($files["tmp_name"][0]));

        # Count bytes independently of line endings
        $this->assertSame(strlen($bytes), $files["size"][0]);

        # Avoid allocating a file for an unselected slot
        $this->assertSame("", $files["tmp_name"][1]);

    }

    /**
     * Test Invalid Multipart Data
     *
     * Reject incomplete parts, conflicting field shapes and invalid headers.
     *
     * @param string $body Encoded request
     * @return void
     */
    #[TestWith([
        "missing boundary"
    ])]
    #[TestWith([
        "--a\r\nContent-Disposition: form-data; name=\"title\"\r\n\r\nunfinished"
    ])]
    #[TestWith([
        "--a\r\nno header separator\r\n--a--"
    ])]
    #[TestWith([
        "--a\r\nContent-Disposition: form-data\r\n\r\nvalue\r\n--a--"
    ])]
    #[TestWith([
        "--a\r\nContent-Disposition: form-data; name=\"x\"; filename=\"a.txt\"\r\n\r\nx\r\n--a\r\nContent-Disposition: form-data; name=\"x[]\"; filename=\"b.txt\"\r\n\r\ny\r\n--a--"
    ])]
    public function testInvalidMultipartData(string $body):void {

        # Require a framework request error
        $this->expectException(CrazyException::class);

        # Distinguish invalid syntax from a size limit
        $this->expectExceptionCode(400);

        # Parse the submitted bytes
        RequestBody::multipart($body);

    }

    /**
     * Test Declared Size Limit
     *
     * Isolate the per-request cache and verify repeated consumers see the same error.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    public function testDeclaredSizeLimit():void {

        # Exceed the configured ceiling without allocating a large body
        $_SERVER["CONTENT_LENGTH"] = (string) PHP_INT_MAX;

        # Retain the first multipart failure
        $first = null;

        # Simulate middleware, a controller and the raw body reader
        foreach([
            "multipartRequest",
            "multipartRequest",
            "read"
        ] as $index => $method){

            # Exercise each public body reader
            try{

                # Require the declared length to be checked before parsing
                RequestBody::$method();

                # Report a missing size check
                $this->fail("An oversized request was accepted.");

            }catch(CrazyException $exception){

                # Report the correct HTTP status
                $this->assertSame(413, $exception->getCode());

                # Compare the multipart calls only
                if($index === 0){

                    # Save the original exception
                    $first = $exception;

                }elseif($index === 1){

                    # Verify the consumed request was not parsed again
                    $this->assertSame($first, $exception);

                }

            }

        }

    }

    /**
     * Test Bounded Input
     *
     * Check the body length independently of any declared size.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testBoundedInput():void {

        # Install isolated request streams
        require_once __DIR__."/RequestInput.php";

        # Set a body exactly at the configured maximum
        \CrazyPHP\Library\Http\RequestInput::$body = str_repeat("x", 1024);

        # Check the accepted length
        $this->assertSame(1024, strlen(RequestBody::read()));

        # Supply an extra byte
        \CrazyPHP\Library\Http\RequestInput::$body .= "x";

        # Check the HTTP status
        $this->expectExceptionCode(413);

        # Read the overlong input
        RequestBody::read();

    }

    /**
     * Test Read Error
     *
     * Report stream failures as invalid requests.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testReadError():void {

        # Install isolated request streams
        require_once __DIR__."/RequestInput.php";

        # Simulate an input failure
        \CrazyPHP\Library\Http\RequestInput::$body = false;

        # Check the HTTP status
        $this->expectExceptionCode(400);

        # Read the failed stream
        RequestBody::read();

    }

    /**
     * Test Multipart Limits
     *
     * Enforce separate bounds for total bytes, part count, field count and uploads.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testMultipartLimits():void {

        # Install isolated request streams
        require_once __DIR__."/RequestInput.php";

        # Prepare one valid form field
        $field = "--test\r\nContent-Disposition: form-data; name=\"tag[]\"\r\n\r\nvalue\r\n";

        # Prepare an overlong upload
        $upload = "--test\r\nContent-Disposition: form-data; name=\"file\"; filename=\"a.txt\"\r\n\r\n12345678901\r\n";

        # Exercise each limit independently
        foreach([
            "Request body is too large"         =>  str_repeat("x", 1025),
            "Too many multipart parts"          =>  str_repeat($field, 4),
            "Too many multipart fields"         =>  str_repeat($field, 3),
            "Multipart upload limit exceeded"    =>  $upload
        ] as $message => $body){

            # Check the parser
            try{

                # Submit the complete multipart document
                RequestBody::multipart($body."--test--");

                # Require a rejection
                $this->fail("Expected $message");

            }catch(CrazyException $exception){

                # Verify the size status
                $this->assertSame(413, $exception->getCode());

                # Verify the applicable limit
                $this->assertStringContainsString($message, $exception->getMessage());

            }

        }

    }

    /**
     * Test Upload Storage Failure
     *
     * Reject incomplete uploads when temporary storage is unavailable or read-only.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testUploadStorageFailure():void {

        # Install isolated request streams
        require_once __DIR__."/RequestInput.php";

        # Test allocation and write failures
        foreach([
            false,
            true
        ] as $available){

            # Configure the volume
            \CrazyPHP\Library\Http\RequestInput::$storageAvailable = $available;

            # Check storage failure handling
            try{

                # Submit a small upload
                RequestBody::multipart(
                    "--test\r\nContent-Disposition: form-data; name=\"file\"; filename=\"a.txt\"\r\n\r\nhello\r\n--test--"
                );

                # Require a rejection
                $this->fail("An unavailable upload was accepted");

            }catch(CrazyException $exception){

                # Check the insufficient storage status
                $this->assertSame(507, $exception->getCode());

            }

        }

    }

}
