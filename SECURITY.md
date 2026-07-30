# Security Policy

## Reporting a vulnerability

Please do not disclose a suspected vulnerability in a public issue, discussion, or pull
request.

Use GitHub's private vulnerability reporting flow instead:

1. Open the repository's **Security** tab.
2. Select **Advisories** and then **Report a vulnerability**.
3. Include the affected route or component, reproduction steps, expected impact, and any
   suggested mitigation.

If private vulnerability reporting is unavailable, contact the maintainer through a private
channel listed on their GitHub profile. Do not include production credentials, payment
details, access tokens, personal data, or active exploit payloads in a public channel.

The maintainer will acknowledge a complete report as soon as practical, validate its scope,
and coordinate a fix and disclosure timeline with the reporter.

## Supported version

Security fixes are applied to the current `main` branch. Older snapshots, generated deployment
archives, forks, and local modifications are not supported.

## Reviewed React Router audit exception

The production audit currently accepts exactly one reviewed finding:
[`GHSA-qwww-vcr4-c8h2`](https://github.com/advisories/GHSA-qwww-vcr4-c8h2).

The official advisory states that this issue only affects applications using React Router's
unstable RSC APIs. This application is a client-side SPA using `createBrowserRouter` in Data
Mode and does not use those unstable RSC APIs, so the advisory is not reachable in the current
architecture.

This is a narrow, temporary risk acceptance:

- `scripts/audit-production.mjs` allowlists only the exact
  `react-router:GHSA-qwww-vcr4-c8h2` package/advisory pair.
- Every other production advisory must fail CI.
- The exception must be reviewed if the router mode, React Router imports, or application
  architecture changes.
- The exception should be removed when a compatible patched React Router release is adopted.

This exception must never be expanded into a blanket audit suppression.
