<?php declare(strict_types=1);
/**
 * Test State
 *
 * Test State Classes
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace Tests\Library\File;

/**
 * Dependances
 */
use CrazyPHP\Library\Model\Schema;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * Schema Test
 *
 * Methods for test schema
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class SchemaTest extends TestCase {
    
    /** Public constants
     ******************************************************
     */

    /** @var array SCHEMA */
    public const SCHEMA = [
        [
            'name'     =>  'type',
            'label'    =>  'Entity type',
            'type'     =>  'VARCHAR',
        ],
        [
            'name'     =>  'id',
            'label'    =>  'SG ID of the project',
            'type'     =>  'INT',
        ],
        [
            'name'     =>  'attributes.name',
            'label'    =>  'Name of the project',
            'type'     =>  'VARCHAR',
        ],
        [
            'name'     =>  'attributes.sg_release_title',
            'label'    =>  'Release title of the project',
            'type'     =>  'VARCHAR',
        ],
        [
            'name'     =>  'attributes.image',
            'label'    =>  'Image of the show',
            'type'     =>  'VARCHAR',
        ],
        [
            'name'     =>  'links.self',
            'label'    =>  'Links to Api of ShotGrid',
            'type'     =>  'VARCHAR',
        ],
    ];

    /** @var array ITEM */
    public const ITEM = [
        'type'             =>  'Project',
        'attributes'       =>  [
            'name'                =>  'test',
            'image'               =>  '',
            'sg_release_title'    =>  'test2',
        ],
        'relationships'    =>  [],
        'id'               =>  1111,
        'links'            =>  [
            'self'    =>  '/api/v1/entity/projects/1111',
        ],
    ];

    /** @var array ITEM_FILTERED */
    public const ITEM_FILTERED = [
        'attributes'    =>  [
            'image'    =>  'toto',
        ]
    ];

    /** @cont array EXPECTED */
    public const EXPECTED = [
        [
            'type'          =>  'Project',
            'id'            =>  1111,
            'attributes'    =>  [
                'name'                =>  'test',
                'sg_release_title'    =>  'test2',
                'image'               =>  '',
            ],
            'links'         =>  [
                'self'    =>  '/api/v1/entity/projects/1111',
            ],
        ],
    ];

    /** @cont array EXPECTED_FILTERED */
    public const EXPECTED_FILTERED = [
        [
            'attributes'    =>  [
                'image'    =>  'toto',
            ],
        ],
    ];

    /** Public method | Preparation
     ******************************************************
     */

    /**
     * Set Up Before Class
     * 
     * This method is called before the first test of this test class is run.
     * 
     * @return void
     */
    public static function setUpBeforeClass():void {

        # Setup env
        Env::set([
            # App root for composer class
            "crazyphp_root"      =>  getcwd(),
            "config_location"    =>  "@crazyphp_root/resources/Yml"
        ]);

    }


    /**
     * Tear Down After Class
     * 
     * This method is called after the last test of this test class is run.
     * 
     * @return void
     */
    public static function tearDownAfterClass():void {

        # Reset env variables
        Env::reset();

    }

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Page State
     * 
     * Test envAndConfigValues function
     * 
     * @return void
     */
    public function testPageState():void {

        # New schema
        $schema = new Schema(self::SCHEMA, [
            self::ITEM
        ], [
            "flatten"    =>  true,
        ]);

        # Get result
        $result = $schema->getResultSummary();

        # Assert
        $this->assertEquals(self::EXPECTED, $result);

    }

    /**
     * Test Skip Empty Value
     * 
     * Test envAndConfigValues function
     * 
     * @return void
     */
    public function testSkipEmptyValue():void {

        # New schema
        $schema = new Schema(self::SCHEMA, [
            self::ITEM_FILTERED
        ], [
            "flatten"           =>  true,
            "phpunit_test"      =>  true,
            "skipEmptyValue"    =>  true
        ]);

        # Get result
        $result = $schema->getResultSummary();

        # Assert
        $this->assertEquals(self::EXPECTED_FILTERED, $result);

    }

    /**
     * Row Selection
     *
     * Filter rows by matching attributes and return their types independently.
     *
     * @return void
     */
    public function testRowSelection():void {

        # Declare two attributes
        $columns = [["name" => "id", "type" => "INT"], ["name" => "role", "type" => "VARCHAR"]];

        # Add the initial row
        $schema = new Schema($columns, ["id" => 1, "role" => "writer"]);

        # Append another role
        $schema->pushValues(["id" => 2, "role" => "editor"]);

        # Keep one row
        $schema->filtersValues(["role" => "editor"]);

        # Check the selected count
        $this->assertSame(1, $schema->getCount());

        # Check the retained row
        $this->assertSame(2, $schema->getResultSummary()[0]["id"]);

        # Inspect the column definitions
        $schema->setAttributesAsValues();

        # Count both columns
        $this->assertSame(2, $schema->getCount());

        # Read the type map
        $this->assertSame(["id" => "INT", "role" => "VARCHAR"], $schema->getResultSummary());

        # Reject definitions without types
        $this->assertFalse(Schema::validate([["name" => "role"]]));

    }

    /**
     * Required Columns
     *
     * Report the missing attribute before attempting validation.
     *
     * @return void
     */
    public function testRequiredColumns():void {

        # Create a required field
        $schema = new Schema([["name" => "title", "type" => "VARCHAR", "required" => true]]);

        # Report the field name
        $this->expectExceptionMessage('"title" is required');

        # Submit an unrelated value
        $schema->pushValues(["unknown" => 3]);

    }

    /**
     * Optional Columns
     *
     * Use empty scalar and collection defaults when a row omits optional fields.
     *
     * @return void
     */
    public function testOptionalColumns():void {

        # Prepare the schema
        $columns = [];

        # Declare the optional types
        foreach(["VARCHAR", "BOOL", "ARRAY", "FILE", "JSON"] as $type)

            # Create a named field
            $columns[] = ["name" => strtolower($type), "type" => $type];

        # Submit a partial row
        $schema = new Schema($columns, ["unknown" => "skip"]);

        # Extract scalar fields
        $row = $schema->getResult(["skipAttributes" => ["file", "json"]])[0];

        # Verify the typed defaults
        $this->assertSame(["", false, []], array_column($row, "value"));

    }

    /**
     * Test Empty Schema Changes
     *
     * Existing columns and values should survive an empty removal request.
     *
     * @return void
     */
    public function testEmptySchemaChanges():void {

        # Provide a single visible field
        $schema = new Schema(
            [
                [
                    "name"    =>  "title",
                    "type"    =>  "VARCHAR"
                ]
            ],
            [
                "title"    =>  "Review"
            ]
        );

        # Reapply the same field selection
        $changes = $schema->changeAttributesStatusWithFilters([
            "title"
        ]);

        # No field status needs to change
        $this->assertSame([], $changes);

        # Supply an empty deletion list
        $schema->removeValues([]);

        # Preserve the submitted field
        $this->assertSame("Review", $schema->getResultSummary()[0]["title"]);

    }

    /**
     * Filter a summary without mutating the source rows.
     *
     * @return void
     */
    public function testSummarySkipsSelectedAttributesPerCall():void {

        # Define independent identifiers and labels
        $columns = [
            ["name" => "id", "type" => "INT"],
            ["name" => "label", "type" => "VARCHAR"]
        ];

        # Keep two distinct rows for the same schema
        $rows = [
            ["id" => 1, "label" => "First"],
            ["id" => 2, "label" => "Second"]
        ];

        # Load both rows
        $schema = new Schema($columns, $rows);

        # Skip only the requested attribute on each row
        $this->assertSame(
            [["id" => 1], ["id" => 2]],
            $schema->getResultSummary(["skipAttributes" => ["", "label", "unknown"]])
        );

        # Ignore malformed selection lists consistently with getResult
        $this->assertSame($rows, $schema->getResultSummary(["skipAttributes" => "label"]));

        # Leave subsequent unfiltered calls intact
        $this->assertSame($rows, $schema->getResultSummary());

    }

}
