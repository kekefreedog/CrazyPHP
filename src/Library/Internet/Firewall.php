<?php declare(strict_types=1);
/**
 * Model
 *
 * Classes utilities for Internet
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace CrazyPHP\Library\Internet;

/**
 * Dependances
 */
use Psr\Http\Message\ServerRequestInterface;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\Config;

/**
 * Firewall
 *
 * Class to manage IP firewall (whitelist / blacklist)
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class Firewall {

    /** Public static methods | Middleware
     ******************************************************
     */

    /**
     * Firewall
     * 
     * Check client IP against whitelist / blacklist
     * 
     * @param ServerRequestInterface $request PSR-7 request
     * @return void
     */
    public static function check(ServerRequestInterface $request):void {

        # Only the address supplied by the server can authorize a request
        $ip = $request->getServerParams()["REMOTE_ADDR"] ?? null;

        # Check firewall
        if(!is_string($ip) || self::isBlocked($ip))

            # Deny access
            self::deny();

    }

    /** Public static methods
     ******************************************************
     */

    /**
     * Whitelist
     * 
     * Define allowed IPs / CIDR ranges
     * 
     * @return array
     */
    public static function whitelist():array {

        # Set result
        $result = Config::getValue("Firewall.host.allowed");

        # Return result
        return $result;

    }

    /**
     * Blacklist
     * 
     * Define denied IPs / CIDR ranges
     * 
     * @return array
     */
    public static function blacklist():array {

        # Set result
        $result = Config::getValue("Firewall.host.excluded");

        # Return result
        return $result;

    }

    /**
     * Is Blocked
     * 
     * Check if IP should be blocked
     * 
     * @param string $ip Client IP
     * @return bool
     */
    public static function isBlocked(string $ip):bool {

        # Deny invalid client addresses before applying any wildcard
        if(!filter_var($ip, FILTER_VALIDATE_IP))
            return true;

        # Exclusions take precedence over every allowed host
        if(self::_match($ip, self::blacklist()))
            return true;

        # An empty list leaves the host selection unrestricted
        $allowed = self::whitelist();

        return $allowed !== [] && !self::_match($ip, $allowed);

    }

    /**
     * Get Client IP
     *
     * Read request metadata. Header-only requests are supported for display,
     * but check() requires a server-supplied address.
     *
     * @param ServerRequestInterface $request
     * @return string|null
     */
    public static function getClientIp(ServerRequestInterface $request):?string {

        $server = $request->getServerParams();
        $ip = $server["REMOTE_ADDR"] ?? $server["HTTP_CLIENT_IP"] ?? $server["HTTP_X_FORWARDED_FOR"] ?? null;

        return is_string($ip) ? filter_var($ip, FILTER_VALIDATE_IP, FILTER_NULL_ON_FAILURE) : null;

    }

    /**
     * Deny
     * 
     * Deny access
     * 
     * @return void
     */
    public static function deny():void {

        # New error
        throw new CrazyException("Request forbidden", 403, [
            "custom_code"    =>  "firewall-010"
        ]);

    }

    /** Private static methods
     ******************************************************
     */

    /**
     * Match
     * 
     * Match wildcards, individual IP addresses and IPv4 CIDR ranges
     * 
     * @param string $ip Client IP
     * @param array $rules Rules list
     * @return bool
     */
    private static function _match(string $ip, array $rules):bool {

        # Compare packed addresses so equivalent IPv6 spellings match
        $address = inet_pton($ip);
        $ipLong = ip2long($ip);

        foreach($rules as $rule){

            if(!is_string($rule))
                continue;

            if($rule === "*")
                return true;

            if(!str_contains($rule, "/")){

                if($address !== false && inet_pton($rule) === $address)
                    return true;

                continue;

            }

            # Validate the IPv4 network and prefix before computing the mask
            [$subnet, $prefix] = explode("/", $rule, 2);
            $network = ip2long($subnet);

            if($ipLong === false || $network === false || !ctype_digit($prefix) || (int)$prefix > 32)
                continue;

            $mask = -1 << (32 - (int)$prefix);

            if(($ipLong & $mask) === ($network & $mask))
                return true;

        }

        return false;

    }

}
