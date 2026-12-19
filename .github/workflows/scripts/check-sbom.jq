# Normalize scoped npm names, Composer groups and version prefixes.
def package_name: [.group, .name] | map(select(. != null and . != "")) | join("/");
def package_id: package_name + "@" + (.version | ltrimstr("v"));

# Check runtime components against the original locks, including optional npm packages.
(if $ecosystem == "composer" then
    [$lock[0].packages[] | package_id]
else
    [$lock[0].packages | to_entries[] | select(.key != "" and .value.dev != true) |
        {name: (.value.name // (.key | split("node_modules/") | last)), version: .value.version} | package_id]
end | unique) as $expected |
([.components[] | package_id] | unique) as $actual |

# Require the CycloneDX fields used by GitHub attestations and a matching package root.
if .bomFormat != "CycloneDX" or (.specVersion | not) or
    ((.serialNumber // "") | startswith("urn:uuid:") | not) or
    (.metadata.component | package_id) != ($manifest[0] | package_id) then
    error("Invalid CycloneDX metadata for " + $ecosystem)
elif ($expected | length) == 0 or $expected != $actual then
    error("Unexpected " + $ecosystem + " components. Missing " + (($expected - $actual) | tostring)
        + ", extra " + (($actual - $expected) | tostring))
else
    $ecosystem + " runtime packages verified: " + ($actual | length | tostring)
end
