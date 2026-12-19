<?php declare(strict_types=1);
/**
 * Update Release Versions
 *
 * Update both manifests and the npm lockfile or verify them with --check.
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

# Validate all files before writing any changes
$updates = [];

# Include the npm lockfile in the release version check
foreach([
    "composer.json",
    "package.json",
    "package-lock.json"
] as $path){

    # Read the original formatting
    $source = file_get_contents($path);

    # Parse the top-level package metadata
    $manifest = json_decode($source, true, 512, JSON_THROW_ON_ERROR);

    # Require an existing package version
    if(!is_string($manifest["version"] ?? null))

        # Prevent unexpected changes to an incompatible manifest
        throw new RuntimeException("Missing version in $path.");

    # npm also records the project version in the root package entry
    $isLock = $path === "package-lock.json";

    # Check that the lockfile has a root version before changing any files
    if($isLock && !is_string($manifest["packages"][""]["version"] ?? null))

        # Reject incomplete lockfiles
        throw new RuntimeException("Missing root package version in $path.");

    # Identify the first stale version for verification errors
    $current = $manifest["version"];

    # Check the nested version even when the top-level value is current
    if($isLock && $current === $version)

        # Read the version recorded for the project itself
        $current = $manifest["packages"][""]["version"];

    # Skip a file that already matches the requested tag
    if($current === $version)

        # Continue with the next manifest
        continue;

    # Stop release builds before they can disguise a stale version
    if($check)

        # Identify the manifest that needs a version change
        throw new RuntimeException("$path declares $current but $tag requires $version.");

    # Preserve whitespace and the final newline
    $updated = preg_replace('/("version"\s*:\s*)"[^"]*"/', '$1"'.$version.'"', $source, $isLock ? 2 : 1);

    # Prepare the expected result for comparison
    $manifest["version"] = $version;

    # Include the lockfile root in the expected result
    if($isLock)

        # Preserve every locked dependency version and integrity hash
        $manifest["packages"][""]["version"] = $version;

    # Verify that only the intended project versions changed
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
