/**
 * Strings Test
 *
 * Tests for Front TS Strings utility methods
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */

/**
 * Dependances
 */
import Strings from "../../../../src/Front/Library/Utility/Strings";
import { describe, it, before, after } from "node:test";
import assert from "node:assert/strict";
import { JSDOM } from "jsdom";

/**
 * Strings
 *
 * Verify strings behavior.
 */
describe("Front/Library/Utility/Strings", () => {

    // Require a build hash directly before the script extension
    it("distinguishes hashed bundles from ordinary scripts", () => {

        // Read a published hash
        assert.equal(Strings.extractHash("/dist/app.00abc1.js"), "00abc1");

        // Ignore an unhashed bundle
        assert.equal(Strings.extractHash("/dist/app.js"), null);

    });

    /** removeDuplicateLines
     ******************************************************
     */
    describe("removeDuplicateLines", () => {

        it("removes duplicated lines while keeping order", () => {

            // Set input
            const input = "foo\nbar\nfoo\nbaz";

            // Check result
            assert.equal(Strings.removeDuplicateLines(input), "foo\nbar\nbaz");

        });

        it("returns the string unchanged when there is no duplicate", () => {

            // Check result
            assert.equal(Strings.removeDuplicateLines("foo\nbar"), "foo\nbar");

        });

    });

    /** ucfirst
     ******************************************************
     */
    describe("ucfirst", () => {

        it("capitalizes the first character", () => {

            // Check result
            assert.equal(Strings.ucfirst("hello world"), "Hello world");

        });

        it("returns falsy input untouched", () => {

            // Check result
            assert.equal(Strings.ucfirst(""), "");

        });

    });

    /** ucwords
     ******************************************************
     */
    describe("ucwords", () => {

        // Preserve empty labels
        it("preserves empty input", () => {

            // Avoid adding placeholder text
            assert.equal(Strings.ucwords(""), "");

        });

        it("capitalizes the first character of each word", () => {

            // Check result
            assert.equal(Strings.ucwords("hello tout le monde"), "Hello Tout Le Monde");

        });

    });

    /** snakeToCamel
     ******************************************************
     */
    describe("snakeToCamel", () => {

        // NOTE: the docstring on Strings.snakeToCamel documents
        // "hello_tout_le_monde" -> "helloToutLeMonde", but the current
        // implementation runs ucwords() (which splits on spaces) *after*
        // spaces have already been turned into underscores, so words never
        // get capitalized. These assertions intentionally pin the current
        // (buggy) behavior rather than the documented one - see conversation
        // with the maintainer. Update them if/when Strings.snakeToCamel is fixed.
        it("only capitalizes the very first character (current behavior, see note above)", () => {

            // Check result
            assert.equal(Strings.snakeToCamel("hello_tout_le_monde"), "hellotoutlemonde");

        });

        it("capitalizes the first character when capitalizeFirstCharacter is true (current behavior, see note above)", () => {

            // Check result
            assert.equal(Strings.snakeToCamel("hello_tout_le_monde", true), "Hellotoutlemonde");

        });

    });

    /** kebabToCamel
     ******************************************************
     */
    describe("kebabToCamel", () => {

        it("converts kebab-case to camelCase by default", () => {

            // Check result
            assert.equal(Strings.kebabToCamel("my-input-name"), "myInputName");

        });

        it("converts kebab-case to PascalCase when capitalizeFirst is true", () => {

            // Check result
            assert.equal(Strings.kebabToCamel("my-input-name", true), "MyInputName");

        });

        it("returns falsy input untouched", () => {

            // Check result
            assert.equal(Strings.kebabToCamel(""), "");

        });

    });

    /** isJson
     ******************************************************
     */
    describe("isJson", () => {

        it("returns true for a valid json string", () => {

            // Check result
            assert.equal(Strings.isJson('{"foo":"bar"}'), true);

        });

        // Reject nonempty malformed configuration
        it("rejects malformed or incomplete JSON", () => {

            // Reject invalid property names
            assert.equal(Strings.isJson("{foo:bar}"), false);

            // Reject incomplete arrays
            assert.equal(Strings.isJson("["), false);

            // Reject an absent configuration
            assert.equal(Strings.isJson(""), false);

            // Accept valid falsy JSON
            assert.equal(Strings.isJson("false"), true);

        });

    });

    /** decodeHTML
     ******************************************************
     *
     * `decodeHTML` uses the browser `DOMParser` global, which node:test does
     * not provide. We install a JSDOM window for the duration of this
     * describe block, and tear it down right after.
     */
    describe("decodeHTML", () => {

        // Set original DOMParser (undefined outside a browser/jsdom)
        let originalDOMParser:typeof DOMParser | undefined;

        before(() => {

            // Set dom
            const dom = new JSDOM();

            // Save original
            originalDOMParser = (globalThis as any).DOMParser;

            // Install jsdom's DOMParser
            (globalThis as any).DOMParser = dom.window.DOMParser;

        });

        after(() => {

            // Restore original
            (globalThis as any).DOMParser = originalDOMParser;

        });

        it("decodes html entities", () => {

            // Check result
            assert.equal(Strings.decodeHTML("Tom &amp; Jerry"), "Tom & Jerry");

        });

    });

    /** getDataAttributeName
     ******************************************************
     */
    describe("getDataAttributeName", () => {

        it("converts a data attribute name to camelCase", () => {

            // Check result
            assert.equal(Strings.getDataAttributeName("data-my-value"), "myValue");

        });

        it("returns an empty string when input isn't a data attribute", () => {

            // Check result
            assert.equal(Strings.getDataAttributeName("my-value"), "");

        });

    });

    /** isNumeric
     ******************************************************
     */
    describe("isNumeric", () => {

        const cases:[unknown, boolean][] = [
            [42, true],
            ["42", true],
            ["42.5", true],
            ["", false],
            ["   ", false],
            [null, false],
            ["foo", false],
            [NaN, false],
        ];

        for(const [value, expected] of cases){

            it(`isNumeric(${JSON.stringify(value)}) -> ${expected}`, () => {

                // Check result
                assert.equal(Strings.isNumeric(value), expected);

            });

        }

    });

    /** truncate
     ******************************************************
     */
    describe("truncate", () => {

        it("truncates at the end by default", () => {

            // Check result
            assert.equal(Strings.truncate("alignement", 5), "align...");

        });

        it("truncates in the middle when middle is true", () => {

            // Check result
            assert.equal(Strings.truncate("alignement", 6, "...", true), "ali...ent");

        });

        it("leaves short strings untouched", () => {

            // Check result
            assert.equal(Strings.truncate("abc", 8), "abc");

        });

    });

    /** increment
     ******************************************************
     */
    describe("increment", () => {

        const cases:[string, string][] = [
            ["A", "B"],
            ["Z", "AA"],
            ["AZ", "BA"],
            ["ABA", "ABB"],
        ];

        for(const [value, expected] of cases){

            it(`increment(${value}) -> ${expected}`, () => {

                // Check result
                assert.equal(Strings.increment(value), expected);

            });

        }

    });

});

// Normalizes field names, labels and suffixes without losing separators
it("normalizes field names, labels and suffixes without losing separators", async() => {

    // Collapse repeated underscores
    assert.equal(Strings.snakeToCamel2("FIRST__task title"), "fIRSTTaskTitle");

    // Use PascalCase when requested
    assert.equal(Strings.snakeToCamel2("first_task", true), "FirstTask");

    // Handle an empty field name
    assert.equal(Strings.snakeToCamel2(), "");

    // Normalize accents and punctuation
    assert.equal(Strings.clean("Été – (Ça) va"), "ete_ca_va");

    // Trim repeated literal metacharacters
    assert.equal(Strings.trim(".*.*value.*", ".*"), "value");

    // Trim ordinary whitespace
    assert.equal(Strings.trim("  text "), "text");

    // Wrap long hyphenated words without collapsing spaces
    assert.equal(Strings.breakLongHyphenWords("a-b  first-last", 4), "a-b  first-\nlast");

    // Advance a letter
    assert.equal(Strings.incrementCharacter("d"), "e");

    // Keep an empty input empty
    assert.equal(Strings.incrementCharacter(""), "");

    // Carry across repeated letters like spreadsheet column names
    assert.equal(Strings.incrementCharacterMd("ZZ"), "AAA");

});
