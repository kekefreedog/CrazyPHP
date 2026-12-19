<?php declare(strict_types=1);
/**
 * State Preview
 *
 * Render the arguments received by a nested page.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace App\Controller\App;

/**
 * Dependances
 */
use CrazyPHP\Library\State\Page;
use CrazyPHP\Model\Env;

/**
 * State Preview
 *
 * Render the arguments received by a nested page.
 */
final class StatePreview {

    /**
     * Render the current request arguments.
     *
     * @param array $options Controller options
     * @return void
     */
    public static function get(array $options):void {

        # Capture the page state through the normal rendering path
        (new Page())->pushResultsWithKey("arguments", Env::get("parameters_url_override"))->render();

    }

}
