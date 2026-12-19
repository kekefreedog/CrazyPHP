<?php declare(strict_types=1);
/**
 * HTTP Security Fixture
 *
 * Exercise the framework emitters with fixed local responses.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Security;

/**
 * Dependances
 */
use CrazyPHP\Library\Exception\ExceptionResponse;
use CrazyPHP\Core\Response;
use CrazyPHP\Model\Context;
use CrazyPHP\Model\Env;
use RuntimeException;

# Restrict the fixture to the local PHP development server
if(PHP_SAPI !== "cli-server" || ($_SERVER["REMOTE_ADDR"] ?? "") !== "127.0.0.1"){

    # Refuse other entry points
    http_response_code(404);

    # Stop before loading the framework
    exit;

}

# Only instrument requests launched by the coverage test
if(getenv("CRAZY_CLI_REPORT")){

    # Collect the loopback request in the same format as CLI commands
    require dirname(__DIR__, 2)."/Library/Cli/collect.php";

}

# Load the application
require dirname(__DIR__, 3)."/vendor/autoload.php";

# Resolve response metadata against the isolated fixture
Env::set([
    "app_root"           =>  __DIR__,
    "crazyphp_root"      =>  dirname(__DIR__, 3),
    "config_location"    =>  __DIR__."/config"
]);

# Supply an empty route without application callbacks
$GLOBALS[Context::PREFIX] = [
    "ROUTES"    =>  [
        "CURRENT"    =>  []
    ]
];

# Dispatch only the fixed test cases
$path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);

# Exercise the normal cookie emitter
if($path === "/cookie"){

    # Request a host-only cookie using the framework's default HttpOnly setting
    (new Response())
        ->setContentType("text/plain")
        ->addCookie("__Host-session", "fixture", [
            "secure"      =>  true,
            "samesite"    =>  "Strict"
        ])
        ->setContent("ok")
        ->send()
    ;

}else if($path === "/error" || $path === "/forbidden"){

    # Send a controlled error through the real exception renderer
    new ExceptionResponse(new RuntimeException("PRIVATE_FIXTURE_DIAGNOSTIC", $path === "/forbidden" ? 403 : 0));

}else{

    # Never serve files from the checkout
    http_response_code(404);

}
