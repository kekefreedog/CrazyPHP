#!/usr/bin/env bash
# Check release preparation and Composer tag discovery in a disposable repository.
set -euo pipefail

root=$(git rev-parse --show-toplevel)
helper="$root/.github/workflows/scripts/update-versions.php"
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT

# Copy the real manifests so changes to their formatting also exercise the helper.
mkdir "$work/library"
cd "$work/library"
cp "$root/composer.json" "$root/package.json" "$root/package-lock.json" .
php "$helper" v1.3.0
cp composer.json "$work/original-composer.json"
cp package.json "$work/original-package.json"
cp package-lock.json "$work/original-package-lock.json"

# A stale tag must fail verification without changing the source files.
if php "$helper" v1.4.0 --check >"$work/error" 2>&1; then
    echo "Expected a stale Composer version to fail verification." >&2
    exit 1
fi
grep -q 'composer.json declares' "$work/error"
if php "$helper" 'v1.4.0/invalid' >"$work/error" 2>&1; then
    echo "Expected an invalid tag to be rejected." >&2
    exit 1
fi
cmp composer.json "$work/original-composer.json"
cmp package.json "$work/original-package.json"
cmp package-lock.json "$work/original-package-lock.json"

# Only the version fields may change, including when preparing a prerelease.
for tag in 1.4.1-rc.1 v1.4.1; do
    php "$helper" "$tag"
    php "$helper" "$tag" --check
    for file in composer.json package.json; do
        jq --arg version "${tag#v}" '.version = $version' "$work/original-$file" | cmp - <(jq . "$file")
    done
    jq --arg version "${tag#v}" '.version = $version | .packages[""].version = $version' \
        "$work/original-package-lock.json" | cmp - <(jq . package-lock.json)
done

# Either stale root version must fail read-only verification and be repairable.
cp package-lock.json "$work/expected-lock.json"
for field in '.version' '.packages[""].version'; do
    jq "$field = \"1.3.0\"" "$work/expected-lock.json" > "$work/stale-lock.json"
    cp "$work/stale-lock.json" package-lock.json
    if php "$helper" v1.4.1 --check >"$work/error" 2>&1; then
        echo "Expected a stale npm lockfile version to fail verification." >&2
        exit 1
    fi
    grep -q 'package-lock.json declares' "$work/error"
    cmp package-lock.json "$work/stale-lock.json"
    php "$helper" v1.4.1
    jq . package-lock.json | cmp - <(jq . "$work/expected-lock.json")
done

# Reproduce a release with a stale npm version and repair only that manifest.
cp "$work/original-package.json" package.json
if php "$helper" v1.4.1 --check >"$work/error" 2>&1; then
    echo "Expected a stale npm version to fail verification." >&2
    exit 1
fi
grep -q 'package.json declares' "$work/error"
cmp package.json "$work/original-package.json"
php "$helper" v1.4.1
php "$helper" v1.4.1 --check

# Resolve a local tag through Composer without querying a registry or publishing.
git init -q -b main
git add composer.json package.json package-lock.json
git -c user.name="Release test" -c user.email="test@example.invalid" \
    commit --quiet --no-gpg-sign -m "Prepare release fixture"
git -c tag.gpgSign=false tag v1.4.1
cd "$work"
jq -n --arg url "$work/library" \
    '{name:"example/consumer",version:"1.0.0",repositories:[{type:"git",url:$url},{"packagist.org":false}]}' > composer.json
COMPOSER_DISABLE_NETWORK=1 COMPOSER_HOME="$work/home" \
    composer --no-plugins --no-scripts show kzarshenas/crazyphp --all --format=json \
    | jq -e '.versions | any(ltrimstr("v") == "1.4.1")'
