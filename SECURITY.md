# Reporting a vulnerability

Email [kevin.zarshenas@gmail.com](mailto:kevin.zarshenas@gmail.com) with the subject
`[CrazyPHP security]` and a short description. Use this address for the
`kzarshenas/crazyphp` Composer package, the `crazyphp` npm package and generated
project templates.

Please keep details out of public issues, discussions and pull requests while
the report is under review. If you are unsure whether a bug has security
implications, email it privately first.

## What to include

- The affected package, version or commit and relevant PHP or Node.js version.
- The affected feature, configuration and permissions needed to reproduce the issue.
- Minimal steps to reproduce it in a test project you control, the expected
  behavior and the observed impact.
- Any workaround you have found and whether you would like public credit.

Remove credentials, session cookies, private keys and personal data from
examples and logs. If a sensitive attachment is necessary, ask about a secure
transfer method in your initial email.

## Coordinated disclosure

The maintainer aims to acknowledge your report by email within **14 calendar
days**. This is the initial response target. The time needed for a fix depends
on the impact and complexity. If you have not received a reply after 14 days,
please follow up on the same thread.

The maintainer reviews the report privately, follows up by email for missing
details and checks which releases are affected. For a confirmed issue the
maintainer and reporter coordinate a disclosure date, allowing time to prepare
and test a fix or mitigation. Please keep details private until disclosure.

## Public security information

Check the [release notes](https://github.com/kekefreedog/CrazyPHP/releases)
and [changelog](CHANGELOG.md) for security changes. At disclosure, the
maintainer publishes the affected versions, how to check for exposure, the
impact, mitigation or upgrade instructions and any assigned advisory IDs.
If users need to act before a release, the maintainer posts a
[GitHub security advisory](https://github.com/kekefreedog/CrazyPHP/security/advisories)
and links it from the next release notes.

See the [security assessment](https://github.com/kekefreedog/CrazyPHP/blob/main/docs/Security.md)
for deployment considerations. For ordinary bugs, use the
[contribution guide](CONTRIBUTING.md).

## If a credential is exposed

1. Revoke the exposed credential immediately at its provider. Replace it in
   the affected applications and CI secrets. Verify that the old value no
   longer works.
2. Notify the maintainer privately with the affected commit, file path,
   credential type and time of exposure. Omit the credential itself.
3. Check access logs for unexpected use. Remove the value from code, logs
   and artifacts. Coordinate any history cleanup with the maintainer and
   contributors before rewriting shared branches.
4. Run [Gitleaks](.github/workflows/gitleaks.yml) again. The scanner includes
   history, so a deletion commit alone can leave a finding. Review historical
   matches privately and document any confirmed false positive without
   copying its value.
