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

        # Get client IP
        $ip = self::getClientIp($request);

        # Check firewall
        if($ip === null || self::isBlocked($ip))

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

        # Set result
        $result = false;

        # Get black list
        $blocklist = self::blacklist();

        # Blacklist always wins
        if(!empty($blocklist) && self::_match($ip, $blocklist))

            # Set result
            $result = true;

        else{

            # Get white list
            $whitelist = self::whitelist();
                
            # Require a match when the application restricts allowed hosts
            $result = !empty($whitelist) && !self::_match($ip, $whitelist);

        }

        # Return result
        return $result;

    }

    /**
     * Get Client IP
     * 
     * Retrieve client IP from request
     * 
     * @param ServerRequestInterface $request
     * @return string|null
     */
    public static function getClientIp(ServerRequestInterface $request):?string {

        # Set ip
        $ip = null;

        # Get client ip
        if(!empty($request->getServerParams()['HTTP_CLIENT_IP']))

            # Set ip
            $ip = $request->getServerParams()['HTTP_CLIENT_IP'];

        else
        # Try alt 2    
        if(!empty($request->getServerParams()['HTTP_X_FORWARDED_FOR']))

            # Set ip
            $ip = $request->getServerParams()['HTTP_X_FORWARDED_FOR'];

        # Else
        else

            # Set ip
            $ip = $request->getServerParams()['REMOTE_ADDR'];

        # Return filtered ip
        return filter_var($ip, FILTER_VALIDATE_IP);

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

        # Set result
        $result = false;

        # Convert IP to long
        $ipLong = ip2long($ip);

        # Preserve wildcard and exact address rules on IPv6 hosts
        if($ipLong === false){

            # Only compare valid IPv6 addresses
            if(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)){

                # Normalize compressed and expanded representations
                $address = inet_pton($ip);

                # Apply the same rules to allowed and excluded hosts
                foreach($rules as $rule){

                    # Accept a wildcard or a matching individual address
                    if($rule === "*" || (filter_var($rule, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && inet_pton($rule) === $address)){

                        # Record the matching rule
                        $result = true;

                        # Stop after the first match
                        break;

                    }

                }

            }

        }

        # Loop rules
        else foreach($rules as $rule){

            # Check if "*"
            if($rule === "*"){

                # Set result
                $result = true;

                # Break
                break;

            }else
            # Exact match
            if(strpos($rule, '/') === false){

                # Check match
                if($ip === $rule){

                    # Set result
                    $result = true;

                    # Break
                    break;

                }else

                    # Continue
                    continue;

            }else{

                # CIDR match
                [$subnet, $maskBits] = explode('/', $rule, 2);

                # Get long
                $subnetLong = ip2long($subnet);

                # Get mask
                $mask = -1 << (32 - (int)$maskBits);

                # Check results
                if(($ipLong & $mask) === ($subnetLong & $mask)){

                    # Set result
                    $result = true;

                    # Break
                    break;

                }else

                    # Continue
                    continue;

            }

        }

        # Return result
        return $result;

    }

}
