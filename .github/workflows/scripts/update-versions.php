<?php declare(strict_types=1);
/**
 * Update Release Versions
 *
 * Update both package versions or verify them without writing with --check.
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

# Read the planned or published release tag
$tag = $argv[1] ?? "";

# Reject unknown arguments before changing either manifest
if($argc > 3 || ($argc === 3 && $argv[2] !== "--check"))

    # Show the supported invocation
    throw new InvalidArgumentException("Usage: php update-versions.php TAG [--check]");

# Keep verification read-only
$check = $argc === 3;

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

    # Skip a package that already matches the requested tag
    if($manifest["version"] === $version)

        # Continue with the next manifest
        continue;

    # Stop release builds before they can disguise a stale version
    if($check)

        # Identify the manifest that needs a version change
        throw new RuntimeException("$path declares ".$manifest["version"]." but $tag requires $version.");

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
