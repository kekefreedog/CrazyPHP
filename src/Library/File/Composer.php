<?php declare(strict_types=1);
/**
 * File
 *
 * Classe for manipulate specific files
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace CrazyPHP\Library\File;

/**
 * Dependances
 */
use CrazyPHP\Library\File\Config as FileConfig;
use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\Form\Process;
use CrazyPHP\Library\Cache\Cache;
use CrazyPHP\Library\Cli\Command;
use CrazyPHP\Library\File\Json;
use CrazyPHP\Model\App\Create;
use CrazyPHP\Model\Config;

/**
 * Composer
 *
 * Methods for interacting with Composer files
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class Composer {

    /** Constants
     ******************************************************
     */

    # Path of composer
    public const PATH = [
        "composer.json"    =>  "@app_root/composer.json",
        "composer.lock"    =>  "@app_root/composer.lock",
    ];

    # Default properties of composer
    public const DEFAULT_PROPERTIES = [
        # Name
        "name"                      =>  Create::REQUIRED_VALUES[0],
        # Description
        "description"               =>  Create::REQUIRED_VALUES[1],
        # Version
        "version"                   =>  [
            "name"           =>  "Version",
            "description"    =>  "Version of your crazy project",
            "type"           =>  "VARCHAR",
        ],
        # Type
        "type"                      =>  Create::REQUIRED_VALUES[4],
        # Keywords
        "keywords"                  =>  [
            "name"           =>  "Keywords",
            "description"    =>  "Keywords about your app",
            "type"           =>  "ARRAY",
        ],
        # Homepage
        "homepage"                  =>  Create::REQUIRED_VALUES[5],
        # Readme
        "readme"                    =>  [
            "name"           =>  "Read Me",
            "description"    =>  "Path of the read me",
            "type"           =>  "VARCHAR",
        ],
        # Time
        "time"                      =>  [
            "name"           =>  "Read Me",
            "description"    =>  "Path of the read me",
            "type"           =>  "DATETIME",
        ],
        # Licence
        "license"                   =>  [
            "name"           =>  "Licence",
            "description"    =>  "Licence of your app",
            "type"           =>  "VARCHAR",
        ],
        # Author name
        "authors__name"             =>  Create::REQUIRED_VALUES[2],
        # Author name
        "authors__email"            =>  Create::REQUIRED_VALUES[3],
        # Authors
        "authors"                   =>  [
            "name"           =>  "authors",
            "description"    =>  "Authors of your app",
            "type"           =>  "ARRAY",
        ],
        # Support
        "support"                   =>  [
            "name"           =>  "Support",
            "description"    =>  "Support information of your app",
            "type"           =>  "ARRAY",
        ],
        # Funding
        "funding"                   =>  [
            "name"           =>  "Funding",
            "description"    =>  "Funding information of your app",
            "type"           =>  "ARRAY",
        ],
        # Autoload
        "autoload_psr-4_App\\_0"    =>  [
            "name"           =>  "autoload_psr-4_App\\_0",
            "description"    =>  "Autoload following PSR-4 rules.",
            "type"           =>  "VARCHAR",
            "default"        =>  "app\/",
            "required"       =>  true
        ]
    ];

    # Default value
    const DEFAULT_VALUE = [
        "require"    =>  [
            "kzarshenas/crazyphp"    =>  "@dev"
        ]
    ];

    /** @var array COMMAND_SUPPORTED supported command */
    public const COMMAND_SUPPORTED = [
        "install"    =>  [
            "command"    =>  "i"
        ],
        "update"     =>  [
            "command"    =>  "u"
        ],
        "require"    =>  [
            "command"    =>  "r"
        ],
        "remove"     =>  [
            "command"    =>  "remove"
        ],
        "search"     =>  [
            "command"    =>  "search"
        ],
    ];

    /** Public Static Methods
     ******************************************************
     */

    /**
     * Read value in composer.json
     *
     * @param string $path Parameter to read
     * @return array
     */
    public static function create(string $path):array{

        # Declare result
        $result = [];

        # Get reel path
        $path = self::_readPath($path);

        # Check if file already exists
        if(!file_exists($path))

            # Get collection of file
            $result = Json::create($path, self::DEFAULT_VALUE);
        
        # Return result
        return $result;

    }

    /**
     * Read value in composer.json
     *
     * @param string $parameter Parameter to read
     * @param string $file File to read data
     * @return array|string|int|float|bool Manifest value, or an empty string for a missing or falsy field
     */
    public static function read(string $parameter = "", string $file = "composer.json") {

        # Set result
        $result = "";

        # Get reel path
        $file = self::_readPath($file);

        # Get collection of file
        $fileCollection = Json::open($file);

        # Check value exist in collection
        if($fileCollection[$parameter] ?? false)

            # Set result
            $result = $fileCollection[$parameter];

        # Return result
        return $result;

    }
    
    /**
     * Set value in composer.json
     * 
     * Set value in composer.json from array :
     * 1. {parameter:"value",...}
     *
     * @param array $values Values to put on composer.json
     * @param string $file File composer.json
     * @return array
     */
    public static function set(array $values = [], string $file = "composer.json"):array {

        # Set result
        $result = [];

        # Get reel path
        $file = self::_readPath($file);

        # Process value
        self::process($values);

        # Set values in composer.json
        $result = Json::set($file, $values, true);

        # Return result
        return $result;

    }

    /**
     * Set Value
     * 
     * Set value in composer.json
     * 
     * @param string $key Parameter of config to set
     * @param mixed $data Content to set
     * @param bool $createIfNotExists Create parameter if not exists
     * @param string $path Path of the package.json
     * @return void
     */
    public static function setValue(string $key = "", mixed $data = [], bool $createIfNotExists = true, string $path = self::PATH["composer.json"]):void {

        # Ignore an absent target path
        if($path){

            # Normalize nested keys using the configuration separators
            $keys = explode("___", str_replace(FileConfig::SEPARATOR, "___", $key));

            # Require an existing manifest
            if(!File::exists($path))

                # Report the missing file
                throw new CrazyException(
                    "No config file found for \"".$keys[0]."\".",
                    500,
                    [
                        "custom_code"    =>  "package-001"
                    ]
                );

            # Read the complete document to retain sibling values
            $document = Json::open($path);

            # Require an object or array
            if(!is_array($document))

                # Report invalid manifest data
                throw new CrazyException(
                    "Expected a JSON object or array in ".$path,
                    500,
                    [
                        "custom_code"    =>  "package-011"
                    ]
                );

            # Start at the document root
            $cursor = &$document;

            # Track whether the requested path can be updated
            $writable = true;

            # Traverse the requested path
            foreach($keys as $part){

                # Keep update-only calls from creating missing entries
                if(!isset($cursor[$part]) && !$createIfNotExists){

                    # Leave the file unchanged
                    $writable = false;

                    # Stop traversal
                    break;

                }

                # Follow the entry by reference
                $cursor = &$cursor[$part];

            }

            # Write only a resolved target
            if($writable){

                # Replace the entire selected value
                $cursor = $data;

                # Avoid merging obsolete values back into the updated document
                Json::set($path, $document, mergeValues: false);

            }

        }

    }

    /**
     * Open
     * 
     * Open and return content of composer.json
     *
     * @param string $file File composer.json
     * @return array
     */
    public static function open(string $file = "composer.json"):array {

        # Declare result
        $result = [];

        # Get reel path
        $file = self::_readPath($file);

        # Get collection of file
        $result = Json::open($file);

        # Return result
        return $result;

    }

    /**
     * Get value in composer.json
     * 
     * Get value in composer
     *
     * @param string $input Input to search in composer.json
     * @param string $file File composer.json
     * @return mixed
     */
    public static function get(string $input = "", string $file = "composer.json"):mixed {

        # Declare result
        $result = null;

        # Declare explodedInput
        $explodedInput = [];

        # Check input
        if(!$input)

            # Return
            return $result;

        # List delimiter
        $delimiters = [
            "/",
            "."
        ];

        # Iteration of delimiter
        foreach($delimiters as $delimiter)

            # Check if input has delimiter
            if(strpos($input, $delimiter) !== false)

                # Explode
                $explodedInput = explode($delimiter, $input);

        # Check explodeInput
        if(empty($explodedInput))

            # Set explodedInput
            $explodedInput = [
                $input
            ];

        # Get reel path
        $file = self::_readPath($file);

        # Get collection of file
        $fileCollection = Json::open($file);

        # Declare resultWip
        $resultWip = $fileCollection;

        # Search input in composer
        foreach($explodedInput as $parameter)

            # Check value in array
            if(isset($resultWip[$parameter]))

                # Update value
                $resultWip = $resultWip[$parameter];

            else

                # Return result
                return $result;

        # Update result
        $result = $resultWip;

        # Return result
        return $result;

    }
    
    /**
     * Read value in composer.json
     *
     * @param array $values Values to update on composer.json
     * @param bool $createIfNotExists create parameter if doesn't exists
     * @param string $file File composer.json
     * @return array
     */
    public static function update(array $values = [], bool $createIfNotExists = false, string $file = "composer.json"):array {

        # Set result
        $result = true;

        # Process value
        self::process($values);

        # Get reel path
        $file = self::_readPath($file);

        # Set values in composer.json
        $result = Json::set($file, $values);

        # Return result
        return $result;

    }
    
    /**
     * Delete value in composer.json
     *
     * @param array $values Values to update on composer.json
     * @return bool
     */
    public static function delete(array $values = []):bool {

        # Set result
        $result = true;

        # Return result
        return $result;

    }

    /**
     * Remove value
     * 
     * Set Value in composer file
     * 
     * @param string $key Parameter of config to set
     * @param string $file Path of the config
     * @return void
     */
    public static function removeValue(string $key = "", string $file = "composer.json"):void {

        # Check if file exists into PATH
        if(array_key_exists($file, self::PATH))

            # Set file
            $file = self::PATH[$file];

        # Get mime type
        $fileData = Json::open($file);

        # Parse key
        $key = str_replace(self::SEPARATOR, "___", $key);

        # Explode keys 
        $keys = explode("___", $key);

        # Check config file
        if(!$file || empty($keys))

            # Stop script
            return;

        # Check if is array
        if(!is_array($fileData))

            # New Exception
            throw new CrazyException(
                "Config \"".$keys[0]."\" isn't valid... Array waited !", 
                500,
                [
                    "custom_code"    =>  "composer-011",
                ]
            );

        # Declare cursor
        $cursor = &$fileData;
        $parentCursor = null;

        # Iteration filedata
        $i=0;while(isset($keys[$i])){

            # Check cursor.key isset
            if(!isset($cursor[$keys[$i]]))

                    # Exit
                    return;

            # Check if the last cursor
            $j = $i+1;
            if(!isset($keys[$j]))

                # Parent Cursor 
                $parentCursor = &$cursor;

            else

                # Update the cursor
                $cursor = &$cursor[$keys[$i]];

        $i++;}

        # Check parent cursor
        if($parentCursor){

            # Last valid key
            $i--;

            # Unset value
            unset($parentCursor[$keys[$i]]);

        }

        # Set last resultCursor
        $result = $fileData;

        # Set result
        Json::set($file, $result, false, false);

    }

    /**
     * Process value
     * 
     * Process value for composer.json
     *
     * @param array $inputs Values to process for composer.json
     * @return void
     */
    public static function process(array &$inputs = []):void{

        # Check name
        if(isset($inputs["name"]) && isset($inputs["authors"][0]["name"]))

            # Clean name
            $inputs["name"] = 
                Process::clean($inputs["authors"][0]["name"]).
                "/".
                Process::clean($inputs["name"])
            ;

    }

    /**
     * Exec
     * 
     * Execute command
     * 
     * @param string $commandName Command name to execute
     * @param string $argument Argument for the command
     * @param bool $checkError Check error of exec
     * @return mixed
     */
    public static function exec(string $commandName = "", string $argument = "", bool $checkError = true):mixed {

        # Result
        $result = null;

        # Check command
        if(!$commandName || !array_key_exists($commandName, self::COMMAND_SUPPORTED))
                
            # New error
            throw new CrazyException(
                "Command \"$commandName\” isn't supported with Composer", 
                500,
                [
                    "custom_code"    =>  "composer-002",
                ]
            );

        # Resolve the stable service name instead of depending on a cached container ID
        $dockerCommand = "";

        # Commands already running inside the runtime must not invoke Docker recursively
        if(getenv("CRAZYPHP_DOCKER") !== "1" && Config::exists("Docker") && FileConfig::has("Docker.runtime.service"))

            # Execute Composer in the configured PHP service without allocating a terminal
            $dockerCommand = "docker compose exec -T ".escapeshellarg(FileConfig::getValue("Docker.runtime.service"))." ";

        # Peepare command
        $argument = self::COMMAND_SUPPORTED[$commandName]["command"].($argument ? " $argument" : "");

        # Get result of exec
        $result = Command::exec($dockerCommand."composer", $argument);

        # Check result
        if($checkError && ($result["result_code"] ?? 1) !== 0)
            
            # New error
            throw new CrazyException(
                "Composer ".$argument." failed".(is_array($result["output"]) ? " : ".json_encode($result["output"]) : ""),
                500,
                [
                    "custom_code"    =>  "composer-003",
                ]
            );

        return $result;

    }

    /**
     * Require
     * 
     * Add requiere vendor in composer
     * 
     * @param string $package Package to add in composer
     * @param bool $checkPackage Check package exits
     * @param bool $updateComposer Update composer
     * @param string $file Composer file
     * @return void
     */
    public static function requirePackage(string $package = "", bool $checkPackage = true, bool $updateComposer = true, string $file = "composer.json"):void {

        # Check package name
        if(!$package)
                    
            # New error
            throw new CrazyException(
                "Composer package name \"$package\” you want require looks strange, please respect \"vendor/package\" format !", 
                500,
                [
                    "custom_code"    =>  "composer-004",
                ]
            );
        
        # Confirm the requested package before editing the manifest
        if($checkPackage && !self::checkPackageExists($package))
                    
            # New error
            throw new CrazyException(
                "Composer could not confirm the package \"$package\".",
                500,
                [
                    "custom_code"    =>  "composer-005",
                ]
            );

        # Array to merge
        $arrayToMerge = [
            "require"    =>  [
                $package    =>  "*"
            ]
        ];

        # Add package in json in composer.json
        self::set($arrayToMerge, $file);

        # Check update Composer
        if($updateComposer)

            # Composer Update
            Composer::exec("update", "", false);

    }

    /**
     * Require Package With Specific Version
     * 
     * Add requiere vendor in composer
     * 
     * @param string $package Package to add in composer
     * @param bool $checkPackage Check package exits
     * @param bool $updateComposer Update composer
     * @param string $file Composer file
     * @return void
     */
    public static function requirePackageWithSpecificVersion(string $package = "", string $version = "*", bool $checkPackage = true, bool $updateComposer = true, string $file = "composer.json"):void {

        # Check version
        if(!$version)

            # Set version
            $version = "*";

        # Check package name
        if(!$package)
                    
            # New error
            throw new CrazyException(
                "Composer package name \"$package\” you want require looks strange, please respect \"vendor/package\" format !", 
                500,
                [
                    "custom_code"    =>  "composer-004",
                ]
            );
        
        # Confirm the requested package before editing the manifest
        if($checkPackage && !self::checkPackageExists($package))
                    
            # New error
            throw new CrazyException(
                "Composer could not confirm the package \"$package\".",
                500,
                [
                    "custom_code"    =>  "composer-005",
                ]
            );

        # Array to merge
        $arrayToMerge = [
            "require"    =>  [
                $package    =>  $version
            ]
        ];

        # Add package in json in composer.json
        self::set($arrayToMerge, $file);

        # Check update Composer
        if($updateComposer)

            # Composer Update
            Composer::exec("update", "", false);

    } 

    /**
     * Remove Package
     * 
     * Remove package in composer config file
     * 
     * @param string|array $package Package to remove in composer
     * @param bool $updateComposer Update composer
     * @param string $file Composer file
     * @return void
     */
    public static function removePackage(string|array $package = "", bool $updateComposer = true, string $file = "composer.json"):void {

        # Check package name
        if(!$package || empty($package))
                    
            # New error
            throw new CrazyException(
                "Composer package name \"".(is_string($package) ? $package : json_encode($package))."\” you want require looks strange, please respect \"vendor/package\" format !", 
                500,
                [
                    "custom_code"    =>  "composer-004",
                ]
            );

        # Array to merge
        $require = self::get("require", $file);

        # check package
        if(is_string($package))

            # Set package
            $package = [
                $package
            ];

        # Iteration of package
        foreach($package as $v)

            # Check if in require
            if(array_key_exists($v, $require))

                # Remove package from require
                self::removeValue("require.$v", $file);

        # Check update Composer
        if($updateComposer)

            # Composer Update
            Composer::exec("update", "", false);

    }

    /**
     * Check Package Exists
     *
     * Require an exact package name in a successful Composer search.
     *
     * @param string $package Package name
     * @return bool
     */
    public static function checkPackageExists(string $package = ""):bool {

        # Treat empty input and failed searches as unconfirmed
        $result = false;

        # Search only for a supplied name
        if($package !== ""){

            # Keep the query separate from options and request structured package names
            $search = self::exec("search", "-N --format=json -- ".escapeshellarg($package), false);

            # Discard partial output from failed commands
            if(($search["result_code"] ?? null) === 0){

                # Parse the complete output including multi-line responses
                $matches = json_decode(implode(PHP_EOL, $search["output"]), true);

                # Compare names without matching descriptions or similarly named packages
                $result = is_array($matches) && in_array($package, array_column($matches, "name"), true);

            }

        }

        # Return result
        return $result;

    }

    /**
     * Get Php Version
     *
     * Read the project's PHP version from Composer's platform setting, then its PHP requirement
     *
     * @param string $path Composer manifest
     * @return string Major and minor version, such as 8.5
     */
    public static function getPhpVersion(string $path = "@app_root/composer.json"):string {

        # Get manifest path
        $path = File::path($path);

        # Read the manifest without failing on missing or invalid files
        $manifest = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];

        # Iteration of the platform setting then the requirement
        foreach([
            $manifest["config"]["platform"]["php"] ?? null,
            $manifest["require"]["php"] ?? null
        ] as $value)

            # Check the value contains a major and minor version
            if(is_string($value) && preg_match('/(\d+)\.(\d+)/', $value, $matches))

                # Return the version, never below the framework minimum
                return version_compare($matches[1].".".$matches[2], self::DEFAULT_PHP_VERSION, "<")
                    ? self::DEFAULT_PHP_VERSION
                    : $matches[1].".".$matches[2]
                ;

        # Return default version
        return self::DEFAULT_PHP_VERSION;

    }

    /** Private Static Methods
     ******************************************************
     */

    /**
     * Read Path
     * 
     * Read and get real path
     * 
     * @param string $path Path to process
     */
    private static function _readPath(string $path = ""):string {

        # Result
        $result = "";

        # Check path is not empty
        if(!$path)
                
            # New error
            throw new CrazyException(
                "Path of composer file is empty and not valid !", 
                500,
                [
                    "custom_code"    =>  "composer-001",
                ]
            );

        # Check path is in path constant
        if(array_key_exists($path, self::PATH))

            # Get long value
            $path = self::PATH[$path];

        # Check env variable in path
        $result = File::path($path);

        # Return result
        return $result;

    }

    /**
     * Get Dependencies
     * 
     * Get all composer dependencies with metadata
     *
     * @param string $path Path to composer.lock file
     * @return array
     */
    public static function getDependencies(string $path = self::PATH["composer.lock"]):array {

        # Set result
        $result = [];

        # Check file exits
        if(File::exists($path)){

            # New cache instance
            $cache = new Cache();

            # Get key
            $key = File::path(pathinfo($path, PATHINFO_FILENAME))."composerDepencies";

            # Set lastModifiedDate
            $lastModifiedDate = File::getLastModifiedDate($path);

            # Check cache is valid
            if(!$cache->hasUpToDate($key, $lastModifiedDate)){

                # Set dependencies
                $dependencies = [];

                # Get lock data
                $lockData = Json::open($path);

                # Combine "packages" and "packages-dev"
                $allPackages = array_merge(
                    $lockData['packages'] ?? [],
                    $lockData['packages-dev'] ?? []
                );

                # Iteration packages
                if(!empty($allPackages)) foreach($allPackages as $package)

                    # Push into result
                    $dependencies[] = [
                        'name'           =>  $package['name'] ?? '',
                        'version'        =>  $package['version'] ?? '',
                        'description'    =>  $package['description'] ?? '',
                        'url'            =>  $package['homepage'] ?? $package['source']['url'] ?? '',
                        'license'        =>  isset($package['license']) && $package['license'] ? (is_array($package['license']) ? $package['license'] : [
                            $package['license']
                        ]) : [],
                        'type'           =>  $package['type'] ?? '',
                        'authors'        =>  $package['authors'] ?? [], // Optional, often helpful
                        'source'         =>  $package['source'] ?? [],
                    ];

                # Set Cache
                $cache->set($key, $dependencies);

            } 

            # Get Cache
            $result = $cache->get($key, $result);

        }

        # Return result
        return $result;

    }

    /**
     * Detect Restricted Dependencies
     *
     * Composer lists alternative licenses as separate array entries.
     * Check each entry as a whole, including any mandatory AND expression.
     *
     * @param string $path Path to composer.lock file
     * @return array
     */
    public static function detectNonCommercialDependecies(string $path = self::PATH["composer.lock"]):array {

        # Prepare the list of packages flagged by the project policy
        $result = [];

        # Evaluate each dependency independently
        foreach(static::getDependencies($path) as $dependency){

            # Keep packages without declared licenses out of the keyword report
            $restricted = false;

            # Treat each nonempty entry as one available license choice
            foreach($dependency["license"] as $license){

                # Ignore blank entries that do not offer a license
                if(trim($license) === ""){

                    # Check the next declared choice
                    continue;

                }

                # Apply the existing keyword list to the complete entry
                $restricted = false;

                # Look for a restricted term in this choice
                foreach(static::NON_COMMERCIAL_LICENSE as $pattern){

                    # Match the configured keywords regardless of case
                    if(stripos($license, $pattern) !== false){

                        # Record the match for this entry
                        $restricted = true;

                        # One keyword is sufficient to flag the entry
                        break;

                    }

                }

                # A single unrestricted choice resolves this package
                if(!$restricted){

                    # Stop checking alternatives
                    break;

                }

            }

            # Report a package only when every declared choice matched
            if($restricted){

                # Preserve the complete dependency metadata
                $result[] = $dependency;

            }

        }

        # Return the flagged dependencies
        return $result;

    }
    
    /** Public constants
     ******************************************************
     */

    /** @var array */
    public const SEPARATOR = [
        ".",
        "___"
    ];

    /** @var string DEFAULT_PHP_VERSION Minimum PHP version supported by CrazyPHP */
    public const DEFAULT_PHP_VERSION = "8.3";

    /**
     * NON_COMMERCIAL_LICENSE
     * Define license keywords considered restrictive or non-commercial 
     */
    public const NON_COMMERCIAL_LICENSE = [
        # Copyleft licenses
        'AGPL',
        'GPL',
        'LGPL',
        'EPL',
        # Creative Commons Non-Commercial
        'CC-BY-NC',
        'CC-BY-NC-SA',
        # Business Source / Proprietary
        'BUSL',
        'Proprietary',
        # Generic mentions
        'Non-Commercial',
        'NonCommercial',
    ];

}
