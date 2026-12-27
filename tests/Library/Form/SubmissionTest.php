<?php declare(strict_types=1);
/**
 * Form Submission Tests
 *
 * Verify processing, validation and summaries for typed fields.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Form;

/**
 * Dependances
 */
use CrazyPHP\Library\State\Components\Form;
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\Form\Validate;
use CrazyPHP\Library\Form\Process;
use CrazyPHP\Library\Form\Query;
use PHPUnit\Framework\TestCase;

/**
 * Form Submission
 *
 * Verify processing, validation and summaries for typed fields.
 */
class SubmissionTest extends TestCase {

    /** Public Methods | Tests
     ******************************************************
     */

    /**
     * Test Date Range Defaults
     *
     * A list of submitted endpoints must not become a picker default.
     *
     * @return void
     */
    public function testDateRangeDefaults():void {

        # Use the same calendar days for both input formats
        $dates = [
            "2026-03-01",
            "2026-03-05"
        ];

        # Configure a multiple date field
        $field = [
            "name"        =>  "period",
            "type"        =>  "date",
            "multiple"    =>  true
        ];

        # Prepare a form with independent date fields
        $form = new Form();

        # Submit the unsupported default
        $form->pushItem($field + [
            "default"    =>  $dates
        ]);

        # Leave the initial selection empty
        $this->assertNull($form->getItems()[0]["default"]);

        # Submit the same endpoints as a picker interval
        $form->pushItem($field + [
            "default"    =>  implode(" - ", $dates)
        ]);

        # Preserve both dates in the normalized default
        $this->assertSame("2026-03-01 - 2026-03-05", $form->getItems()[1]["default"]);

    }

    /**
     * Test Custom Field Processing
     *
     * @return void
     */
    public function testCustomFieldProcessing():void {

        # Define a field type supplied by the application
        $form = new class extends Form {

            /** Protected Methods
             ******************************************************
             */

            /**
             * Process Product Code
             *
             * @param string $value Submitted product identifier
             * @param array $item Field configuration
             * @return string
             */
            protected function _processItemsTypeSku(string $value, array $item):string {

                # Normalize the identifier with the configured prefix
                $result = $item["prefix"].strtoupper($value);

                # Return the product code
                return $result;

            }

        };

        # Invoke the application processor with its field configuration
        $this->assertSame("SKU-ABC", $form->processItem("abc", [
            "type"      =>  "sku",
            "prefix"    =>  "SKU-"
        ]));

        # Preserve unhandled field values
        $this->assertSame("abc", $form->processItem("abc", [
            "type"    =>  "text"
        ]));

    }

    /**
     * Test Callback Serialization
     *
     * Preserve zero and decoded records across processing, validation and compilation.
     *
     * @return void
     */
    public function testCallbackSerialization():void {

        # Convert the submitted field values in declaration order
        $processor = new Process([
            [
                "name"       =>  "offset",
                "type"       =>  "INT",
                "value"      =>  "000",
                "process"    =>  [
                    "intval"
                ]
            ],
            [
                "name"       =>  "tags",
                "type"       =>  "ARRAY",
                "value"      =>  [
                    "blue",
                    "blue",
                    "red"
                ],
                "process"    =>  [
                    "array_unique",
                    "array_values"
                ]
            ],
            [
                "name"       =>  "options",
                "type"       =>  "JSON",
                "value"      =>  ' {"enabled":false} ',
                "process"    =>  [
                    "trim",
                    "json_decode"
                ]
            ]
        ]);

        # Validate the converted fields before compiling the submission
        $validated = (new Validate($processor->getResult()))->getResult();

        # Build the named payload
        $values = Process::compilate($validated);

        # Keep zero as a numeric offset
        $this->assertSame(0, $values["offset"]);

        # Reindex the tags after duplicate removal
        $this->assertSame([
            "blue",
            "red"
        ], $values["tags"]);

        # Preserve the decoded boolean property
        $this->assertFalse($values["options"]->enabled);

    }

    /**
     * Test Typed Values
     *
     * Run built-in processors and callbacks in declaration order.
     *
     * @return void
     */
    public function testTypedValues():void {

        # Pass mixed input types through the same form processor
        $form = new Process([
            [
                "type"       =>  "INT",
                "value"      =>  "007",
                "process"    =>  [
                    "intval"
                ]
            ],
            [
                "type"       =>  "DECIMAL",
                "value"      =>  "-1.50",
                "process"    =>  [
                    "abs"
                ]
            ],
            [
                "type"       =>  "VARCHAR(100)",
                "value"      =>  "  Démo équipe  ",
                "process"    =>  [
                    "trim",
                    "clean",
                    "strtoupper"
                ]
            ],
            [
                "type"       =>  "ARRAY",
                "value"      =>  [
                    "red",
                    "blue"
                ],
                "process"    =>  [
                    "array_reverse"
                ]
            ],
            [
                "type"       =>  "BOOL",
                "value"      =>  "off",
                "process"    =>  [
                    "bool"
                ]
            ],
            [
                "type"       =>  "JSON",
                "value"      =>  '  {"count":0}  ',
                "process"    =>  [
                    "trim"
                ]
            ],
            [
                "type"       =>  "FILE",
                "value"      =>  [
                    "document.txt"
                ],
                "process"    =>  [
                    "current",
                    "strtoupper"
                ]
            ],
            [
                "type"       =>  "FILE",
                "value"      =>  "existing.txt",
                "process"    =>  [
                    "strtoupper"
                ]
            ],
            [
                "type"     =>  "INT",
                "value"    =>  ""
            ],
            [
                "type"     =>  "DECIMAL",
                "value"    =>  ""
            ]
        ]);

        # Assert concrete result types and preserve the existing file reference
        $this->assertSame([
            7,
            1.5,
            "DEMO_EQUIPE",
            [
                "blue",
                "red"
            ],
            false,
            '{"count":0}',
            "DOCUMENT.TXT",
            "existing.txt",
            null,
            null
        ], array_column($form->getResult(), "value"));

    }

    /**
     * Test Allowed Fields
     *
     * Compare selection by name with filtering by both name and type.
     *
     * @return void
     */
    public function testAllowedFields():void {

        # Describe the public input fields
        $conditions = [
            [
                "name"        =>  "title",
                "type"        =>  "VARCHAR",
                "required"    =>  true
            ],
            [
                "name"    =>  "score",
                "type"    =>  "INT"
            ]
        ];

        # Include a wrong type and an undeclared field
        $inputs = [
            [
                "name"     =>  "score",
                "type"     =>  "ARRAY",
                "value"    =>  []
            ],
            [
                "name"     =>  "title",
                "type"     =>  "VARCHAR",
                "value"    =>  "Preview"
            ],
            [
                "name"     =>  "hidden",
                "type"     =>  "BOOL",
                "value"    =>  true
            ]
        ];

        # Accept the required field alone
        $this->assertTrue(Validate::isItemsIn($inputs[1], $conditions));

        # Reject undeclared fields
        $this->assertFalse(Validate::isItemsIn($inputs, $conditions));

        # Reject a submission missing the required title
        $this->assertFalse(Validate::isItemsIn($inputs[0], $conditions));

        # Preserve input order during name selection
        $this->assertSame([
            $inputs[0],
            $inputs[1]
        ], Process::itemsIn($inputs, $conditions));

        # Retain only fields that also match the declared type
        $this->assertSame([
            $inputs[1]
        ], Process::wash($inputs, $conditions));

        # Require a descriptive error when selection misses a mandatory field
        $this->expectException(CrazyException::class);

        # Identify the missing field
        $this->expectExceptionMessage("title");

        # Select a submission with only the optional field
        Process::itemsIn($inputs[0], $conditions);

    }

    /**
     * Test Defaults And Summary
     *
     * Keep stored values separate from the human-readable confirmation.
     *
     * @return void
     */
    public function testDefaultsAndSummary():void {

        # Exercise fallback values and presentation rules on one submission
        $input = [
            [
                "name"        =>  "projectName",
                "type"        =>  "VARCHAR",
                "required"    =>  true,
                "value"       =>  "",
                "default"     =>  "Demo"
            ],
            [
                "name"     =>  "password",
                "type"     =>  "PASSWORD",
                "value"    =>  "placeholder"
            ],
            [
                "name"        =>  "roles",
                "type"        =>  "ARRAY",
                "required"    =>  true,
                "value"       =>  [],
                "default"     =>  [
                    "reader"
                ]
            ],
            [
                "name"     =>  "count",
                "type"     =>  "INT",
                "value"    =>  0
            ],
            [
                "name"     =>  "enabled",
                "type"     =>  "BOOL",
                "value"    =>  false
            ],
            [
                "name"     =>  "offset",
                "type"     =>  "DECIMAL",
                "value"    =>  null
            ],
            [
                "name"       =>  "metadata",
                "type"       =>  "JSON",
                "value"      =>  "{}",
                "process"    =>  [
                    "trim"
                ]
            ]
        ];

        # Follow the same processing sequence as the CLI
        $processed = (new Process($input))->getResult();

        # Apply defaults after processing
        $validated = (new Validate($processed))->getResult();

        # Check that compilation keeps false and zero and omits the unset decimal
        $this->assertSame([
            "projectName"    =>  "Demo",
            "password"       =>  "placeholder",
            "roles"          =>  [
                "reader"
            ],
            "count"          =>  0,
            "enabled"        =>  false,
            "metadata"       =>  "{}"
        ], Process::compilate($validated));

        # Build the preview shown before confirmation
        $summary = Process::getResultSummary($validated);

        # Present a readable label
        $this->assertSame("Demo", $summary["Project Name"]);

        # Never include the password in the preview
        $this->assertSame("*****", $summary["Password"]);

        # Encode arrays for table display
        $this->assertSame('["reader"]', $summary["Roles"]);

        # Retain raw keys when requested by a programmatic caller
        $this->assertSame("Demo", Validate::getResultSummary($validated, rawName: true)["projectName"]);

    }

    /**
     * Test Validation Order And Result Shape
     *
     * Preserve the same defaults in single fields and multi-field submissions.
     *
     * @return void
     */
    public function testValidationOrderAndResultShape():void {

        # Use a length-qualified text type and a JSON field
        $fields = [
            [
                "name"        =>  "label",
                "type"        =>  " varchar(32) ",
                "required"    =>  true,
                "default"     =>  "Draft",
                "value"       =>  ""
            ],
            [
                "name"        =>  "options",
                "type"        =>  "JSON",
                "required"    =>  true,
                "default"     =>  "{}",
                "value"       =>  ""
            ]
        ];

        # Exercise both positions for both fields
        foreach([
            $fields,
            array_reverse($fields)
        ] as $inputs){

            # Validate the entire submission
            $values = (new Validate($inputs))->getResult();

            # Compare the resulting values by field name
            $this->assertSame("Draft", array_column($values, "value", "name")["label"]);

            # Require the JSON fallback even before a text field
            $this->assertSame("{}", array_column($values, "value", "name")["options"]);

            # Keep the single-field result unwrapped
            $this->assertSame($values[0], (new Validate($inputs[0]))->getResult());

        }

        # An empty collection contains no field to validate
        $this->assertSame([], (new Validate())->getResult());

    }

    /**
     * Test Invalid Field Types
     *
     * Reject invalid types at validation time before persisting the result.
     *
     * @param string $type Declared field type
     * @param mixed $value Invalid submitted value
     * @return void
     */
    #[TestWith([
        "VARCHAR",
        []
    ])]
    #[TestWith([
        "ARRAY",
        "flat"
    ])]
    #[TestWith([
        "BOOL",
        "maybe"
    ])]
    #[TestWith([
        "JSON",
        "{broken"
    ])]
    #[TestWith([
        "INT",
        "unknown"
    ])]
    #[TestWith([
        "DECIMAL",
        "invalid"
    ])]
    public function testInvalidFieldTypes(string $type, mixed $value):void {

        # Expect an application error for the identified field
        $this->expectException(CrazyException::class);

        # Keep the field name in the diagnostic
        $this->expectExceptionMessage("example");

        # Validate the unprocessed value
        new Validate([
            [
                "name"     =>  "example",
                "type"     =>  $type,
                "value"    =>  $value
            ]
        ]);

    }

    /**
     * Test Upload Errors
     *
     * Check both the boolean and exception forms of the validator.
     *
     * @return void
     */
    public function testUploadErrors():void {

        # Accept the inclusive limit
        $this->assertTrue(Validate::isValidFile([
            "error"    =>  UPLOAD_ERR_OK,
            "size"     =>  1000000
        ]));

        # Reject malformed metadata and unsuccessful uploads
        foreach([
            [],
            [
                "error"    =>  []
            ],
            [
                "error"    =>  UPLOAD_ERR_NO_FILE
            ],
            [
                "error"    =>  UPLOAD_ERR_INI_SIZE
            ],
            [
                "error"    =>  UPLOAD_ERR_FORM_SIZE
            ],
            [
                "error"    =>  UPLOAD_ERR_PARTIAL
            ],
            [
                "error"    =>  UPLOAD_ERR_OK,
                "size"     =>  1000001
            ]
        ] as $file){

            # Return false in non-throwing mode
            $this->assertFalse(Validate::isValidFile($file));

        }

        # Check the exception path used for form file fields
        $this->expectException(CrazyException::class);

        # Require a meaningful failure for an unselected file
        $this->expectExceptionMessage("No file sent");

        # Validate a complete PHP file descriptor
        new Validate([
            [
                "name"     =>  "document",
                "type"     =>  "FILE",
                "value"    =>  [
                    "name"        =>  "",
                    "type"        =>  "",
                    "tmp_name"    =>  "",
                    "size"        =>  0,
                    "error"       =>  UPLOAD_ERR_NO_FILE
                ]
            ]
        ]);

    }

    /**
     * Web Addresses
     *
     * Apply HTTPS only to the outer HTTP address.
     *
     * @return void
     */
    public function testWebAddresses():void {

        # Upgrade a plain host name
        $this->assertSame("https://example.test", Process::https("example.test"));

        # Normalize a protocol-relative address
        $this->assertSame("https://example.test", Process::https("//example.test"));

        # Keep nested link parameters
        $this->assertSame("https://example.test/?to=http://other.test", Process::https("HTTP://example.test/?to=http://other.test"));

        # Preserve HTTPS
        $this->assertSame("https://example.test", Process::https("https://example.test"));

        # Leave a missing value empty
        $this->assertSame("", Process::https(""));

    }

    /**
     * Field Normalization
     *
     * Normalize identifiers and check email and address syntax.
     *
     * @return void
     */
    public function testFieldNormalization():void {

        # Preserve case by default
        $this->assertSame("Ab9", Process::alphanumeric("A-b 9!"));

        # Allow explicit lowercase
        $this->assertSame("ab9", Process::alphanumeric("A-b 9!", true));

        # Format a name
        $this->assertSame("New Team", Process::ucwords("new team"));

        # Normalize a label
        $this->assertSame("new", Process::strtolower("NEW"));

        # Preserve valid email
        $this->assertSame("name@example.test", Process::email("name@example.test"));

        # Reject an incomplete domain
        $this->assertSame("", Process::email("name@"));

        # Recognize valid email
        $this->assertTrue(Validate::isEmail("name@example.test"));

        # Check IPv6
        $this->assertTrue(Validate::isIpAddress("::1"));

        # Reject an invalid IPv4 address
        $this->assertFalse(Validate::isIpAddress("999.0.0.1"));

    }

    /**
     * Query Arguments
     *
     * Reject malformed options while preserving the original request.
     *
     * @return void
     */
    public function testQueryArguments():void {

        # Save the original request
        $previous = $_GET;

        try{

            # Prepare invalid arguments
            $_GET = ["filter" => "invalid", "options" => ["arguments" => "invalid"]];

            # Read the query unchanged
            $this->assertSame($_GET, Query::get());

            # Discard a scalar filter
            $this->assertNull(Query::getForFilters()[0]);

            # Pass options to an individual lookup
            $this->assertSame([$_GET["options"]], Query::getForId());

            # Require structured arguments
            $this->expectException(CrazyException::class);

            # Resolve the malformed options
            Query::getArguments();

        }finally{

            # Restore the request
            $_GET = $previous;

        }

    }

    /**
     * Boolean And Json Defaults
     *
     * Distinguish a missing value from a deliberately submitted false or zero.
     *
     * @return void
     */
    public function testBooleanAndJsonDefaults():void {

        # Define a fallback for each submitted value
        foreach([
            ["BOOL", false, true, false],
            ["BOOL", "0", true, "0"],
            ["BOOL", "", false, false],
            ["BOOL", null, true, true],
            ["JSON", "0", "{}", "0"],
            ["JSON", "false", "{}", "false"],
            ["JSON", "", "{}", "{}"],
            ["JSON", ["tag"], "{}", ["tag"]]
        ] as [$type, $value, $default, $expected]){

            # Apply validation to the submitted field
            $field = (new Validate([
                "name"        =>  "input",
                "type"        =>  $type,
                "value"       =>  $value,
                "required"    =>  true,
                "default"     =>  $default
            ]))->getResult();

            # Check the value and its type
            $this->assertSame($expected, $field["value"], $type);

        }

    }

    /**
     * Email Rule
     *
     * Validate the declared email rule without replacing valid text.
     *
     * @return void
     */
    public function testEmailRule():void {

        # Select the configured validator
        $input = [
            "name"       =>  "address",
            "type"       =>  "VARCHAR",
            "process"    =>  [
                "isEmail"
            ],
            "value"      =>  "reader@example.org"
        ];

        # Keep the original address
        $this->assertSame($input, (new Validate($input))->getResult());

        # Submit malformed input
        $input["value"] = "missing-domain";

        # Require a validation exception
        $this->expectException(CrazyException::class);

        # Check the malformed value
        new Validate($input);

    }

    /**
     * Missing Required Fields
     *
     * Report missing definitions and default values.
     *
     * @return void
     */
    public function testMissingRequiredFields():void {

        # Handle an empty list
        $this->assertSame([], Process::itemsIn());

        # Collect missing fields
        $conditions = [
            [
                "name"        =>  "project",
                "required"    =>  true
            ],
            [
                "name"        =>  "owner",
                "required"    =>  true
            ]
        ];

        try{

            # Process an unrelated field
            Process::itemsIn([
                "name"    =>  "other"
            ], $conditions);

            # Require the error
            $this->fail("Expected missing required fields.");

        }catch(CrazyException $exception){

            # Identify the missing project
            $this->assertStringContainsString("project", $exception->getMessage());

            # Identify the missing owner
            $this->assertStringContainsString("owner", $exception->getMessage());

        }

        # Require a default for absent fields
        $this->expectExceptionMessage("project");

        # Compile incomplete definitions
        Process::compilate($conditions);

    }

    /**
     * Field Callbacks
     *
     * Apply supported callbacks while preserving null and hidden fields.
     *
     * @return void
     */
    public function testFieldCallbacks():void {

        # Process a collection and a boolean
        $fields = (new Process([
            [
                "name"       =>  "tags",
                "type"       =>  "ARRAY",
                "value"      =>  [
                    "a",
                    "b"
                ],
                "process"    =>  [
                    "array_reverse"
                ]
            ],
            [
                "name"       =>  "active",
                "type"       =>  "BOOL",
                "value"      =>  "off",
                "process"    =>  [
                    "bool"
                ]
            ]
        ]))->getResult();

        # Reverse the array
        $this->assertSame([
            "b",
            "a"
        ], $fields[0]["value"]);

        # Parse the boolean
        $this->assertFalse($fields[1]["value"]);

        # Summarize an empty submission
        $this->assertSame([], Validate::getResultSummary());

        # Summarize a missing password
        $this->assertSame([
            "Secret"    =>  null
        ], Validate::getResultSummary([

            [
                "name"     =>  "secret",
                "type"     =>  "PASSWORD",
                "value"    =>  null
            ]

        ]));

    }

    /**
     * Test Incompatible Values
     *
     * @return void
     */
    public function testIncompatibleValues():void {

        # Pass incompatible values with a processor that must not be called
        $input = [
            [
                "type"       =>  "VARCHAR",
                "value"      =>  [],
                "process"    =>  [
                    "trim"
                ]
            ],
            [
                "type"       =>  "ARRAY",
                "value"      =>  "text",
                "process"    =>  [
                    "array_reverse"
                ]
            ],
            [
                "type"       =>  "JSON",
                "value"      =>  null,
                "process"    =>  [
                    "json_encode"
                ]
            ]
        ];

        # Leave incompatible inputs for validation
        $this->assertSame($input, (new Process($input))->getResult());

        # Leave the submission intact without a filter
        $this->assertSame($input, Process::wash($input));

        # Allow unrestricted fields
        $this->assertTrue(Validate::isItemsIn($input));

    }

    /**
     * Test Boolean Callback
     *
     * @return void
     */
    public function testBooleanCallback():void {

        # Chain the native converter and an application callback
        $fields = (new Process([
            [
                "type"       =>  "BOOL",
                "value"      =>  "off",
                "process"    =>  [
                    "bool",
                    static fn(bool $value):bool => !$value
                ]
            ]
        ]))->getResult();

        # Observe the callback result
        $this->assertTrue($fields[0]["value"]);

    }

    /**
     * Test Optional File Default
     *
     * @return void
     */
    public function testOptionalFileDefault():void {

        # Use an existing file reference when the user has not uploaded a replacement
        $input = new Validate([
            "name"       =>  "avatar",
            "type"       =>  "FILE",
            "value"      =>  "",
            "default"    =>  "profile.png"
        ]);

        # Preserve the reference
        $this->assertSame("profile.png", $input->getResult()["value"]);

        # Keep missing defaults absent
        $this->assertNull(Process::setDefault());

        # Reject an unavailable callback class
        $this->assertFalse(Validate::isStaticMethod("UnknownFormFixture::defaultValue"));

    }

    /**
     * Test Raw Array Summary
     *
     * @return void
     */
    public function testRawArraySummary():void {

        # Use a value that would otherwise be serialized
        $tags = [
            "review",
            "release"
        ];

        # Keep the raw value
        $summary = Validate::getResultSummary([
            [
                "name"     =>  "HTTPStatus",
                "type"     =>  "ARRAY",
                "value"    =>  $tags,
                "raw"      =>  true
            ]
        ]);

        # Normalize the acronym and preserve the array
        $this->assertSame($tags, $summary["Http Status"]);

    }

    /**
     * Test Invalid Number
     *
     * @param string $type Numeric type
     * @param mixed $value Invalid submitted number
     * @param bool $required Whether the field is required
     * @return void
     */
    #[TestWith([
        "INT",
        "none",
        false
    ])]
    #[TestWith([
        "INT",
        "none",
        true
    ])]
    #[TestWith([
        "INT",
        "1.5",
        true
    ])]
    #[TestWith([
        "INT",
        false,
        false
    ])]
    #[TestWith([
        "DECIMAL",
        "none",
        false
    ])]
    #[TestWith([
        "DECIMAL",
        "none",
        true
    ])]
    #[TestWith([
        "DECIMAL",
        INF,
        false
    ])]
    #[TestWith([
        "DECIMAL",
        NAN,
        true
    ])]
    public function testInvalidNumber(string $type, mixed $value, bool $required):void {

        # Reject malformed numbers regardless of field presence rules
        $this->expectException(CrazyException::class);

        # Identify the field to correct
        $this->expectExceptionMessage("quantity");

        # Submit the value directly for validation
        new Validate([
            "name"        =>  "quantity",
            "type"        =>  $type,
            "value"       =>  $value,
            "required"    =>  $required
        ]);

    }

    /**
     * Test Numeric Field Validation
     *
     * @param bool $required Whether the fields are required
     * @return void
     */
    #[TestWith([
        false
    ])]
    #[TestWith([
        true
    ])]
    public function testNumericFieldValidation(bool $required):void {

        # Include formatted numbers and values awaiting defaults
        $fields = [
            [
                "type"        =>  "INT",
                "required"    =>  $required,
                "value"       =>  "000"
            ],
            [
                "type"        =>  "DECIMAL(8,2)",
                "required"    =>  $required,
                "value"       =>  "-1.50"
            ],
            [
                "type"        =>  "DECIMAL",
                "required"    =>  $required,
                "value"       =>  0
            ],
            [
                "type"        =>  "INT",
                "required"    =>  $required,
                "value"       =>  null
            ],
            [
                "type"        =>  "DECIMAL",
                "required"    =>  $required
            ]
        ];

        # Validate raw values without changing their representation
        $this->assertSame($fields, (new Validate($fields))->getResult());

        # Convert the decimal as the submission pipeline does
        $processed = (new Process([
            $fields[1]
        ]))->getResult();

        # Accept the converted fractional value
        $this->assertSame(-1.5, (new Validate($processed))->getResult()[0]["value"]);

    }

    /**
     * Test Project File Processor
     *
     * Pass the application-provided upload reference to the next processor.
     *
     * @return void
     */
    public function testProjectFileProcessor():void {

        # Represent an application upload without copying a file
        $fields = [
            [
                "type"       =>  "FILE",
                "value"      =>  [
                    "name"    =>  "preview.png"
                ],
                "process"    =>  [
                    "storeInLocalAndGetPath",
                    "basename"
                ]
            ]
        ];

        # Implement the optional storage handler in the application
        $processor = new class($fields) extends Process {

            /** Public Methods
             ******************************************************
             */

            /**
             * Resolve File Path
             *
             * @param array $file Uploaded file description
             * @return string Local reference
             */
            public function storeInLocalAndGetPath(array $file):string {

                # Resolve the fixture path
                $result = "uploads/".$file["name"];

                # Return result
                return $result;

            }

        };

        # Require the second processor to receive the new string value
        $this->assertSame("preview.png", $processor->getResult()[0]["value"]);

    }

}
