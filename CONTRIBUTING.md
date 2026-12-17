# Contributing to CrazyPHP

For suspected vulnerabilities, follow the [private reporting procedure](SECURITY.md).

## Report bugs and suggest features

Search the [issue tracker](https://github.com/kekefreedog/CrazyPHP/issues)
for an existing report. If none matches, open an issue. For a bug, include the
CrazyPHP version, runtime versions, minimal reproduction, expected behavior and
actual result. Remove credentials and private data. For a feature, describe the
use case and show how you would use the proposed API.

## Set up the framework

Fork [CrazyPHP](https://github.com/kekefreedog/CrazyPHP), clone your fork and
create a branch from `main`. Work in the framework root. PHP 8.5, Composer 2
and Node.js 24 with npm are a suitable local setup.

```sh
composer install
npm install
composer test
TZ=UTC npm test
```

For a focused check, pass a test file to the relevant runner.

```sh
php vendor/bin/phpunit tests/Library/State/PageTest.php
node --import tsx --test tests/Front/Library/Crazycomponent2.test.ts
```

## Prepare a pull request

1. Keep changes focused. Follow the style of nearby files and the
   [comment header guide](docs/Src/CommentHeaders.md).
2. Update the source in `src/` and any affected project templates in `resources/`.
   Include automated tests under `tests/` for new features and regression tests
   for bug fixes. Update the documentation for public changes.
3. Run the relevant suites. For changes to project generation or Docker setup,
   run `CRAZY_E2E_STRATEGY=default composer test:e2e` with Docker running.
   Use disposable databases for optional integration tests.
4. Open a pull request against `main`. Link any related issue, explain the
   behavior change and list tests run, skipped checks and migration steps.

## Prepare a release

Before tagging a release, review the Testing and Security workflow results for
the exact commit being released. If needed, run Security manually on the release
branch. Investigate warnings and resolve confirmed security findings before
publishing. Keep sensitive details in the [private reporting process](SECURITY.md).

Summarize user-facing changes and upgrade steps in [CHANGELOG.md](CHANGELOG.md).
Include the identifiers of publicly disclosed vulnerabilities fixed by the
release, where assigned. Copy the version's summary into the GitHub release
notes and link to the comparison with the previous tag.

## Coverage and security checks

| Command                        | What it checks                                                                                                                                 |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| `composer test:coverage`       | PHP library tests against PHP files in `src/`. Requires PCOV or Xdebug with `XDEBUG_MODE=coverage`. Writes `.cache/coverage/php/clover.xml`.   |
| `TZ=UTC npm run test:coverage` | Node.js coverage for TypeScript files loaded by the tests under `src/Front/`. Unloaded files are omitted. Writes `.cache/coverage/front.info`. |
| `composer audit --locked`      | Known advisories for the local Composer lockfile.                                                                                              |
| `npm audit`                    | Known advisories for the local npm dependency tree.                                                                                            |

The [Testing workflow](.github/workflows/testing.yml) uploads the two coverage
reports as separate artifacts. The [Security workflow](.github/workflows/security.yml)
checks pull requests, pushes to `main` and a weekly schedule. It resolves
dependencies afresh because the library ignores both lockfiles. It also runs
Semgrep's `p/ci` rules on `src`, `bin` and `resources`, failing on error-level
findings. Run the same scan locally with Semgrep installed.

```sh
semgrep scan --config p/ci --metrics=off --disable-version-check --severity ERROR --error src bin resources
```
