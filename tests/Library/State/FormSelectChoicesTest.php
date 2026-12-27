<?php declare(strict_types=1);
/**
 * Form Select Choices Test
 *
 * Verify select shorthand at the PHP-to-template state boundary.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\State;

/**
 * Dependencies
 */
use CrazyPHP\Library\State\Components\Form;
use PHPUnit\Framework\TestCase;

/**
 * Form Select Choices Test
 *
 * Cover shorthand choices and compatibility with existing select collections.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
class FormSelectChoicesTest extends TestCase {

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Shorthand Choices
     *
     * @return void
     */
    public function testShorthandChoices():void {

        # Test single and multiple choices in forms and filters
        foreach([
            false,
            true
        ] as $filter){

            foreach([
                false,
                true
            ] as $multiple){

                # Set the default selection
                $default = $multiple ? [
                    "Shot",
                    "Asset"
                ] : "Asset";

                # Normalize shorthand choices
                $form = new Form([
                    "filter"    =>  $filter,
                    "items"     =>  [
                        [
                            "name"        =>  "type",
                            "type"        =>  "select",
                            "multiple"    =>  $multiple,
                            "default"     =>  $default,
                            "select"      =>  [
                                "Shot",
                                "Asset",
                                "Sequence"
                            ],
                        ]
                    ],
                ]);
                $item = $form->getItems()[0];

                # Assert each shorthand supplies both the value and label
                $this->assertSame([
                    [
                        "value"    =>  "Shot",
                        "label"    =>  "Shot"
                    ],
                    [
                        "value"    =>  "Asset",
                        "label"    =>  "Asset"
                    ],
                    [
                        "value"    =>  "Sequence",
                        "label"    =>  "Sequence"
                    ],
                ], $item["select"]);

                # Assert the default selection is preserved
                $this->assertSame($default, $item["default"]);

            }

        }

    }

    /**
     * Test Mixed Choices And Numeric Zero
     *
     * @return void
     */
    public function testMixedChoicesAndNumericZero():void {

        # Set a detailed choice alongside shorthand and numeric values
        $detailed = [
            "value"       =>  "Asset",
            "label"       =>  "Production asset",
            "disabled"    =>  true,
            "default"     =>  true,
        ];
        $form = new Form([
            "items"    =>  [
                [
                    "type"      =>  "select",
                    "select"    =>  [
                        "Shot",
                        $detailed,
                        0,
                        1.5
                    ],
                ]
            ],
        ]);

        # Assert detailed choices and numeric value types are preserved
        $this->assertSame([
            [
                "value"    =>  "Shot",
                "label"    =>  "Shot"
            ],
            $detailed,
            [
                "value"    =>  0,
                "label"    =>  "0"
            ],
            [
                "value"    =>  1.5,
                "label"    =>  "1.5"
            ],
        ], $form->getItems()[0]["select"]);

    }

    /**
     * Test Existing Collections Remain Intact
     *
     * @return void
     */
    public function testExistingCollectionsRemainIntact():void {

        # Test empty, remote and detailed option collections
        foreach([
            [],
            [
                "url"      =>  "/api/options",
                "value"    =>  "id",
                "label"    =>  "name"
            ],
            [
                [
                    "value"    =>  "Shot",
                    "label"    =>  "Shot"
                ]
            ],
        ] as $options){

            # Normalize the existing configuration
            $form = new Form([
                "items"    =>  [
                    [
                        "type"      =>  "select",
                        "select"    =>  $options
                    ]
                ]
            ]);

            # Assert the collection is unchanged
            $this->assertSame($options, $form->getItems()[0]["select"]);

        }

    }

    /**
     * Test Date Bounds
     *
     * @return void
     */
    public function testDateBounds():void {

        # Prepare a field with valid dates in reverse order
        $first = [
            "value"    =>  "2024-02-29"
        ];

        # Prepare a later bound
        $last = [
            "value"    =>  "2025-03-01"
        ];

        # Collect fields with two, one or invalid bounds
        $form = new Form();

        # Normalize the selections through the public builder
        foreach([
            [$last, $first],
            [$first],
            [1    =>  $last],
            [$first, ["value"    =>  "2025-02-29"]],
            [["value"    =>  []], $last]
        ] as $selection){

            # Retain the supplied position of each date
            $form->pushItem([
                "type"      =>  "date",
                "select"    =>  $selection
            ]);

        }

        # Inspect the result used by the template
        $items = $form->render()["items"];

        # Sort the complete range
        $this->assertSame([$first, $last], $items[0]["select"]);

        # Preserve a lower bound
        $this->assertSame([$first], $items[1]["select"]);

        # Preserve an upper bound
        $this->assertSame([1    =>  $last], $items[2]["select"]);

        # Reject malformed and impossible dates without aborting the form
        foreach(array_slice($items, 3) as $item){

            # Omit invalid choices
            $this->assertSame([], $item["select"]);

            # Report the error on the affected field
            $this->assertStringContainsString("Invalid date range", $item["error"][0]["message"]);

        }

    }

    /**
     * Test Form Metadata And Bounds
     *
     * @return void
     */
    public function testFormMetadataAndBounds():void {

        # Set the page-facing form options
        $form = (new Form())
            ->setTitle("Reports")
            ->setEntity("report")
            ->setPost("/save")
            ->setOnReady("last/1")
            ->setDescription("Edit a report")
        ;

        # Apply the same reversed limits to both numeric controls
        foreach([
            "range",
            "number"
        ] as $type){

            # Include a third limit that should be ignored
            $form->pushItem([
                "type"       =>  $type,
                "select"     =>  [
                    ["value"    =>  "20"],
                    ["value"    =>  "-1"],
                    ["value"    =>  500]
                ],
                "default"    =>  "0"
            ]);

        }

        # Supply invalid number and password defaults
        $form->pushItems([
            [
                "type"       =>  "number",
                "default"    =>  "invalid"
            ],
            [
                "type"       =>  "password",
                "default"    =>  "placeholder"
            ]
        ]);

        # Render the full configuration
        $data = $form->render(false);

        # Keep the application metadata
        $this->assertSame("Reports", $data["title"]);

        # Preserve the entity name
        $this->assertSame("report", $data["entity"]);

        # Preserve the requested submission endpoint
        $this->assertSame("/save", $data["post"]);

        # Preserve the loading action
        $this->assertSame("last/1", $data["onready"]);

        # Keep the visible description
        $this->assertSame("Edit a report", $data["description"]);

        # Check both boundary conversions
        foreach(array_slice($data["items"], 0, 2) as $field){

            # Keep ordered integer values
            $this->assertSame([-1, 20], array_column($field["select"], "value"));

        }

        # Preserve zero as an integer
        $this->assertSame(0, $data["items"][1]["default"]);

        # Keep invalid values out of the default
        $this->assertNull($data["items"][2]["default"]);

        # Attach the validation error
        $this->assertCount(1, $data["items"][2]["error"]);

        # Mask the password default
        $this->assertSame("Password", $data["items"][3]["default"]);

    }

}
