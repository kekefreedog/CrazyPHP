# Contributing to CrazyPHP

For suspected vulnerabilities, follow the [private reporting procedure](SECURITY.md).

Every update to `main` goes through a pull request, including documentation,
dependency and version changes. Start with an [issue](#report-bugs-and-suggest-features),
create a [branch](#set-up-the-framework), [test the change](#what-to-test),
then [open a PR](#prepare-a-pull-request) for [review and approval](#review-and-approval).

## Maintainers and contributors

[@kekefreedog](https://github.com/kekefreedog) is the sole maintainer with
repository administration, release and package publishing access. The maintainer
manages access and CI settings, reviews and merges pull requests, verifies
releases and handles private reports and coordinated disclosure. Update this
list whenever privileged access changes.

Contributors propose changes in issues, submit tested pull requests and
respond to review. Only submit material you have the right to contribute under
the [MPL-2.0](LICENSE). This applies to every commit submitted through GitHub
under [section D.6 of GitHub's terms](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service#6-contributions-under-repository-license).

## Report bugs and suggest features

Search the [issue tracker](https://github.com/kekefreedog/CrazyPHP/issues)
for an existing report. If none matches, [open an issue](https://github.com/kekefreedog/CrazyPHP/issues/new).
For a bug, include the
CrazyPHP version, runtime versions, minimal reproduction, expected behavior and
actual result. Remove credentials and private data. For a feature, describe the
use case and show how you would use the proposed API. For other changes,
describe the problem and how a reviewer can verify the result. Record
the expected behavior in the issue before implementing it.

From the framework checkout, run `./bin/CrazyDev` and choose **Start a new idea**
to create an issue, branch and draft PR together. In an interactive terminal,
use Left and Right to edit the **Subject** or Ctrl+A and Ctrl+E to jump to
the start and end. Press Enter once to accept the title or Escape to cancel.
Press Enter twice to finish the description. Review both before publishing.

## Set up the framework

Clone [CrazyPHP](https://github.com/kekefreedog/CrazyPHP) if you have write
access. Otherwise, fork the repository and clone your fork. Start with a
clean working tree and create one branch per change from the latest upstream
`main`. Replace `123` and the short description with your issue number and topic.

```sh
git status --short
git fetch https://github.com/kekefreedog/CrazyPHP.git main
git switch -c fix/123-preserve-saved-values FETCH_HEAD
```

Use a descriptive name such as `feature/123-export-csv` or
`docs/123-update-quick-start` for other changes. Run the following commands
from the framework root with PHP 8.5, Composer 2 and Node.js 24 with npm.

```sh
composer install
npm ci --ignore-scripts
composer analyse
composer test
composer test:owasp
TZ=UTC npm test
```

## What to test

Put each test beside the tests for the affected module. Exercise the public
API and assert what a caller sees, including any changes to stored data.

| Change | Tests to include in the same PR |
|---|---|
| New feature | Show a typical successful call, a boundary or empty input, and the expected behavior for invalid input where applicable. Check existing defaults when the feature is optional. |
| Bug fix | Reproduce the smallest failing case **before** editing the implementation. Confirm it fails for the reported reason. Keep that test, run it again after the fix and add a nearby case that already worked. |
| Refactor | Run the existing tests. If the behavior is undocumented by tests, capture it before restructuring the code. |
| Documentation only | Check links, anchors and example commands. Preview the rendered Markdown and explain what you verified in the PR. |

For example, the [schema tests](tests/Library/Model/SchemaTest.php) check that
`skipAttributes` filters multiple rows and that the next call still returns
all fields. The [browser tests](tests/Front/Library/BrowserRuntime.test.ts)
check that applying a default preserves saved values of `false`, `0` and `""`.
Run either file while developing.

```sh
php vendor/bin/phpunit tests/Library/Model/SchemaTest.php
TZ=UTC node --import tsx --test tests/Front/Library/BrowserRuntime.test.ts
```

Before opening the PR, run the checks for every layer you changed.

| Affected area | Checks |
|---|---|
| PHP or CLI | Add PHPUnit cases under `tests/` alongside the corresponding suite. Run `composer analyse` and `composer test`. |
| TypeScript or browser | Add a `*.test.ts` file or extend a suite under `tests/Front/`. Run `TZ=UTC npm test`. For UI changes, assert the rendered result and relevant events. |
| HTTP or shared behavior | Check the status, headers and body in [HTTP tests](#owasp-http-checks) with `composer test:owasp`. Run both PHP and browser tests when a response contract changes. |
| Database or cache | Check reads, writes and cleanup against disposable services. See [SQL setup](#sql-integration-tests). Use isolated test keys and keep application data untouched. |
| Project generation or Docker | Run `CRAZY_E2E_STRATEGY=default composer test:e2e` with Docker running. Check the [generated project](#project-creation-coverage) for the affected configuration. |

Use deterministic fixtures. Restore environment variables, DOM state and
temporary files after each test. Report any skipped tests and their missing
prerequisites. Check the [coverage report](#coverage-on-codecov) for the
changed paths, especially new files that the suite might never load.

Run `node --import tsx --test tests/Front/Package.test.ts` to check the library's
browser imports. The test bundles the public TypeScript entry in memory and
checks the package names against `dependencies`, `optionalDependencies` and
`peerDependencies`. Keep test and build tools in `devDependencies`. Generated
apps can keep their frontend build packages in `devDependencies` because
they serve compiled assets from `public/dist`.

### Replay a generated test case

The [frontend property tests](tests/Front/Library/Utility/Properties.test.ts)
run with `npm test` and the Node.js 20 and 24 CI jobs. Each test uses
[fast-check](https://fast-check.dev/) to generate 200 examples. One checks
that MessagePack preserves page data with and without gzip. The other checks
batch sizes, order and the original input when splitting arrays.

On failure, fast-check reports a seed and a reduced example. Replace the
sample seed below with the reported value and rerun on the same commit
with the locked dependencies installed.

```sh
FC_SEED=20261219 node --import tsx --test tests/Front/Library/Utility/Properties.test.ts
```

Omit `FC_SEED` to generate fresh examples. When fixing a regression, add
the reduced example to the corresponding utility's unit tests.

## Build from source

The PHP library loads through Composer's PSR-4 autoloader. The frontend ships
as TypeScript. After the setup above, run `npm pack --dry-run --ignore-scripts`
to inspect the frontend package. There is no root application bundle to build.

To try this checkout in an application, copy the
[Composer path configuration](docs/Misc/CrazyDevelopment.md) into a separate
empty directory, adjust the checkout path and run `composer install`. Then run
`php vendor/kzarshenas/crazyphp/bin/CrazyCommand new project` and choose
Application with Vite or Webpack. The [generator](docs/NewProject.md)
installs dependencies and runs the first build.
In the application root, use `php vendor/kzarshenas/crazyphp/bin/CrazyFront run build`
to rebuild `public/dist` after changing TypeScript or Handlebars templates.
Backend-only projects skip this step.

To reproduce the unsigned release build, use a clean checkout on Linux with
Git, Bash, PHP 8.5, Composer 2, Node.js 24, npm 11, jq, tar, gzip and GNU
coreutils. Run these commands from the framework root with network access.

```sh
output="$(mktemp -d)/release"
bash .github/workflows/scripts/build-release.sh "$output"
(cd "$output" && sha256sum --check SHA256SUMS)
```

The [build script](.github/workflows/scripts/build-release.sh) archives the
committed tree at `HEAD` and creates two CycloneDX reports in the output
directory. It installs its Composer report generator in a temporary directory.
To check a tagged build, check out that tag and set `RELEASE_TAG` to its name
when running the script. The build verifies both manifests and the npm
lockfile against the release version. Only the publication job signs files.

## Prepare a pull request

Keep the change focused. Follow the [comment header guide](docs/Src/CommentHeaders.md)
and update affected templates in `resources/` and public documentation.
For new features or breaking changes, update the [security assessment](docs/Security.md)
with the actors, data flows and safeguards a reviewer should verify.

Stage only the files for this issue. For example, a change to saved browser
preferences might include these two files.

```sh
git add -- src/Front/Library/Crazystate.ts tests/Front/Library/BrowserRuntime.test.ts
git diff --cached --check
git diff --cached
git commit -m "Preserve saved preferences when applying defaults"
git push -u origin HEAD
```

1. Open a [new pull request](https://github.com/kekefreedog/CrazyPHP/compare)
   from the pushed branch to `kekefreedog/CrazyPHP` on `main`. Select **compare
   across forks** if needed.
2. Fill in the [PR template](.github/pull_request_template.md). Use
   [`Closes #123`](https://docs.github.com/en/issues/tracking-your-work-with-issues/using-issues/linking-a-pull-request-to-an-issue)
   for a completed issue or `Part of #123` if more work remains. Include
   test results, skipped checks and any migration steps.
3. Mark the PR ready for review when the change is complete. For a failed
   check, inspect its log, fix the cause and push to the same branch.

## Review and approval

In `./bin/CrazyDev`, **Save** keeps you on the issue branch. **Finish**
saves your work, prints the PR link and returns to `main`. Use the link
to review checks, mark a draft ready and merge on GitHub.

- **Workflow permission.** If GitHub asks to run workflows, the maintainer
  inspects the proposed changes before allowing CI to run. This grants
  permission to run checks only.
- **Code review.** For a contributor PR, request review from
  [@kekefreedog](https://github.com/kekefreedog). The reviewer checks
  **Files changed**, the regression or feature tests and the CI results,
  then uses **Review changes** to approve or request changes. Address feedback
  on the same branch and request another review after revisions.
- **Sole maintainer.** [GitHub prevents authors from approving their own PRs](https://docs.github.com/en/pull-requests/reference/pull-request-reviews).
  The current ruleset allows a merge without a second reviewer. For your own
  PR, review the final diff and record the checks and merge decision in the PR.
  Request an independent review when another reviewer is available.
- **Delegated work.** If someone else prepares the branch or opens the PR
  on your behalf, specify who may merge it. When asked to wait for approval,
  leave the PR open until the maintainer explicitly approves the final changes.
- **Merge.** The maintainer verifies the [required checks](#repository-protections)
  on the latest commit, resolves outstanding feedback and merges through GitHub.
  If the commit changes, repeat the review and checks. Confirm the
  [workflows on `main`](https://github.com/kekefreedog/CrazyPHP/actions)
  pass and check that the issue closed or records the remaining work.

## Prepare a release

Before tagging a release, review the Testing, Security, Secret detection and
Release artifacts workflow results for the exact commit being released.
If needed, run Security and Release artifacts manually on the release
branch. Investigate warnings and resolve confirmed security findings before
publishing. Keep sensitive details in the [private reporting process](SECURITY.md).

Check the [security assessment](docs/Security.md) against the release
candidate. Assign a unique version tag. Summarize functional and security
changes and upgrade steps under that version in [CHANGELOG.md](CHANGELOG.md).
Include the identifiers of publicly disclosed vulnerabilities fixed by the
release, where assigned. Copy the summary into the GitHub release notes
and link to the comparison with the previous tag.

### Prepare the version before tagging

1. In GitHub Actions, choose [Prepare release](.github/workflows/publishing.yml)
   and **Run workflow** on `main`. Enter the planned tag, for example `v1.4.1`.
   The workflow strips the optional `v` and proposes `1.4.1` in `composer.json`,
   `package.json` and both root version fields in `package-lock.json` on
   `automation/release-1.4.1`. It refuses an existing tag. If all three files
   already match, no PR is needed.
2. Check that only the project versions changed, approve runs if prompted and merge
   after all checks pass. The release preview checks all three files against the
   version in the preparation branch name.
3. Check out the merged commit and run
   `php .github/workflows/scripts/update-versions.php v1.4.1 --check` with
   your planned tag. This checks all project versions without writing files.
4. Create that tag on the verified commit and publish the GitHub release.
   Verify the signed assets and confirm the new version appears on
   [Packagist](https://packagist.org/packages/kzarshenas/crazyphp).

Composer skips a tag when the version inside its `composer.json` disagrees
with it. Updating `main` later cannot repair an existing tag. If a mismatch
has already been published, prepare a new version and leave the old tag intact.

Keep GitHub Actions allowed to create pull requests in **Settings → Actions →
General**. The workflow uses the repository token. If GitHub asks for
[workflow approval](https://docs.github.com/en/actions/using-workflows/triggering-a-workflow),
inspect both manifests and the lockfile, then choose **Approve workflows to run**.
Wait for the checks before merging. A retry reuses an open PR or a matching
branch. Investigate conflicting branch contents before retrying.

The [Release artifacts workflow](.github/workflows/release-artifacts.yml) builds
unsigned previews on pull requests and manual runs. Publishing a GitHub release
or prerelease runs the build against the tagged commit. A separate job signs
the results with [GitHub artifact attestations](https://docs.github.com/en/actions/how-tos/secure-your-work/use-artifact-attestations/use-artifact-attestations),
verifies them and attaches the files to the release. Check that the job
succeeds before announcing the release. If an upload is interrupted, review
any existing assets before retrying. The workflow refuses to overwrite them.

The source archive contains tracked files from the tag. The Composer CycloneDX
report describes runtime dependencies resolved at build time. The npm report
uses the archived lockfile offline and includes runtime peers and optional
packages across platforms. Applications resolve their own dependency versions.
A mismatch between the project versions and the release tag stops the build
before signing or upload.

## Verify a release

Use [GitHub CLI](https://cli.github.com/manual/gh_attestation_verify) and
`sha256sum` in Bash. Choose a release with signed assets and set `tag` to its
exact tag name. The signatures cover `crazyphp-source.tar.gz`, the checksums
and both reports. GitHub's automatic source downloads and registry packages
are outside their scope.

```bash
(
  set -e
  repo=kekefreedog/CrazyPHP
  tag=vX.Y.Z
  mkdir "crazyphp-$tag"
  cd "crazyphp-$tag"
  gh release download "$tag" --repo "$repo" --pattern 'crazyphp-source.tar.gz' \
    --pattern SHA256SUMS --pattern '*.cdx.json' --pattern provenance.json --pattern '*.attestation.json'
  commit=$(gh api "repos/$repo/commits/refs/tags/$tag" --jq .sha)
  policy=(--repo "$repo" --source-ref "refs/tags/$tag" --source-digest "$commit"
    --signer-workflow "$repo/.github/workflows/release-artifacts.yml" --deny-self-hosted-runners)
  for file in crazyphp-source.tar.gz SHA256SUMS composer.cdx.json npm.cdx.json; do
    gh attestation verify "$file" "${policy[@]}" --bundle provenance.json
  done
  sha256sum --check SHA256SUMS
  for ecosystem in composer npm; do
    gh attestation verify crazyphp-source.tar.gz "${policy[@]}" \
      --predicate-type https://cyclonedx.org/bom --bundle "$ecosystem.attestation.json"
  done
)
```

Only use the archive if every verification succeeds.

### Verify the in-toto export

Releases that include `crazyphp-source.tar.gz.intoto.jsonl` also provide the
signed SLSA provenance as a single [in-toto JSON Lines record](https://github.com/in-toto/attestation/blob/main/spec/v1/bundle.md).
The full `provenance.json` bundle contains the certificate and transparency
log evidence used by GitHub CLI. Verify that bundle first using the commands
above. In the directory containing the verified files, download the export
for the same tag and compare it with the signed envelope using `jq`.

```bash
tag=vX.Y.Z
file=crazyphp-source.tar.gz.intoto.jsonl
gh release download "$tag" --repo kekefreedog/CrazyPHP --pattern "$file" &&
  jq -es --slurpfile signed provenance.json '. == [$signed[0].dsseEnvelope]' "$file"
```

The comparison must print `true` and exit successfully. Earlier releases such
as v1.4.2 include the full bundle and can be verified without this export.

## Select and track dependencies

Before adding a dependency, explain the use case and compare it with existing
libraries. Check the upstream maintenance history, license, security advisories,
supported PHP or Node versions and additional runtime dependencies. Choose a
compatible version range, identify the code that uses it and test that path.

- Use Composer for PHP and npm for TypeScript. Declare runtime requirements
  in [composer.json](composer.json) or [package.json](package.json), keeping
  test and analysis tools in development dependencies.
- Generated apps install CrazyPHP through Composer. The [generator](src/Model/App/Create.php)
  uses [a local npm reference](src/Library/File/Package.php) to
  `file:./vendor/kzarshenas/crazyphp`. Review the generated manifests and
  [bundler package lists](resources/Yml/Package.yml) separately when changing
  templates. Test the generated build with its development dependencies installed.
- The framework tracks [package-lock.json](package-lock.json) for its own
  tests, audits and release reports. Applications should retain their own
  lockfiles and audit the versions they deploy.

## Review dependency updates

[Dependabot](.github/dependabot.yml) checks Composer, npm, GitHub Actions,
Dockerfiles and the [Compose image catalog](resources/Docker/server/docker-compose.yml)
weekly. Composer, npm and GitHub Actions each group minor and patch updates
and propose major upgrades individually. Dockerfiles and Compose have separate
groups for eligible image updates. Docker major and minor migrations remain
manual. These groups apply to version updates only.

For npm dependency changes, update the lockfile with npm 11 using
`npm install --package-lock-only --ignore-scripts`. Review the resolved
versions, registry URLs and integrity hashes. Commit the lockfile alongside
any manifest changes. Run `npm ci --ignore-scripts`, `TZ=UTC npm test` and
`npm audit --package-lock-only` before submitting the change.

Review the upstream changes and test the affected runtime before merging. When changing
an image tag or digest, verify the registry index supports Linux on both amd64
and arm64. Keep the supported PHP versions in the CLI and server templates
aligned with the project wizard.

Run `docker compose -f resources/Docker/server/docker-compose.yml config --quiet`
to check the catalog syntax. Use the generated application for runtime checks.
Run `CRAZY_E2E_STRATEGY=default composer test:e2e` and test other affected server
or database combinations when reviewing image updates.

## Coverage and security checks

| Command                        | What it checks                                                                                                                                 |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| `composer test:coverage`       | PHP library tests against PHP files in `src/`. Requires PCOV or Xdebug with `XDEBUG_MODE=coverage`. Writes `.cache/coverage/php/clover.xml`.   |
| `TZ=UTC npm run test:coverage` | Node.js coverage for TypeScript files loaded by the tests under `src/Front/`. Unloaded files are omitted. Writes `.cache/coverage/front.info`. |
| `composer audit --locked`      | Known advisories for the local Composer lockfile.                                                                                              |
| `npm audit --package-lock-only` | Known advisories for the locked npm dependency tree.                                                                                           |

### CLI coverage

When PHPUnit uses PCOV, the CLI bootstrap tests collect coverage for the
framework code in `src/` that the application commands run in temporary
projects. The test runner imports those lines before deleting each project.
Ordinary test runs and other coverage drivers run the same commands
without this extra collection.
If you load PCOV through a custom ini file, include its directory in
`PHP_INI_SCAN_DIR` so the child interpreters load the extension too.

Run `php vendor/bin/phpunit tests/Library/Cli/CrazyDevTest.php` to test
`bin/CrazyDev` with a disposable Git repository and a local remote. The tests
simulate GitHub, Composer and npm. The title editing tests require `stty`
and PHP's `proc_open` pseudo-terminal support. The standalone command runs
outside the application bootstrap and PHP coverage remains scoped to `src/`.

### SQL integration tests

The PHP coverage job starts disposable MariaDB 11.4 and PostgreSQL 16
services. Both the MySQL and MariaDB drivers run against MariaDB. The
job checks the PHPUnit report for missing or skipped SQL tests. Their
coverage is part of the existing PHP Clover report. The framework uses
FluentPDO as a development dependency to test SQL writes. Generated
applications keep their existing database-specific dependencies.

Locally, the SQL tests skip by default. To run them, install `pdo_mysql`
and `pdo_pgsql` and point the following variables at **disposable test
servers only**. Never use application databases.

- Set `CRAZY_SQL_TEST_DSN` (for example `mysql:host=127.0.0.1;port=3306`),
  `CRAZY_SQL_TEST_USER` and `CRAZY_SQL_TEST_PASSWORD`. Each test creates
  and drops a randomly named database.
- Set `CRAZY_PG_TEST_HOST`, `CRAZY_PG_TEST_PORT`, `CRAZY_PG_TEST_DATABASE`,
  `CRAZY_PG_TEST_USER` and `CRAZY_PG_TEST_PASSWORD`. The user must be able
  to create schemas. Each test rolls back its transaction.

Run both suites with the variables exported in your shell.

```sh
php vendor/bin/phpunit --fail-on-skipped --fail-on-empty-test-suite \
  tests/Library/Database/SqlFilterIntegrationTest.php \
  tests/Library/Database/PostgresqlIntegrationTest.php
```

### Static analysis

Run `composer analyse` from the framework root. The [PHPStan configuration](phpstan.neon)
checks `src/`, the seven application commands and `bin/CrazyDev` at level 3
for PHP 8.3 through 8.5.
The [baseline](phpstan-baseline.neon) records existing diagnostics by file,
message, identifier and count. Fix new findings before merging. When a fix
removes a recorded finding, reduce its count or delete its entry and rerun
the command. Review baseline changes separately from the code they cover.

The [CodeQL workflow](.github/workflows/codeql.yml) analyzes JavaScript and
TypeScript together and GitHub Actions separately. Review the pull request
checks and [code scanning alerts](https://github.com/kekefreedog/CrazyPHP/security/code-scanning).
Both CodeQL and PHPStan run on pull requests, pushes to `main` and weekly.

### Project creation coverage

The [Testing workflow](.github/workflows/testing.yml) saves the library Clover
and frontend LCOV reports as `php-coverage` and `frontend-coverage`. Pushes
to `main` and internal pull requests also run the default project through
the `created` phase. This generates an application and builds its frontend
without starting a Docker stack. GitHub saves the resulting Clover report
as `e2e-coverage`.

To reproduce the creation check, enable PCOV in the PHP CLI configuration
so both PHPUnit and the PHP processes it starts load the extension. Use
PHP 8.5, Composer, Node.js, npm, curl and the Docker CLI.

```sh
CRAZY_E2E_STRATEGY=default CRAZY_E2E_PHASE=created composer test:e2e -- \
  --fail-on-empty-test-suite --fail-on-phpunit-warning --coverage-clover .cache/coverage/e2e.xml
```

The [E2E workflow](.github/workflows/e2e.yml) uses the `each` strategy and
starts Docker stacks on releases and manual runs. Its separate GitHub
artifact includes the Docker generator. Check the PHPUnit summary for
scenarios skipped because of missing database extensions.

Each generator runs in its own PHP process. With PCOV active, the test
imports the executed lines into the current PHPUnit scenario before cleanup.
The report covers the framework's PHP code on the host. It excludes PHP
executed inside containers and JavaScript executed by the generated app.

### Coverage on Codecov

The full PHP 8.3 suite runs with SQL integration tests. A second job runs
selected tests on PHP 8.5 without the MongoDB and Redis extensions. It checks
the optional driver paths, CLI menu labels and native multipart parsing.

After the tests pass, a separate job uses GitHub OIDC to send all four
reports from the Testing workflow and the corresponding
commit metadata to [Codecov](https://app.codecov.io/gh/kekefreedog/CrazyPHP/tree/main)
on pushes to `main` and internal pull requests. Fork and Dependabot pull
requests retain the PHP and frontend reports on GitHub and skip both
the creation scenario and the upload.

The README badge shows combined coverage on `main`. The TypeScript report
includes only files loaded by the tests. For a pull request, check its
own commit on Codecov or download the artifacts from the workflow run.

### Other scans

The [Security workflow](.github/workflows/security.yml)
checks pull requests, pushes to `main` and a weekly schedule. It audits
a fresh Composer resolution and the committed npm lockfile. It also runs
Semgrep's `p/ci` rules on `src`, `bin` and `resources`, failing on error-level
findings. Run the same scan locally with Semgrep installed.

```sh
semgrep scan --config p/ci --metrics=off --disable-version-check --severity ERROR --error src bin resources
```

### OWASP HTTP checks

Run `composer test:owasp` from the framework root after `composer install`.
The [Security workflow](.github/workflows/security.yml) runs the same command
on pull requests, pushes to `main`, the weekly schedule and manual runs.
The job fails on missing or skipped tests, warnings, risky tests and failed
assertions.

The [HTTP tests](tests/Security/OwaspHttpTest.php) start a temporary PHP
server on an OS-assigned port at `127.0.0.1` for each case. PHP CLI needs
the cURL extension, permission to run `proc_open` and access to loopback.
No application credentials, Docker stack or external target are required.

| OWASP guidance | What CrazyPHP tests over HTTP |
|---|---|
| [Error handling](https://cheatsheetseries.owasp.org/cheatsheets/Error_Handling_Cheat_Sheet.html) | Verify the public status and exact error body for JSON, YAML, MessagePack, SPA state and plain-text fallback responses. Keep the synthetic diagnostic out of headers and bodies. |
| [REST security](https://cheatsheetseries.owasp.org/cheatsheets/REST_Security_Cheat_Sheet.html#security-headers) | Check the error media type, `Cache-Control: private, no-store` and `X-Content-Type-Options: nosniff`. |
| [Session management](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html#cookies) | Verify a sample `__Host-` cookie with explicit `Secure` and `SameSite=Strict`, default `HttpOnly`, root path and no domain. |

These checks cover the framework response emitters. Applications still need
to configure their own cookies and test authentication, authorization, TLS
and reverse proxy behavior in their deployment. The suite does not certify
OWASP compliance.

### Secret detection

The [Gitleaks workflow](.github/workflows/gitleaks.yml) scans the checkout and
all fetched commits, including merge changes, on pushes, pull requests and
weekly runs. Findings fail the job. With [Gitleaks](https://github.com/gitleaks/gitleaks)
installed, run the history check from a full clone and check staged changes
before committing.

```sh
gitleaks git --log-opts="--all --diff-merges=first-parent HEAD" --redact=100 --ignore-gitleaks-allow .
gitleaks git --staged --redact=100 --ignore-gitleaks-allow .
```

If a credential was committed, follow the [rotation procedure](SECURITY.md#if-a-credential-is-exposed).

### Repository protections

The [Scorecard workflow](.github/workflows/scorecard.yml) publishes the
[latest assessment](https://scorecard.dev/viewer/?uri=github.com/kekefreedog/CrazyPHP)
on pushes to `main`, branch protection changes and weekly runs. Review each
finding against the linked commit. Update action pins using the full commit
SHA of the reviewed release and keep its version comment in sync.

The [rules for main](https://github.com/kekefreedog/CrazyPHP/rules) block
force pushes and branch deletion and require pull requests with 12 checks.

| Area | Required check names |
|---|---|
| Tests | `phpunit`, `front (20)`, `front (24)`, `OWASP HTTP checks` |
| Analysis | `Gitleaks`, `dependencies`, `semgrep`, `phpstan` |
| CodeQL | `CodeQL (actions)`, `CodeQL (javascript-typescript)`, `CodeQL` |
| Release preview | `Build source and CycloneDX reports` |

Review additional results such as Codecov when available. Keep default workflow
permissions read-only and review write access regularly. When renaming jobs
or changing a matrix, update the ruleset and this list together.
