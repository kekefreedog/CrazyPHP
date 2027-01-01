# CrazyPHP release notes

## Unreleased

- CrazyPHP supports Iris 5 on PHP 8.4 and later and keeps Iris 3.1 available
  for PHP 8.3. Check any stored color values that you compare with
  `Color::toHexa()`. For example, `rgba(0,255,255,0.2)` produces `#00ffff33`
  with Iris 5.0.0 and `#ccffff33` with Iris 3.1.1.
- New Docker configurations use updated image digests for the PHP 8.3
  WebSocket service, MySQL 8.4 and FrankenPHP on PHP 8.3, 8.4 and 8.5.
  [Existing stacks need a manual image update](docs/Docker/InstallDocker.md#image-updates).

## [1.4.3](https://github.com/kekefreedog/CrazyPHP/compare/v1.4.2...v1.4.3)

### Form validation and page state

- PHP now validates `VARCHAR` and `JSON` fields regardless of their position
  and correctly processes a single submitted field. Review forms that may
  have relied on invalid values passing validation ([#83](https://github.com/kekefreedog/CrazyPHP/pull/83)).
- Browser forms can be read and validated by their literal ID, including
  IDs containing punctuation. Remote radio filters wait for their initial
  options and saved selection. Users can retry a search after a failed
  request ([#85](https://github.com/kekefreedog/CrazyPHP/pull/85)).
- Restoring filters from a URL preserves an explicit zero and still ignores
  empty strings ([#87](https://github.com/kekefreedog/CrazyPHP/pull/87)).

### Dependency reports and release verification

- The Composer license report recognizes alternative licenses in a package's
  license array ([#81](https://github.com/kekefreedog/CrazyPHP/pull/81)).
- Release artifacts include an [in-toto export of the verified build provenance](https://github.com/kekefreedog/CrazyPHP/blob/v1.4.3/CONTRIBUTING.md#verify-the-in-toto-export).
  Tests and release dependency reports use the framework's npm lockfile.
  Applications retain their own lockfiles.

### Upgrade

Update `kzarshenas/crazyphp` with Composer and rebuild the frontend assets
to pick up the browser fixes. No database migration is required.

[Full comparison with v1.4.2](https://github.com/kekefreedog/CrazyPHP/compare/v1.4.2...v1.4.3)

## [1.4.2](https://github.com/kekefreedog/CrazyPHP/compare/v1.4.1...v1.4.2)

- Removed an obsolete absolute symlink that prevented Composer from extracting
  the ZIP on macOS. The framework and generated app still include their
  Handlebars helpers.

## [1.4.1](https://github.com/kekefreedog/CrazyPHP/compare/v1.4.0...v1.4.1)

- The **Prepare release** workflow now copies the planned tag version into
  both package manifests before tagging. Release builds reject mismatches
  before signing. See [release preparation](CONTRIBUTING.md#prepare-the-version-before-tagging).
- The CrazyPHP npm package now installs `localforage` and `object-hash` for
  consumers that bundle the frontend directly. Generated apps already
  include both packages during the build.
- Composer now declares `psr/simple-cache` 3.x directly for the cache interface.

## [1.4.0](https://github.com/kekefreedog/CrazyPHP/compare/v1.3.0...v1.4.0)

### Security and release verification

- Frontend object helpers now validate nested paths. Collection decoding and
  report rendering handle quoted and untrusted values more safely. State
  updates are limited to own data properties. Rebuild frontend assets after
  upgrading ([#41](https://github.com/kekefreedog/CrazyPHP/pull/41),
  [#42](https://github.com/kekefreedog/CrazyPHP/pull/42)).
- CI adds CodeQL, PHPStan level 3 and HTTP regression tests for error responses,
  headers and cookies ([#40](https://github.com/kekefreedog/CrazyPHP/pull/40),
  [#44](https://github.com/kekefreedog/CrazyPHP/pull/44)).
- [GitHub release assets](https://github.com/kekefreedog/CrazyPHP/releases/tag/v1.4.0)
  include signed provenance, checksums and two CycloneDX dependency reports.
  Follow the [verification instructions](CONTRIBUTING.md#verify-a-release)
  before using the archive ([#46](https://github.com/kekefreedog/CrazyPHP/pull/46)).
- Generated Docker stacks and the CLI now pin image digests for PHP 8.3,
  8.4 and 8.5. Existing stacks need a [manual image update](docs/Docker/InstallDocker.md#image-updates).
- Dependabot checks package, workflow and Docker dependencies weekly.
  Release version updates now go through [pull requests](CONTRIBUTING.md#prepare-a-release).
- Password generation now uses cryptographically secure randomness for both
  character selection and shuffling. HTTP and HTTPS validators require an
  absolute URL with the matching scheme and no embedded credentials.
  `Validate::isClean()` now checks simple labels containing Unicode letters,
  combining marks, numbers and spaces. Use context-specific escaping for output.
- Pass plain text to `Structure::setTitle()`. It escapes HTML characters.
  Use a field name or an ordered list such as `["name", "-id"]` for SQL
  sorting. Associative sort maps now produce a validation error.
- File removal helpers reject empty, filesystem and symlink roots. Use a
  dedicated directory as the removal root.
- New Docker stacks set stricter [PHP session defaults](docs/Docker/InstallDocker.md#php-sessions).
  Existing configurations require a manual update.

### Features and dependencies

- PostgreSQL models now work through the model facade and API v2. Enable
  `pdo_pgsql` and follow the [PostgreSQL setup guide](docs/Model/Postgresql.md)
  to configure a connection.
- Composer now requires Symfony Routing 7.4.27 or later in 7.x, Symfony YAML
  6.4.50 or later in 6.x and phpdotenv 5.8.1 or later in 5.x. Refresh locked
  dependencies when upgrading. The framework's frontend tests use Handlebars
  4.7.10 or later in 4.x.
- The npm package now declares MPL-2.0 for the TypeScript code, matching the
  PHP package. See the [license](LICENSE) and [security reporting instructions](SECURITY.md).

## [1.3.0](https://github.com/kekefreedog/CrazyPHP/compare/v1.2.0...v1.3.0)

- The [frontend State API](docs/Src/State.md) now uses Zustand Vanilla.
  Existing imports stay the same. Refresh npm dependencies and rebuild the
  frontend. Subscribers no longer receive notifications for equal writes.
- A mode-specific API format now takes precedence over the request's `Accept`
  header. If clients need to negotiate JSON or MessagePack, configure a single
  default format instead. See [response formats](docs/Api/SchemaApiResponse.md).

## [1.2.0](https://github.com/kekefreedog/CrazyPHP/compare/v1.1.1...v1.2.0)

- Added optional [Redis caching](docs/Src/Cache.md). Install the PHP Redis
  extension and select the Redis driver to use it. Existing cache defaults remain.
- Forms can [remember selected fields](docs/Src/FormPersistence.md) between
  visits. Enable persistence only for fields appropriate for browser storage.
- API responses support HTTP gzip compression. Clients that automatically
  decode gzip should pass the decoded body directly to their JSON or
  MessagePack parser.

## [1.1.1](https://github.com/kekefreedog/CrazyPHP/compare/v1.1.0...v1.1.1)

- Fixed navigation to named routes so the browser origin, query and fragment
  survive page changes. Check redirects and deep links after upgrading.
- Dependent form fields now ignore late results from an earlier selection
  and preserve disabled defaults when loading an existing record.

See [GitHub Releases](https://github.com/kekefreedog/CrazyPHP/releases) for earlier versions.
