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

## What happens next

The maintainer reviews the report privately, follows up by email for missing
details and checks which releases are affected. If confirmed, the maintainer
coordinates disclosure with the reporter and publishes the affected versions,
fix or mitigation and upgrade instructions in the
[release notes](https://github.com/kekefreedog/CrazyPHP/releases).

If you have not received a reply within 14 days, please follow up on the same
email thread. For ordinary bugs, use the [contribution guide](CONTRIBUTING.md).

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
