<?php declare(strict_types=1);
/**
 * Docker Bootstrap Tests
 *
 * Verify runtime configuration isolation without contacting database servers.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\File\Docker;

/**
 * Dependencies
 */
use CrazyPHP\Library\File\Docker\Bootstrap;
use CrazyPHP\Library\File\File;
use CrazyPHP\Library\File\Yaml;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;
use RuntimeException;

/**
 * Bootstrap Test
 *
 * Preserve local endpoints while deriving Compose connection settings.
 */
class BootstrapTest extends TestCase {

    /**
     * Test Managed Endpoints Only
     *
     * @return void
     */
    public function testManagedEndpointsOnly():void {

        # Include disabled and external databases alongside a generated service
        $configuration = [
            "Database"    =>  [
                "collection"    =>  [
                    "mysql"         =>  false,
                    "postgresql"    =>  [
                        "host"    =>  "external.example",
                        "port"    =>  5433
                    ],
                    "mongodb"       =>  [
                        "host"      =>  "localhost",
                        "port"      =>  27018,
                        "docker"    =>  [
                            "service"    =>  [
                                "name"    =>  "mongo"
                            ]
                        ],
                        "users"     =>  [
                            [
                                "login"       =>  "app",
                                "password"    =>  'literal ${secret}'
                            ]
                        ]
                    ],
                ]
            ]
        ];

        # Derive the container copy without writing or modifying the source
        $result = Bootstrap::containerConfiguration($configuration);

        # Replace only the managed host and internal port
        $this->assertSame("mongo", $result["Database"]["collection"]["mongodb"]["host"]);
        $this->assertSame(27017, $result["Database"]["collection"]["mongodb"]["port"]);

        # Preserve disabled entries and remote database settings
        $this->assertFalse($result["Database"]["collection"]["mysql"]);
        $this->assertSame($configuration["Database"]["collection"]["postgresql"], $result["Database"]["collection"]["postgresql"]);

        # Preserve literal credentials and the caller's local endpoint
        $this->assertSame('literal ${secret}', $result["Database"]["collection"]["mongodb"]["users"][0]["password"]);
        $this->assertSame("localhost", $configuration["Database"]["collection"]["mongodb"]["host"]);

    }

    /**
     * Test Unknown Managed Engine
     *
     * @return void
     */
    public function testUnknownManagedEngine():void {

        # Reject unknown mappings before contacting a database
        $this->expectException(RuntimeException::class);

        # Avoid silently assigning a MySQL port to an unsupported protocol
        Bootstrap::containerConfiguration([
            "Database"    =>  [
                "collection"    =>  [
                    "unknown"    =>  [
                        "docker"    =>  [
                            "service"    =>  [
                                "name"    =>  "unknown"
                            ]
                        ]
                    ]
                ]
            ]
        ]);

    }

    /**
     * Test Repeated Preparation Without Databases
     *
     * @return void
     */
    public function testRepeatedPreparationWithoutDatabases():void {

        # Prepare an isolated application with no source database document
        $root = sys_get_temp_dir()."/crazy bootstrap ".bin2hex(random_bytes(5));

        # Match the private directory created by the Docker installer
        mkdir($root."/docker/config", 0700, true);

        # Resolve bootstrap paths against the fixture
        Env::set([
            "app_root"         =>  $root,
            "crazyphp_root"    =>  dirname(__DIR__, 4)
        ]);

        try{

            # Execute the real preparation twice without requiring any database extension
            Bootstrap::run();
            Bootstrap::run();

            # Generate an empty runtime configuration without inventing a local source file
            $this->assertSame([
                "Database"    =>  [
                    "collection"    =>  []
                ]
            ], Yaml::open($root."/docker/config/Database.yml"));
            $this->assertFileDoesNotExist($root."/config/Database.yml");

            # Prepare an external endpoint and a disabled driver
            $external = [
                "Database"    =>  [
                    "collection"    =>  [
                        "mysql"      =>  false,
                        "mongodb"    =>  [
                            "host"    =>  "external.test",
                            "port"    =>  27019
                        ]
                    ]
                ]
            ];

            # Supply the local configuration
            mkdir($root."/config", 0700);

            # Persist the external endpoint
            Yaml::create($root."/config/Database.yml", $external);

            # Skip initialization for unmanaged drivers
            Bootstrap::run();

            # Copy external settings into the runtime configuration
            self::assertSame($external, Yaml::open($root."/docker/config/Database.yml"));

        }finally{

            # Remove only the fixture and restore framework path resolution
            File::removeAll($root);
            Env::reset();

        }

    }

    /**
     * Invalid Managed Settings
     *
     * Stop before connecting to a service with missing or malformed settings.
     *
     * @return void
     */
    public function testInvalidManagedSettings():void {

        # Prepare an isolated application directory
        $root = sys_get_temp_dir()."/crazy-bootstrap-".bin2hex(random_bytes(6));

        # Keep the temporary configuration private
        mkdir($root."/config", 0700, true);

        # Resolve all application files under the temporary root
        Env::set([
            "app_root"         =>  $root,
            "crazyphp_root"    =>  dirname(__DIR__, 4)
        ]);

        # Always release the project directory
        try{

            # Test validation before a connection is attempted
            foreach([
                "database: []"                                  =>  "database names",
                "database: ['bad;name']"                        =>  "Invalid database name",
                "database: [demo]\n      users: [{login: x}]"    =>  "login and password"
            ] as $settings => $message){

                # Write only the endpoint and settings relevant to this case
                file_put_contents(
                    $root."/config/Database.yml",
                    "Database:\n  collection:\n    mariadb:\n      docker: {service: {name: database}}\n      ".$settings."\n"
                );

                # Check that the bootstrap rejects these inputs
                try{

                    # Start the real validation sequence
                    Bootstrap::run();

                    # Require a validation failure
                    $this->fail("Unexpected database preparation");

                }catch(RuntimeException $exception){

                    # Identify the specific misconfiguration
                    $this->assertStringContainsString($message, $exception->getMessage());

                }

            }

            # Never persist an invalid configuration
            $this->assertFileDoesNotExist($root."/docker/config/Database.yml");

        }finally{

            # Remove fixture files
            File::removeAll($root);

            # Release the temporary root
            Env::reset();

        }

    }

}
