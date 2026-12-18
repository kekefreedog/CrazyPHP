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
composer analyse
composer test
composer test:owasp
TZ=UTC npm test
```

For a focused check, pass a test file to the relevant runner.

```sh
php vendor/bin/phpunit tests/Library/State/PageTest.php
node --import tsx --test tests/Front/Library/Crazycomponent2.test.ts
```

Run `node --import tsx --test tests/Front/Package.test.ts` to check the library's
browser imports. The test bundles the public TypeScript entry in memory and
checks the package names against `dependencies`, `optionalDependencies` and
`peerDependencies`. Keep test and build tools in `devDependencies`. Generated
apps can keep their frontend build packages in `devDependencies` because
they serve compiled assets from `public/dist`.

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

Before tagging a release, review the Testing, Security, Secret detection and
Release artifacts workflow results for the exact commit being released.
If needed, run Security and Release artifacts manually on the release
branch. Investigate warnings and resolve confirmed security findings before
publishing. Keep sensitive details in the [private reporting process](SECURITY.md).

Summarize user-facing changes and upgrade steps in [CHANGELOG.md](CHANGELOG.md).
Include the identifiers of publicly disclosed vulnerabilities fixed by the
release, where assigned. Copy the version's summary into the GitHub release
notes and link to the comparison with the previous tag.

After publication, the [release workflow](.github/workflows/publishing.yml)
opens a pull request from `automation/release-<version>` into `main` if either
package manifest needs updating. It accepts tags such as `v1.3.0` and
`1.4.0-rc.1`. The pull request only affects future commits. To include a new
version in the tag itself, update both manifests in a reviewed PR before tagging.

Keep GitHub Actions allowed to create pull requests in **Settings → Actions →
General**. The workflow uses the repository token. If GitHub asks for
[workflow approval](https://docs.github.com/en/actions/using-workflows/triggering-a-workflow),
inspect the two manifest changes and choose **Approve workflows to run**.
Wait for the checks before merging. A retry reuses an open PR or a matching
branch. Investigate conflicting branch contents before retrying.

The [Release artifacts workflow](.github/workflows/release-artifacts.yml) builds
unsigned previews on pull requests and manual runs. Publishing a GitHub release
or prerelease runs the build against the tagged commit. A separate job signs
the results with [GitHub artifact attestations](https://docs.github.com/en/actions/how-tos/secure-your-work/use-artifact-attestations/use-artifact-attestations),
verifies them and attaches seven files to the release. Check that the job
succeeds before announcing the release. If an upload is interrupted, review
any existing assets before retrying. The workflow refuses to overwrite them.

The source archive contains tracked files from the tag. The two CycloneDX
software bills of materials (SBOMs) describe runtime dependencies resolved
at build time for Composer and npm. CrazyPHP ships without lockfiles, so an
application may resolve different versions. The SBOMs use the release version
even when the version update PR is still pending.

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

## Review dependency updates

[Dependabot](.github/dependabot.yml) checks Composer, npm, GitHub Actions,
Dockerfiles and the [Compose image catalog](resources/Docker/server/docker-compose.yml)
weekly. Composer, npm and GitHub Actions each group minor and patch updates
and propose major upgrades individually. Dockerfiles and Compose have separate
groups for eligible image updates. Docker major and minor migrations remain
manual. These groups apply to version updates only.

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
| `npm audit`                    | Known advisories for the local npm dependency tree.                                                                                            |

### Static analysis

Run `composer analyse` from the framework root. The [PHPStan configuration](phpstan.neon)
checks `src/` and the seven CLI entrypoints at level 3 for PHP 8.3 through 8.5.
The [baseline](phpstan-baseline.neon) records existing diagnostics by file,
message, identifier and count. Fix new findings before merging. When a fix
removes a recorded finding, reduce its count or delete its entry and rerun
the command. Review baseline changes separately from the code they cover.

The [CodeQL workflow](.github/workflows/codeql.yml) analyzes JavaScript and
TypeScript together and GitHub Actions separately. Review the pull request
checks and [code scanning alerts](https://github.com/kekefreedog/CrazyPHP/security/code-scanning).
Both CodeQL and PHPStan run on pull requests, pushes to `main` and weekly.

### Coverage and other scans

The [Testing workflow](.github/workflows/testing.yml) uploads the two coverage
reports as separate artifacts. The [Security workflow](.github/workflows/security.yml)
checks pull requests, pushes to `main` and a weekly schedule. It resolves
dependencies afresh because the library ignores both lockfiles. It also runs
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

Maintainers can configure a [branch ruleset](https://github.com/kekefreedog/CrazyPHP/settings/rules)
for `main` after the checks have run.

- Block force pushes and branch deletion. Keep default workflow permissions
  read-only and review who has write access.
- Require pull requests for changes to `main`, including version updates.
  Add required reviewer approvals when an independent reviewer is available.
- Require the successful `Gitleaks`, `dependencies`, `semgrep`, `phpunit` and
  both `front` matrix checks using their names from a pull request.
  Scorecard runs on the default branch, so leave it out of PR requirements.
