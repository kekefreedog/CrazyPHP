/**
 * Frontend Package Test
 *
 * Check the imports that a browser bundler must resolve for CrazyPHP consumers.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependencies
 */

// Compare the missing package names with an empty list
import assert from "node:assert/strict";
// Read the framework manifest
import { readFileSync } from "node:fs";
// Register the test in the frontend suite
import { test } from "node:test";
// Follow the public entry through static and dynamic imports
import { build } from "esbuild";

/** Package Dependencies
 ******************************************************
 */

// Check the library independently of the packages installed by generated applications
test("browser imports are declared as library dependencies or peers", async () => {

    // Use the entry point shipped to npm consumers
    const manifest = JSON.parse(readFileSync("package.json", "utf8"));

    // Bundle internal sources in memory and leave package imports visible in the output
    const {metafile} = await build({
        entryPoints: [manifest.main],
        platform: "browser",
        bundle: true,
        packages: "external",
        metafile: true,
        write: false
    });

    // A consumer can install these packages without the library's development tools
    const declared = {
        ...manifest.dependencies,
        ...manifest.optionalDependencies,
        ...manifest.peerDependencies
    };

    // Report each missing package once across all emitted files
    const missing = new Set<string>();

    // Inspect emitted imports so erased TypeScript types do not count
    for(const output of Object.values(metafile.outputs)){

        // Check the external package references in this bundle
        for(const dependency of output.imports){

            // Keep the scope for scoped packages and strip subpaths such as zustand/vanilla
            const name = dependency.path.split("/", dependency.path.startsWith("@") ? 2 : 1).join("/");

            // Flag packages that are undeclared or available only during library development
            if(dependency.external && !Object.hasOwn(declared, name))

                // Include the package name in the test failure
                missing.add(name);

        }

    }

    // Show all missing declarations together
    assert.deepEqual([...missing].sort(), []);

});
