#!/usr/bin/env bash
# Build the source archive and CycloneDX snapshots without altering the checkout.
# Usage: bash .github/workflows/scripts/build-release.sh NEW_OUTPUT_DIRECTORY
set -euo pipefail

output=${1:?Provide a new output directory}
root=$(git rev-parse --show-toplevel)
commit=$(git rev-parse --verify HEAD)
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT

# npm 11 uses the directory basename as the root component name in CycloneDX.
project="$work/crazyphp"
mkdir "$work/assets" "$project"

# Keep the release archive independent of ignored files and dependency resolution.
git -C "$root" archive --format=tar --prefix=crazyphp/ "$commit" > "$work/source.tar"
test "$(git get-tar-commit-id < "$work/source.tar")" = "$commit"
tar -xf "$work/source.tar" -C "$project" --strip-components=1 \
    crazyphp/composer.json crazyphp/package.json crazyphp/package-lock.json

# Check the archived manifests before resolving dependencies or signing anything.
# Untagged previews still require identical Composer and npm versions.
(
    cd "$project"
    expected="${RELEASE_TAG:-$(jq -er '.version' package.json)}"
    php "$root/.github/workflows/scripts/update-versions.php" "$expected" --check
)

gzip -n -c "$work/source.tar" > "$work/assets/crazyphp-source.tar.gz"

# Install the generator in a private Composer home, never in the released project.
export COMPOSER_HOME="$work/tools"
mkdir "$COMPOSER_HOME"
echo '{"config":{"allow-plugins":{"cyclonedx/cyclonedx-php-composer":true}}}' > "$COMPOSER_HOME/composer.json"
composer global require cyclonedx/cyclonedx-php-composer:7.0.0 \
    --no-plugins --no-scripts --no-interaction --no-progress

(
    cd "$project"

    # Resolve PHP packages without installing application plugins or running scripts.
    composer update --no-install --no-dev --no-plugins --no-scripts --no-interaction --no-progress
    composer CycloneDX:make-sbom --no-interaction --no-scripts --omit=dev --validate \
        --spec-version=1.5 --output-format=JSON --output-file="$work/assets/composer.cdx.json"

    # Keep optional packages for every platform when excluding development tools.
    mkdir -p "$work/runtime/crazyphp"
    jq 'del(.devDependencies)' package.json > "$work/runtime/crazyphp/package.json"
    jq 'del(.packages[""].devDependencies) | .packages |= with_entries(select(.value.dev != true))' \
        package-lock.json > "$work/runtime/crazyphp/package-lock.json"
    (
        cd "$work/runtime/crazyphp"
        npm sbom --offline --package-lock-only --sbom-type=library --sbom-format=cyclonedx > "$work/assets/npm.cdx.json"
    )

    # Compare every resolved runtime package and version with the generated reports.
    for ecosystem in composer npm; do
        if [[ "$ecosystem" == composer ]]; then
            manifest=composer.json
            lock=composer.lock
        else
            manifest=package.json
            lock=package-lock.json
        fi
        jq -e --arg ecosystem "$ecosystem" --slurpfile manifest "$manifest" --slurpfile lock "$lock" \
            -f "$root/.github/workflows/scripts/check-sbom.jq" "$work/assets/$ecosystem.cdx.json"
    done
)

# Publish the complete build only after all validations succeed.
(
    cd "$work/assets"
    sha256sum crazyphp-source.tar.gz composer.cdx.json npm.cdx.json > SHA256SUMS
    sha256sum --check SHA256SUMS
)
mkdir -p "$(dirname "$output")"
mkdir "$output"
cp "$work/assets/"* "$output/"
