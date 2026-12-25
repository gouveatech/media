# Security policy

## Supported versions

| Version | Supported |
|---|---|
| 0.1.x | Yes |

## Reporting

Report a vulnerability privately through the GitHub Security Advisories page for `gouveatech/media`.
Do not include real user uploads, credentials, access tokens or personal data in reports or test fixtures.

Media verifies upload bytes and resource bounds, but does not claim malware detection. Supply a Storage
`UploadScannerInterface` implementation when malware scanning is required. Keep stored uploads outside executable
web roots or serve them through an application route with authorization, `Content-Disposition` and
`X-Content-Type-Options: nosniff`.
