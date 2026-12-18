<?php declare(strict_types=1);
/**
 * Update Release Versions
 *
 * Change only the top-level version in both package manifests.
 *
 * PHP version 8.3
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2023-2026 Kévin Zarshenas
 */

/** Release Tag
 ******************************************************
 */

# Read the published release tag
$tag = $argv[1] ?? "";

# Require a version before deriving the automation branch name
if(!preg_match('/\Av?(\d+\.\d+\.\d+(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?)\z/', $tag, $matches))

    # Reject unexpected tag syntax
    throw new InvalidArgumentException("Expected a release tag such as v1.3.0.");

# Strip the optional tag prefix
$version = $matches[1];

/** Package Manifests
 ******************************************************
 */

# Validate both files before changing either one
$updates = [];

# Process the two tracked manifests
foreach([
    "composer.json",
    "package.json"
] as $path){

    # Read the original formatting
    $source = file_get_contents($path);

    # Parse the top-level package metadata
    $manifest = json_decode($source, true, 512, JSON_THROW_ON_ERROR);

    # Require an existing package version
    if(!is_string($manifest["version"] ?? null))

        # Prevent unexpected changes to an incompatible manifest
        throw new RuntimeException("Missing version in $path.");

    # Skip a package that already matches the published tag
    if($manifest["version"] === $version)

        # Continue with the next manifest
        continue;

    # Preserve whitespace and the final newline
    $updated = preg_replace('/("version"\s*:\s*)"[^"]*"/', '$1"'.$version.'"', $source, 1);

    # Prepare the expected result for comparison
    $manifest["version"] = $version;

    # Verify that only the top-level version changed
    if(json_decode($updated, true, 512, JSON_THROW_ON_ERROR) !== $manifest)

        # Stop before persisting unintended edits
        throw new RuntimeException("Unexpected version layout in $path.");

    # Stage the validated contents in memory
    $updates[$path] = $updated;

}

# Save only changed manifests
foreach($updates as $path => $updated)

    # Check the number of bytes written
    if(file_put_contents($path, $updated) !== strlen($updated))

        # Fail the job before creating a pull request
        throw new RuntimeException("Could not update $path.");
