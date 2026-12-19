<?php declare(strict_types=1);
/**
 * Input Reader
 *
 * @package    kzarshenas/crazyphp
 */
namespace CrazyPHP\Library\Cli;

/**
 * Dependencies
 */
use CrazyPHP\Exception\CrazyException;
use League\CLImate\Util\Reader\Stdin;

/**
 * Input Reader
 *
 * Share PHP's buffered standard input between form fields and confirmations.
 */
class InputReader extends Stdin {

    /**
     * Constructor
     *
     * @param bool $_confirmation Whether to suggest --yes when input closes
     */
    public function __construct(private bool $_confirmation = false){

        # Preserve CLImate's standard stream for other reader methods
        parent::__construct();

    }

    /** Public Methods
     ******************************************************
     */

    /**
     * Line
     *
     * @return string
     * @throws CrazyException When standard input closes before an answer is read
     */
    public function line():string {

        # Keep any buffered lines available for subsequent prompts
        $answer = fgets(STDIN);

        # An empty line accepts a default, while EOF must stop the command
        if($answer === false)

            # Only confirmations can be skipped with --yes
            throw new CrazyException(
                $this->_confirmation
                    ? "Confirmation requires an answer; input was closed. Use --yes (or -y) to skip yes/no prompts."
                    : "Form requires an answer; input was closed.",
                400
            );

        # Leave validation and defaults to CLImate
        $result = trim($answer);

        # Return result
        return $result;

    }

}
