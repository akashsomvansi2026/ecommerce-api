# Verification

The replacement ran with PHP 8.6, a disposable MySQL 26.10 database named `akash_portfolio`, and a separate PHP WebSocket process. Both migrations applied successfully. The test database was isolated from the configured MySQL server and `ecommerce_db`.

## Passed

- PHP syntax checks across application, routing, configuration and migration utilities.
- Composer lock refresh and dependency installation.
- OpenAPI JSON parsing for 145 operations, including the WebSocket upgrade and public asset URL.
- 49 integration checks in [the test suite](../tests/local-http.ps1). They cover health, BCrypt compatibility, JWTs, role restrictions, profile and CMS, contact, files, site settings, online classes, vocabulary, registration stats, Razorpay signatures, family ownership and pairing, SOS and notifications, outreach logging, resume import, and chatbot persistence.
- The dedicated WebSocket worker accepted a valid JWT, rejected an invalid JWT with 401, and delivered an SOS event to a subscribed owner.
- Retired storefront URLs returned HTTP 404.
- PostgreSQL-to-MySQL dry-run and import both passed on disposable databases. Imported records preserved IDs, relationships, UTC timestamps, BCrypt verification and digest-only refresh tokens.

Run from the project root with PowerShell 7 and a local MySQL server executable.

```powershell
pwsh -NoProfile -File tests/local-http.ps1 -MySqlServer 'C:\path\to\mysqld.exe'
```

The harness chooses loopback ports, generates disposable credentials, and stops its web, WebSocket and database processes on exit. Test records and logs remain under the printed temporary folder.

- The compiled ASP.NET Core reference and PHP API matched on health, imported project detail and login user fields. Each backend accepted the other's JWT when configured with the same key, issuer and audience.

## Pending verification

The configured local MySQL account returned error 1044 when asked to create `akash_portfolio`. A database operator needs to create it, apply the migrations and grant the application account access. No production PostgreSQL records were imported.

The side-by-side comparison covered representative routes. Other source response contracts, Poppler PDF extraction, live Razorpay API calls, SMTP delivery and alwaysdata deployment remain unverified. See [API compatibility](api-compatibility.md) for the remaining Windows laptop paths and behavior differences.
