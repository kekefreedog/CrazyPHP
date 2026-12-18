<?php declare(strict_types=1);
/**
 * Test File
 *
 * Test File Classes
 *
 * PHP version 8.1.2
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
namespace Tests\Library\File;

/**
 * Dependances
 */

use CrazyPHP\Exception\CrazyException;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;
use CrazyPHP\Model\Env;

/**
 * File Test
 *
 * Methods for test file methods
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2022-2024 Kévin Zarshenas
 */
class FileTest extends TestCase {

    /** Variables
     ******************************************************
     */

    /** Public method | Preparation
     ******************************************************
     */

    /**
     * Set Up Before Class
     * 
     * This method is called before the first test of this test class is run.
     * 
     * @return void
     */
    public static function setUpBeforeClass():void {

        # Setup env
        Env::set([
            "phpunit_test"     =>  true,
            "crazyphp_root"    =>  getcwd(),
        ]);

        # Check folder exists
        if(File::exists(self::TEST_PATH)){
            
            # Remove cache folder
            File::removeAll(self::TEST_PATH);

        }else{

            # Create dir
            File::createDirectory(self::TEST_PATH);

        }

    }


    /**
     * Tear Down After Class
     * 
     * This method is called after the last test of this test class is run.
     * 
     * @return void
     */
    public static function tearDownAfterClass():void {
           
        # Remove cache folder
        File::removeAll(self::TEST_PATH);

        # Remove folder
        File::remove(self::TEST_PATH);

        # Reset env
        Env::reset();

    }

    /** Public method | Tests
     ******************************************************
     */

    /**
     * Test Removal Requires An Explicit Root
     *
     * @return void
     */
    public function testRemovalRequiresAnExplicitRoot():void {

        # Expect an invalid removal root
        $this->expectException(CrazyException::class);

        # Require a client error
        $this->expectExceptionCode(400);

        # Omit the removal root
        File::removeWithin("", "crazy-missing-".bin2hex(random_bytes(6)));

    }

    /**
     * Test Removal Rejects Linked Root And Skips Linked Parents
     *
     * @return void
     */
    public function testRemovalRejectsLinkedRootAndSkipsLinkedParents():void {

        # Choose an isolated directory
        $root = sys_get_temp_dir()."/crazy-removal-".bin2hex(random_bytes(6));

        # Create the fixture root
        mkdir($root);

        # Create the link target
        mkdir($root."/target");

        # Add a file inside the target
        file_put_contents($root."/target/keep.txt", "keep");

        # Exercise both uses of the same link
        try{

            # Check symlink support
            if(!@symlink($root."/target", $root."/link"))

                # Skip platforms without symlink support
                $this->markTestSkipped("Symlinks are unavailable.");

            # Attempt removal through a linked parent
            File::removeWithin($root, "link/keep.txt");

            # Preserve the target file
            $this->assertFileExists($root."/target/keep.txt");

            # Expect rejection of a linked root
            $this->expectException(CrazyException::class);

            # Require a client error
            $this->expectExceptionCode(400);

            # Use the link itself as the root
            File::removeWithin($root."/link/", "keep.txt");

        }finally{

            # Check for the test link
            if(is_link($root."/link"))

                # Remove only the link
                unlink($root."/link");

            # Remove the test fixture
            File::removeWithin(dirname($root), basename($root));

        }

    }

    /**
     * test Symlink
     * 
     * @return void
     */
    public function testSymlink():void {

        # Collections
        $collections = [
            # File
            [
                "source"    =>  "@crazyphp_root/composer.json",
                "target"    =>  self::TEST_PATH."/file/composer.json"
            ],
            # Folder
            [
                "source"    =>  "@crazyphp_root/tests",
                "target"    =>  self::TEST_PATH."/directory"
            ],
        ];

        # Iteration collections
        foreach($collections as $value){

            # Create file symlink
            $this->assertTrue(File::symlink($value["source"], $value["target"]));

            # Check is symlink
            $this->assertTrue(File::isSymlink($value["target"]));

        }

        # Catch error
        try {

            # Impossible actio 
            File::symlink("@crazyphp_root/composer.json", self::TEST_PATH);

        }catch(CrazyException $e){

            # Get message
            $message = $e->getMessage();

            # Assert
            $this->assertEquals($message, "Can't link file to directory.");

        }

    }
    
    /** Public constants
     ******************************************************
     */

    /* Path */
    public const TEST_PATH = "@crazyphp_root/tests/.cache/cache/";

}
