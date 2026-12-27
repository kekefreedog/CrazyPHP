<?php declare(strict_types=1);
/**
 * Interactive CLI Form Tests
 *
 * Check selection menus and concealed input without requiring a terminal.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Cli;

/**
 * Dependencies
 */
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Cli\Form;

/**
 * Prompt Test
 *
 * Verify the CLI chooses a suitable prompt and stores its result under the field name.
 */
final class PromptTest extends TestCase {

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Interactive Choices
     *
     * Preserve single, multiple and password answers across different prompts.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testInteractiveChoices():void {

        # Select the interactive menu implementation in this child only
        putenv("WINDIR");

        # Remove unrelated browser information
        putenv("HTTP_USER_AGENT");

        # Record terminal interaction
        class_alias(PromptRecorder::class, "League\\CLImate\\CLImate");

        # Offer two named choices
        $choices = [
            "web"    =>  "Website",
            "api"    =>  "API"
        ];

        # Build a small installation form
        $form = new Form([
            [
                "name"           =>  "mode",
                "description"    =>  "Select mode",
                "select"         =>  $choices
            ],
            [
                "name"           =>  "features",
                "description"    =>  "Select features",
                "select"         =>  $choices,
                "multiple"       =>  true
            ],
            [
                "name"           =>  "secret",
                "description"    =>  "Enter a secret",
                "type"           =>  "PASSWORD"
            ]
        ]);

        # Read the typed answers
        $answers = $form->getResult(true);

        # Keep the radio answer scalar
        self::assertSame("api", $answers["mode"]["value"]);

        # Keep all selected features in order
        self::assertSame(array_keys($choices), $answers["features"]["value"]);

        # Confirm use of the concealed prompt
        self::assertSame("concealed", $answers["secret"]["value"]);

    }

    /**
     * Test Text Menu Defaults
     *
     * Windows menus convert displayed letters into option keys.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTextMenuDefaults():void {

        # Select text-based menus for this child only
        putenv("WINDIR=C:\\Windows");

        # Select the Windows environment
        putenv("OS=Windows_NT");

        # Accept the proposed answers without terminal input
        class_alias(PromptRecorder::class, "League\\CLImate\\CLImate");

        # Provide a named default as the second choice
        $choices = [
            "red"     =>  "Red",
            "blue"    =>  "Blue"
        ];

        # Prepare optional menus with and without a computed default
        $form = new Form([
            [
                "name"           =>  "secondary",
                "description"    =>  "Secondary",
                "required"       =>  false,
                "select"         =>  $choices
            ],
            [
                "name"           =>  "palette",
                "description"    =>  "Palette",
                "required"       =>  false,
                "select"         =>  $choices,
                "multiple"       =>  true,
                "default"        =>  static fn():string => "blue"
            ],
            [
                "name"           =>  "extended",
                "description"    =>  "Extended",
                "select"         =>  array_combine(range(1, 27), range(1, 27)),
                "default"        =>  27
            ]
        ]);

        # Read the submitted values
        $answers = $form->getResult(true);

        # Leave the optional choice empty
        self::assertSame("", $answers["secondary"]["value"]);

        # Resolve the selected letter back to the original option key
        self::assertSame([
            "blue"
        ], $answers["palette"]["value"]);

        # Verify the first letter pair after z
        self::assertSame("aa", PromptRecorder::$lastDefault);

        # Map the letter pair back to its option key
        self::assertSame(27, $answers["extended"]["value"]);

    }

}

/**
 * Prompt Recorder
 *
 * Stand in for the dynamic CLImate terminal methods in isolated test processes.
 */
final class PromptRecorder {

    /** @var string $lastDefault Last default offered by a text menu */
    public static string $lastDefault = "";

    /** Private Parameters
     ******************************************************
     */

    /** @var array|string $_answer Reply to the current prompt */
    private array|string $_answer = "";

    /** Public Methods
     ******************************************************
     */

    /**
     * Dispatch Prompt
     *
     * @param string $name Terminal command
     * @param array $arguments Prompt and choices
     * @return self Configured prompt
     */
    public function __call(string $name, array $arguments):self {

        # Preserve the fluent prompt interface
        $result = $this;

        # Select replies according to the requested prompt type
        $this->_answer = match($name){
            "radio"         =>  array_key_last($arguments[1]),
            "checkboxes"    =>  array_keys($arguments[1]),
            "password"      =>  "concealed",
            "defaultTo"     =>  self::$lastDefault = $arguments[0],
            "br", "input"   =>  "",
            "accept"        =>  $this->_answer
        };

        # Return result
        return $result;

    }

    /**
     * Answer Prompt
     *
     * @return array|string Selected value or list of keys
     */
    public function prompt():array|string {

        # Read the configured answer
        $result = $this->_answer;

        # Return result
        return $result;

    }

}
