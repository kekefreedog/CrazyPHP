<?php declare(strict_types=1);
/**
 * Test Json
 *
 * Test Json
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace Tests\Library\Array;

/**
 * Dependances
 */
use CrazyPHP\Library\Array\Arrays;
use PHPUnit\Framework\TestCase;

/**
 * Arrays test
 *
 * Methods for test interactions with array
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class ArraysTest extends TestCase{

    /**
     * Merge multidimensional array test
     * 
     * @return void
     */
    public function testMergeMultidimensionalArrays():void {

        # Test set
        $array11 = [
            'alpha'    =>  'alpha',
            'beta'     =>  'beta',
            'hello'    =>  [
            ]
        ];
        $array12 = [
            'beta'     =>  'tera',
            'tera'     =>  'quad',
            'hello'    =>  [
                "woow"    =>  true
            ]
        ];
        $array13 = [
            'one'    =>  [
                'two'    =>  [
                    'three'
                ]
            ]
        ];
        $array14 = [

        ];
        $result1 = [
            'alpha'    =>  'alpha',
            'beta'     =>  'tera',
            'hello'    =>  [
                "woow"    =>  true
            ],
            'tera'     =>  'quad',
            'one'      =>  [
                'two'    =>  [
                    'three'
                ]
            ]
        ];
        $mergedArrays = Arrays::mergeMultidimensionalArrays(true, $array11, $array12, $array13, $array14);
        $this->assertEquals($mergedArrays, $result1);

        # Test update
        $array21 = [
            'alpha'    =>  'alpha',
            'beta'     =>  'beta',
            'hello'    =>  [
            ]
        ];
        $array22 = [
            'beta'     =>  'tera',
            'tera'     =>  'quad',
            'hello'    =>  [
                "woow"    =>  true
            ]
        ];
        $array23 = [
            'one'    =>  [
                'two'    =>  [
                    'three'
                ]
            ]
        ];
        $result2 = [
            'alpha'    =>  'alpha',
            'beta'     =>  'tera',
            'hello'    =>  [
            ]
        ];
        $mergedArrays = Arrays::mergeMultidimensionalArrays(false, $array21, $array22, $array23);
        $this->assertEquals($mergedArrays, $result2);

        # Test empty
        $array31 = [

        ];
        $array32 = [

        ];
        $array33 = [

        ];
        $result3 = [

        ];
        $mergedArrays = Arrays::mergeMultidimensionalArrays(true, $array31, $array32, $array33);
        $this->assertEquals($mergedArrays, $result3);

    }

    /**
     * Stretch test
     * 
     * @return void
     */
    public function testStretch():void {

        # Declare input
        $input = [
            'name'              =>  'Crazy Project',
            'description'       =>  'My Crazy Web Application',
            'authors__name'     =>  'CrazyPerson',
            'authors__email'    =>  'crazy@person.com',
            'type'              =>  'library',
            'homepage'          =>  'https://github.com/kekefreedog/CrazyPHP/',
        ];

        # Declare await result
        $awaitResult = array (
            'name'           =>  'Crazy Project',
            'description'    =>  'My Crazy Web Application',
            'authors'        =>  array (
                0    =>  array (
                    'name'     =>  'CrazyPerson',
                    'email'    =>  'crazy@person.com',
                ),
            ),
            'type'           =>  'library',
            'homepage'       =>  'https://github.com/kekefreedog/CrazyPHP/',
        );

        # Result
        $result = Arrays::stretch($input);

        # Send results to php unit
        $this->assertEquals($result, $awaitResult);

    }

    /**
     * Test Parse Key
     * 
     * @return void
     */
    public function testParseKey():void {

        /* Prepare io */

        # Array
        $array = [
            "first"    =>  [
                "second"    =>  [
                    "third"    =>  "Youpi"
                ]
            ]
        ];

        # Key 1
        $key1 = "first.second.third";
        
        # Key 2
        $key2 = "first/second/third";
        
        # Key 3
        $key3 = "first/second.third";

        /* Process */

        # Test key 1
        $valueKey1 = Arrays::parseKey($key1, $array);
        
        # Test key 2
        $valueKey2 = Arrays::parseKey($key2, $array);
        
        # Test key 3
        $valueKey3 = Arrays::parseKey($key3, $array);
        
        /* Assert */
        
        $this->assertEquals($valueKey1, "Youpi");
        $this->assertEquals($valueKey2, "Youpi");
        $this->assertEquals($valueKey3, "Youpi");

    }

    /**
     * Test Fill
     * 
     * @return void
     */
    public function testFill():void {

        /* Prepare io */

        # Array
        $array = [
            "first"    =>  [
                "second"    =>  [
                    "third"     =>  "Youpi",
                    "fourth"    =>  "Woow"
                ]
            ],
            "other"    =>  [
                "lola"    =>  [
                    1,
                    2
                ]
            ]
        ];

        # Result waited
        $resultWaited = [
            "first"    =>  [
                "second"    =>  [
                    "third"    =>  "Youpi",
                ]
            ],
            "other"    =>  [
                "lola"    =>  [
                    1,
                    2
                ]
            ]
        ];

        # Key 1
        $key1 = "first.second.third";
        $key2 = "other.lola";

        # Result
        $result = [];

        /* Process */

        # Fill result
        Arrays::fill($result, $key1, Arrays::parseKey($key1, $array));
        Arrays::fill($result, $key2, Arrays::parseKey($key2, $array));

        /* Assert */
        $this->assertEquals($result, $resultWaited);


    }

    /**
     * Test Has
     * 
     * @return void
     */
    public function testHas():void {

        # Set array A
        $arrayA = [
            "toto"    =>  [
                "titi"    =>  "value"
            ]
        ];

        # Set array B
        $arrayB = [
            "toto"    =>  [
                "tutu"    =>  "value"
            ]
        ];

        # Value to search
        $searchKey = "toto.titi";

        # Assert 1
        $this->assertTrue(Arrays::has($arrayA, $searchKey));

        # Assert 2
        $this->assertFalse(Arrays::has($arrayB, $searchKey));

    }

    /**
     * Test Has Key
     * 
     * @return void
     */
    public function testHasKey():void {

        # Set array A
        $arrayA = [
            "toto"    =>  [
                "titi"    =>  "value"
            ]
        ];

        # Set array B
        $arrayB = [
            "toto"    =>  [
                "tutu"    =>  "value"
            ]
        ];

        # Value to search
        $searchKey = "toto.titi";

        # Assert 1
        $this->assertTrue(Arrays::hasKey($arrayA, $searchKey));

        # Assert 2
        $this->assertFalse(Arrays::hasKey($arrayB, $searchKey));

    }

    /**
     * Test Get Key
     * 
     * @return void
     */
    public function testGetKey():void {

        # Set array A
        $arrayA = [
            "toto"    =>  [
                "titi"    =>  "value"
            ]
        ];

        # Value to search
        $searchKeyA = "toto.titi";
        $searchKeyB = "toto";

        # Assert 1
        $this->assertEquals(Arrays::getKey($arrayA, $searchKeyA), $arrayA["toto"]["titi"]);

        # Assert 2
        $this->assertEquals(Arrays::getKey($arrayA, $searchKeyB), $arrayA["toto"]);

    }

    /**
     * Test Get Key
     * 
     * @return void
     */
    public function testSetKey():void {

        # Set array A
        $result = [
            "toto"    =>  [
                "titi"    =>  "value"
            ]
        ];

        # Set array
        $array = [];

        # Value to search
        $keyA = "toto.titi";
        $keyB = "toto.tata";

        # Value
        $value = "value";

        # Assert 1
        $this->assertTrue(Arrays::setKey($array, $keyA, $value));

        # Assert 2
        $this->assertEquals($array, $result);

        # Assert 3
        $this->assertFalse(Arrays::setKey($array, $keyB, $value, false));

    }

    /**
     * Test Flatten
     * 
     * @return void
     */
    public function testFlatten():void {

        # Input
        $input = [
            'type'             =>  'Project',
            'attributes'       =>  [
                'name'                =>  'test',
                'image'               =>  "",
                'sg_release_title'    =>  'test2',
            ],
            'relationships'    =>  [],
            'id'               =>  1111,
            'links'            =>  [
                'self'    =>  '/api/v1/entity/projects/1111',
            ],
        ];

        # Output
        $output = [
            "type"                           =>  "Project",
            "attributes.name"                =>  "test",
            "attributes.image"               =>  "",
            "attributes.sg_release_title"    =>  "test2",
            "id"                             =>  "1111",
            "links.self"                     =>  "/api/v1/entity/projects/1111",
        ];

        # Flatten
        $result = Arrays::flatten($input);

        # Assert 
        $this->assertEquals($output, $result);

    }

    /**
     * Test Unflatten
     * 
     * @return void
     */
    public function testUnflatten():void {

        # Input
        $input = [
            'type'                           =>  'Project',
            'attributes.name'                =>  'test',
            'attributes.image'               =>  '',
            'attributes.sg_release_title'    =>  'test2',
            'id'                             =>  1111,
            'links.self'                     =>  '/api/v1/entity/projects/1111',
        ];

        # Output
        $output = [
            'type'          =>  'Project',
            'attributes'    =>  [
                'name'                =>  'test',
                'image'               =>  "",
                'sg_release_title'    =>  'test2',
            ],
            'id'            =>  1111,
            'links'         =>  [
                'self'    =>  '/api/v1/entity/projects/1111',
            ],
        ];

        # Flatten
        $result = Arrays::unflatten($input);

        # Assert 
        $this->assertEquals($output, $result);

    }

    /**
     * Test Remove By Key
     * 
     * @return void
     */
    public function testRemoveByKey():void {

        # Set input
        $input = [
            [
                'id'      =>  1,
                'name'    =>  'Alice'
            ],
            [
                'id'      =>  2,
                'name'    =>  'Bob'
            ],
            [
                'id'      =>  3,
                'name'    =>  'Charlie'
            ],
        ];

        # Set output
        $output = [
            [
                'id'      =>  1,
                'name'    =>  'Alice'
            ],
            [
                'id'      =>  3,
                'name'    =>  'Charlie'
            ],
        ];

        # Assert one
        $this->assertEquals($output, Arrays::removeByKey($input, "id", 2));

    }

    /**
     * Test Are All Keys Numeric
     * 
     * @return void
     */
    public function testAreAllKeysNumeric():void {

        # Set input a
        $input_a = [
            [
                'id'      =>  1,
                'name'    =>  'Alice'
            ],
            [
                'id'      =>  2,
                'name'    =>  'Bob'
            ],
            [
                'id'      =>  3,
                'name'    =>  'Charlie'
            ],
        ];

        # Set input b
        $input_b = [
            0    =>  "toto",
            1    =>  "titi",
            6    =>  "tata"
        ];

        # Set input b
        $input_c = [
            10        =>  "toto",
            "toto"    =>  "titi",
            6         =>  "tata"
        ];

        # Check if true
        $this->assertTrue(Arrays::areAllKeysNumeric($input_a));
        $this->assertTrue(Arrays::areAllKeysNumeric($input_b));

        # Check false
        $this->assertFalse(Arrays::areAllKeysNumeric($input_c));

    }

    /**
     * Test add prefix to keys
     * 
     * @return void
     */
    public function testAddPrefixToKeys():void {

        # Set input
        $input = [
            "toto"     =>  "toto",
            "one"      =>  1,
            "bool"     =>  false,
            "null"     =>  null,
            "array"    =>  [],
        ];

        # Set output
        $outputA = [
            "prefix*toto"     =>  "toto",
            "prefix*one"      =>  1,
            "prefix*bool"     =>  false,
            "prefix*null"     =>  null,
            "prefix*array"    =>  [],
        ];

        # Set output
        $outputB = [
            "prefix_toto"     =>  "toto",
            "prefix_one"      =>  1,
            "prefix_bool"     =>  false,
            "prefix_null"     =>  null,
            "prefix_array"    =>  [],
        ];

        # Set prefix
        $prefix = "prefix";

        # Assert 1
        $this->assertEquals($outputA, Arrays::addPrefixToKeys($input, $prefix, "*"));

        # Assert 1
        $this->assertEquals($outputB, Arrays::addPrefixToKeys($input, $prefix));
        
        # Assert 2
        $this->assertEquals($input, Arrays::addPrefixToKeys($input));

    }

    /**
     * Test add prefix to keys With Exception
     * 
     * @return void
     */
    public function testAddPrefixToKeysWithException():void {

        # Set input
        $inputA = [
            "user*toto"    =>  "toto",
            "titi*one"     =>  1,
            "bool"         =>  false,
            "null"         =>  null,
            "array"        =>  [],
        ];

        # Set input
        $inputB = [
            "user_toto"    =>  "toto",
            "titi_one"     =>  1,
            "bool"         =>  false,
            "null"         =>  null,
            "array"        =>  [],
        ];

        # Set output
        $outputA = [
            "user*toto"       =>  "toto",
            "titi*one"        =>  1,
            "prefix*bool"     =>  false,
            "prefix*null"     =>  null,
            "prefix*array"    =>  [],
        ];

        # Set output
        $outputB = [
            "user_toto"       =>  "toto",
            "titi_one"        =>  1,
            "prefix_bool"     =>  false,
            "prefix_null"     =>  null,
            "prefix_array"    =>  [],
        ];

        # Set prefix
        $prefix = "prefix";

        # Assert 1
        $this->assertEquals($outputA, Arrays::addPrefixToKeysWithException($inputA, $prefix, [
            "user",
            "titi"
        ], false, "*"));

        # Assert 1
        $this->assertEquals($outputB, Arrays::addPrefixToKeysWithException($inputB, $prefix, [
            "user",
            "titi"
        ]));

    }

    /**
     * Test filter by key multidimensional
     * 
     * @return void
     */
    public function testFilterByKeyMD():void {

        # Set input
        $input = [
            [
                "user"    =>  [
                    "id"      =>  1,
                    "name"    =>  "Alice"
                ]
            ],
            [
                "user"    =>  [
                    "id"      =>  2,
                    "name"    =>  "Bob"
                ]
            ],
            [
                "user"    =>  [
                    "id"      =>  3,
                    "name"    =>  "Charlie"
                ]
            ],
        ];

        # Set ouput
        $output = [
            1    =>  [
                "user"    =>  [
                    "id"      =>  2,
                    "name"    =>  "Bob"
                ]
            ],
        ];
        
        # Filter where "user.id" is 2
        $result = Arrays::filterByKeyMD($input, "user.id", 2);

        # Check
        $this->assertEquals($output, $result);

    }

    /**
     * Test Utf 8 Decode Recursive
     * 
     * @return void
     */
    public function testUtf8DecodeRecursive():void {

        # Set data
        $data = [
            "nom"      =>  "JosÃ©",
            "infos"    =>  [
                "ville"    =>  "ParÃ­s",
                "tags"     =>  [
                    "clichÃ©",
                    "cafÃ©"
                ]
            ]
        ];

        # Decode
        $decoded = Arrays::utf8DecodeRecursive($data);

        # Set result
        $result = [
            "nom"      =>  "José",
            "infos"    =>  [
                "ville"    =>  "París",
                "tags"     =>  [
                    "cliché",
                    "café",
                ]
            ]
        ];

        # Check result
        $this->assertEquals($result, $decoded);

    }

    /**
     * Test Nested Request Transformations
     *
     * @return void
     */
    public function testNestedRequestTransformations():void {

        # Prepare mixed request data
        $data = [
            "old_group"    =>  [
                "key"        =>  "old label",
                "values"     =>  [
                    "0",
                    "-17",
                    "12.5",
                    "text"
                ],
                "enabled"    =>  false
            ]
        ];

        # Update keys and values in a copy
        $renamed = Arrays::replace("old", "new", $data, true);

        # Keep the original value untouched
        $this->assertSame("old label", $data["old_group"]["key"]);

        # Rename nested content
        $this->assertSame("new label", $renamed["new_group"]["key"]);

        # Preserve non-string values
        $this->assertFalse($renamed["new_group"]["enabled"]);

        # Replace text in place without changing keys
        Arrays::stringReplaceRecursively("old", "updated", $data);

        # Update the intended value
        $this->assertSame("updated label", $data["old_group"]["key"]);

        # Normalize only integer values
        $this->assertSame([
            0,
            -17,
            "12.5",
            "text"
        ], Arrays::convertStringsToIntegers($data)["old_group"]["values"]);

        # Remove fields across the original and updated groups
        $rows = $data + $renamed;

        # Omit an individual field
        Arrays::removeColumn($rows, "enabled");

        # Omit a list of fields
        Arrays::removeColumn($rows, [
            "values",
            "absent"
        ]);

        # Retain only the requested labels
        $this->assertSame([
            "old_group"    =>  [
                "key"    =>  "updated label"
            ],
            "new_group"    =>  [
                "key"    =>  "new label"
            ]
        ], $rows);

    }

    /**
     * Test Missing Paths
     *
     * Avoid mutating arrays when no path is specified.
     *
     * @return void
     */
    public function testMissingPaths():void {

        # Prepare an empty document
        $data = Arrays::mergeMultidimensionalArrays();

        # Attempt to fill an empty key
        Arrays::fill($data, "", 42);

        # Check empty path detection
        $this->assertFalse(Arrays::has($data));

        # Reject an empty key
        $this->assertFalse(Arrays::setKey($data, "", 42));

        # Check empty replacement
        $this->assertSame([], Arrays::stringReplaceRecursively("", "", $data));

        # Check root retrieval
        $this->assertSame([], Arrays::getKey($data));

        # Check an absent key
        $this->assertFalse(Arrays::hasKey($data));

        # Set a scalar leaf
        $data["leaf"] = 42;

        # Read through the leaf
        $this->assertNull(Arrays::getKey($data, "leaf.name"));

        # Match a missing nested value
        $this->assertSame([], Arrays::filterByKeyMD([
            $data
        ], "missing.name", "unused"));

    }

    /**
     * Test Object Removal
     *
     * Keep entries with missing or distinct property values.
     *
     * @return void
     */
    public function testObjectRemoval():void {

        # Build a mixed collection
        $items = [
            (object) [
                "key"    =>  1
            ],
            (object) [
                "key"    =>  "1"
            ],
            []
        ];

        # Check strict removal and reindexing
        $this->assertSame(array_slice($items, 1), Arrays::removeByKey($items, "key", 1));

    }

    /**
     * Test Scalar Replacements
     *
     * Preserve non-string values and retain colliding values when appending.
     *
     * @return void
     */
    public function testScalarReplacements():void {

        # Check string replacement
        $this->assertSame("beta", Arrays::replace("alpha", "beta", "alpha"));

        # Check numeric identity
        $this->assertSame(1, Arrays::replace("1", "2", 1));

        # Merge matching keys
        $merged = Arrays::mergeMultidimensionalArraysBis(
            true,
            [
                "key"    =>  "a"
            ],
            [
                "key"    =>  "b"
            ]
        );

        # Verify both values survive
        $this->assertSame([
            "KEY"    =>  "a",
            0        =>  "b"
        ], Arrays::changeKeyCaseRecursively($merged, -1));

    }

}
