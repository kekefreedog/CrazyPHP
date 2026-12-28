<?php declare(strict_types=1);
/**
 * Form Query Tests
 *
 * Verify the optional correction of double-encoded form filters.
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
use CrazyPHP\Library\Form\Query;
use PHPUnit\Framework\TestCase;

/**
 * Query Tests
 *
 * Exercise parsed GET parameters and the next request after a correction.
 */
class QueryTest extends TestCase {

    /** Public Methods | Tests
     ******************************************************
     */

    /**
     * Test Shared Filter Round Trip
     *
     * @return void
     */
    public function testSharedFilterRoundTrip():void {

        # Accept the two forms displayed on the page
        $groups = [
            "report",
            "toolbar"
        ];

        # Include indexed operands, literal delimiters and an already escaped value
        $expected = [
            "filters"    =>  [
                "report"     =>  [
                    "item.id"    =>  [
                        "=",
                        "Item:42",
                        "Item:73"
                    ]
                ],
                "toolbar"    =>  [
                    "search-text"    =>  "A & B+=1#%2F"
                ]
            ],
            "page"       =>  "2"
        ];

        # Build the canonical URL that the browser should receive
        $query = http_build_query($expected, "", "&", PHP_QUERY_RFC3986);

        # Protect the literal dot from PHP's conversion of top-level names to underscores
        $link = str_replace("item.id", "item%2Eid", $query);

        # Parse a share link whose percent signs were escaped a second time
        parse_str(str_replace("%", "%25", $link), $parameters);

        # Leave ordinary filter readers unchanged until the caller opts in
        $this->assertNull(Query::getForFiltersFromArray($parameters)[0]);

        # Restore the original query without splitting a value into new fields
        $this->assertSame($query, Query::canonicalFilterQuery($parameters, $groups));

        # Keep the second request stable
        $this->assertNull(Query::canonicalFilterQuery($expected, $groups));

    }

    /**
     * Test Mixed Filter Encodings
     *
     * @return void
     */
    public function testMixedFilterEncodings():void {

        # A regular field takes precedence over an extra encoded copy
        $parameters = [
            "filters"                          =>  [
                "report"    =>  [
                    "name"    =>  "Current + value"
                ]
            ],
            "filters%5Breport%5D%5Bname%5D"    =>  "Stale",
            "filters%5Breport%5D%5Bcity%5D"    =>  "New+York",
            "filters%5Bother%5D%5Bname%5D"     =>  "Keep%26this",
            "next"                             =>  "%2F"
        ];

        # Correct only the selected form
        $query = Query::canonicalFilterQuery($parameters, [
            "report"
        ]);

        # Require a correction for the encoded city
        $this->assertNotNull($query);

        # Emit a single value even for clients that would otherwise read the first occurrence
        $this->assertStringNotContainsString("Stale", $query);

        # Read the corrected query as a browser request
        parse_str($query, $restored);

        # Keep the regular value and restore the missing field
        $this->assertSame("Current + value", $restored["filters"]["report"]["name"]);

        # Decode an escaped form space once
        $this->assertSame("New York", $restored["filters"]["report"]["city"]);

        # Leave the other form untouched
        $this->assertSame("Keep%26this", $restored["filters%5Bother%5D%5Bname%5D"]);

        # Leave unrelated values untouched
        $this->assertSame("%2F", $restored["next"]);

    }

    /**
     * Test Indexed Operand After Scalar
     *
     * @return void
     */
    public function testIndexedOperandAfterScalar():void {

        # Match the order of controls in a mixed link
        $parameters = [
            "filters%5Breport%5D%5Bitem%5D"           =>  "old",
            "filters%5Breport%5D%5Bitem%5D%5B2%5D"    =>  "0"
        ];

        # Keep the explicit index even when no earlier operand is present
        $this->assertSame(
            "filters%5Breport%5D%5Bitem%5D%5B2%5D=0",
            Query::canonicalFilterQuery($parameters, [
                "report"
            ])
        );

    }

    /**
     * Test Unsupported Filter Names And Values
     *
     * @return void
     */
    public function testUnsupportedFilterNamesAndValues():void {

        # Accept only known controls and optional numeric operand indexes
        $groups = [
            "report"
        ];

        # Keep empty views unchanged
        $this->assertNull(Query::canonicalFilterQuery([], $groups));

        # Require an explicit group before decoding
        $this->assertNull(Query::canonicalFilterQuery([
            "filters%5Breport%5D%5Bname%5D"    =>  "a"
        ], []));

        # Ignore malformed keys, unrelated forms, nested values and further encoding
        $this->assertNull(Query::canonicalFilterQuery([
            "filters%5Breport%5D%5Bid%5D%5Bkey%5D"    =>  "x",
            "filters%5Breport%5D%5Bid%5Dextra"        =>  "x",
            "filters%5Breport%5D%5Bname%5D"           =>  [
                "x"
            ],
            "filters%255Breport%255D%255Bid%255D"     =>  "x",
            "filters%5Bother%5D%5Bid%5D"              =>  "x",
            "options%5Breport%5D%5Bid%5D"             =>  "x"
        ], $groups));

    }

}
