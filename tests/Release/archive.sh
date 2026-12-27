#!/usr/bin/env bash
# Check the ZIP layout used by Composer dist installations.
set -euo pipefail

work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT

# Test committed files in a clean directory, independent of the checkout.
git archive --format=zip --prefix=crazyphp/ --output="$work/source.zip" HEAD
unzip -qq "$work/source.zip" -d "$work"

# Linux may extract absolute symlinks that macOS refuses to create.
cd "$work/crazyphp"
while IFS= read -r -d '' link; do
    if [[ $(readlink "$link") == /* ]]; then
        echo "Absolute symlink in the distribution ZIP: $link" >&2
        exit 1
    fi
done < <(find . -type l -print0)

# The framework and the project generator each ship their own helper class.
php -r '
    # Load the framework helpers without the checkout autoloader
    require "src/Library/Template/Handlebars/Helpers.php";

    # Load the generated application helpers
    require "resources/Php/app/Handlebars/Helpers.php";

    # Verify both classes in the extracted archive
    if(
        !class_exists(CrazyPHP\Library\Template\Handlebars\Helpers::class, false) ||
        !class_exists(App\Library\Handlebars\Helpers::class, false)
    )

        # Fail when a helper is missing or its namespace changed
        throw new RuntimeException("Missing Handlebars helpers in the distribution ZIP.");
'
