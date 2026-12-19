<?php declare(strict_types=1);
/**
 * Page Controller
 *
 * Record successful requests from the generated application kernel.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Core;

/**
 * Dependances
 */
use CrazyPHP\Model\Context;

/**
 * Page Controller
 *
 * Record successful requests from the generated application kernel.
 */
final class Page {

    /**
     * Mark the route as dispatched.
     *
     * @return void
     */
    public static function get():void {

        # Record the callback in the request context
        Context::set("dispatched", "marker");

    }

}
